<?php
declare(strict_types=1);

/**
 * Deployment self-check.
 *
 * Answers one question — "can this installation do what the application needs?"
 * — without reading a log file. It exists because a host without `mbstring`
 * made registration return a bare 500 with an empty body, and from the outside
 * that is indistinguishable from a broken database, a bad deploy, or a bug.
 *
 * Run it from the shell:
 *
 *     php Preflight.php
 *
 * or open it as an admin:
 *
 *     https://your-domain/Preflight.php
 *
 * Every check is read-only. The single write test runs inside a transaction
 * that is rolled back, so no row survives it.
 */

require_once __DIR__ . '/includes/bootstrap.php';

$isCli = PHP_SAPI === 'cli';

if ($isCli) {
    require_once __DIR__ . '/api/db.php';
} else {
    require_once __DIR__ . '/api/db.php';
    require_once __DIR__ . '/includes/auth.php';
    require_admin_page();
}

require_once __DIR__ . '/includes/mailer.php';
require_once __DIR__ . '/includes/midtrans.php';

/** @var list<array{check:string, status:string, detail:string}> $rows */
$rows = [];

/** Record one check. Status is 'ok', 'warn', or 'fail'. */
function pf(string $check, string $status, string $detail = ''): void
{
    global $rows;
    $rows[] = ['check' => $check, 'status' => $status, 'detail' => $detail];
}

/** Run a probe, recording 'ok' or 'fail' from whether it threw. */
function pf_try(string $check, callable $probe, string $okDetail = ''): void
{
    try {
        $detail = $probe();
        pf($check, 'ok', is_string($detail) && $detail !== '' ? $detail : $okDetail);
    } catch (Throwable $e) {
        pf($check, 'fail', $e->getMessage());
    }
}

// --- Runtime -----------------------------------------------------------------

pf(
    'PHP ' . PHP_VERSION,
    version_compare(PHP_VERSION, '8.1.0', '>=') ? 'ok' : 'fail',
    'requires 8.1 or newer'
);

foreach (NINA_REQUIRED_EXTENSIONS as $extension => $function) {
    $usable = nina_extension_usable($extension, $function);
    pf(
        'extension: ' . $extension,
        $usable ? 'ok' : 'fail',
        $usable ? '' : 'required — ' . $function . '() is called by registration, checkout and password reset (see DEPLOY.md)'
    );
}

foreach (NINA_OPTIONAL_EXTENSIONS as $extension => $function) {
    $usable = nina_extension_usable($extension, $function);
    pf(
        'extension: ' . $extension,
        $usable ? 'ok' : 'warn',
        $usable ? '' : 'optional — only some mail transports need it'
    );
}

// --- Configuration -----------------------------------------------------------

$appUrl = nina_app_url();
pf(
    'APP_URL',
    $appUrl === null ? 'warn' : 'ok',
    $appUrl ?? 'unset — password-reset codes cannot be built into a link'
);

pf(
    'APP_ENV',
    nina_is_production() ? 'ok' : 'warn',
    nina_is_production() ? 'production' : 'not production — log mail transport stays enabled'
);

$transport = nina_mail_transport();
pf(
    'mail transport',
    $transport === 'log' ? 'warn' : 'ok',
    $transport === 'log'
        ? 'log file only — no email leaves the server'
        : $transport
);

// --- Payment -----------------------------------------------------------------
//
// Absent keys are a warning, not a failure: the application runs without a
// gateway, it just cannot take orders. Half-configured is the case worth
// catching — a Client Key without a Server Key renders a button that cannot
// work.

$midtrans = nina_midtrans_config();

if ($midtrans === null) {
    pf(
        'midtrans',
        'warn',
        'not configured — online payment is off and api/orders.php answers 503'
    );
} else {
    pf(
        'midtrans keys',
        'ok',
        ($midtrans['production'] ? 'production' : 'sandbox') . ' · client key ' . substr($midtrans['client_key'], 0, 12) . '…'
    );

    // A key from one environment talking to the other's endpoint is rejected
    // with a bare "ditolak", which looks like a permissions bug. Catch it here.
    $keyEnv    = nina_midtrans_key_environment($midtrans['server_key']);
    $wantedEnv = $midtrans['production'] ? 'production' : 'sandbox';

    pf(
        'midtrans environment',
        $keyEnv === null || $keyEnv === $wantedEnv ? 'ok' : 'fail',
        $keyEnv === null
            ? 'key has no environment prefix — assuming ' . $wantedEnv
            : ($keyEnv === $wantedEnv
                ? $wantedEnv . ' keys against the ' . $wantedEnv . ' endpoint'
                : 'MISMATCH: ' . $keyEnv . ' keys but MIDTRANS_IS_PRODUCTION says ' . $wantedEnv)
    );

    pf(
        'midtrans notification URL',
        $midtrans['notification_url'] === null ? 'warn' : 'ok',
        $midtrans['notification_url'] ?? 'unset — set APP_URL or MIDTRANS_NOTIFICATION_URL'
    );

    pf_try('midtrans snap reachable', static function (): string {
        $config = nina_midtrans_config();
        $ch = curl_init(nina_midtrans_snap_url());
        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8,
        ]);
        curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($status === 0) {
            throw new RuntimeException('cannot reach ' . parse_url(nina_midtrans_snap_url(), PHP_URL_HOST) . ': ' . $error);
        }

        return 'reachable — ' . parse_url(nina_midtrans_snap_url(), PHP_URL_HOST) . ' answered HTTP ' . $status . ' (a HEAD on a POST-only endpoint is expected to 404)';
    });
}

// --- Database ----------------------------------------------------------------

$pdo = null;

pf_try('database connection', static function () use (&$pdo): string {
    $pdo = db();
    $row = $pdo->query('SELECT current_database(), current_user')->fetch();

    return 'connected to ' . ($row['current_database'] ?? '?') . ' as ' . ($row['current_user'] ?? '?');
});

if ($pdo !== null) {
    pf_try('database read', static function () use ($pdo): string {
        $count = (int) $pdo->query('SELECT count(*) FROM menu')->fetchColumn();

        return $count . ' menu row(s)';
    });

    pf_try('database write', static function () use ($pdo): string {
        $pdo->beginTransaction();

        try {
            $id = (int) $pdo->query(
                "INSERT INTO pelanggan (nama, no_hp, alamat) VALUES ('preflight', '', '') RETURNING pelanggan_id"
            )->fetchColumn();

            if ($id <= 0) {
                throw new RuntimeException('INSERT returned no id');
            }
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }

        return 'INSERT + sequence + rollback succeeded';
    });

    // Tables the code expects. A missing one is a schema that was never loaded
    // or a migration that was skipped.
    $expected = [
        'pelanggan', 'akun', 'kategori_menu', 'menu', 'pesanan', 'detail_pesanan',
        'reservasi', 'php_sessions', 'password_reset', 'reset_attempt',
        // Added by migration 015. Without it every checkout reserves stock and
        // then fails to open a payment, and the order list answers 500.
        'pembayaran',
    ];

    $present = [];
    foreach ($expected as $table) {
        try {
            $pdo->query('SELECT 1 FROM ' . $table . ' LIMIT 0');
            $present[] = $table;
        } catch (Throwable $e) {
            // Reported below as a single failure naming every missing table.
        }
    }

    $missing = array_values(array_diff($expected, $present));
    pf(
        'schema',
        $missing === [] ? 'ok' : 'fail',
        $missing === []
            ? count($expected) . ' table(s) present'
            : 'missing: ' . implode(', ', $missing) . ' — load sql/deploy.sql'
    );

    pf_try('session store', static function () use ($pdo): string {
        $pdo->query('SELECT 1 FROM php_sessions LIMIT 0');

        return 'php_sessions reachable — logins survive between requests';
    });
}

// --- Assets ------------------------------------------------------------------

$root = __DIR__;

foreach (['assets/css/style.css', 'assets/js/session.js', 'assets/documentasi/image1.png'] as $file) {
    $path = $root . '/' . $file;
    pf('file: ' . $file, is_file($path) ? 'ok' : 'fail', is_file($path) ? '' : 'missing');
}

// --- Report ------------------------------------------------------------------

$failures = count(array_filter($rows, static fn (array $r): bool => $r['status'] === 'fail'));
$warnings = count(array_filter($rows, static fn (array $r): bool => $r['status'] === 'warn'));

if ($isCli) {
    foreach ($rows as $row) {
        printf("  %-4s %-34s %s\n", strtoupper($row['status']), $row['check'], $row['detail']);
    }

    echo "\n";

    if ($failures > 0) {
        echo "  {$failures} check(s) FAILED — this deployment cannot serve every feature.\n";
        exit(1);
    }

    echo "  All required checks passed" . ($warnings > 0 ? " ({$warnings} warning(s))" : '') . ".\n";
    exit(0);
}

http_response_code($failures > 0 ? 500 : 200);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Preflight — Nina Rasa</title>
    <style>
        body { font-family: system-ui, sans-serif; margin: 2rem auto; max-width: 60rem; padding: 0 1rem; color: #20243a; }
        h1 { font-size: 1.4rem; }
        table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        th, td { text-align: left; padding: .5rem .6rem; border-bottom: 1px solid #d8dce6; vertical-align: top; }
        th { font-size: .75rem; text-transform: uppercase; letter-spacing: .06em; color: #6b7280; }
        td.s { width: 5rem; font-weight: 700; text-transform: uppercase; font-size: .72rem; }
        .ok { color: #1e9b70; }
        .warn { color: #a55a00; }
        .fail { color: #d94b4b; }
        code { font-family: ui-monospace, monospace; }
        p.summary { font-weight: 600; }
    </style>
</head>
<body>
    <h1>Preflight</h1>
    <p class="summary" id="summary">
        <?= $failures > 0
            ? $failures . ' check gagal — sebagian fitur tidak dapat berjalan.'
            : 'Semua pemeriksaan wajib lulus' . ($warnings > 0 ? ' (' . $warnings . ' peringatan).' : '.') ?>
    </p>

    <table>
        <thead>
            <tr><th>Status</th><th>Pemeriksaan</th><th>Keterangan</th></tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $row): ?>
                <tr>
                    <td class="s <?= htmlspecialchars($row['status'], ENT_QUOTES) ?>">
                        <?= htmlspecialchars($row['status'], ENT_QUOTES) ?>
                    </td>
                    <td><code><?= htmlspecialchars($row['check'], ENT_QUOTES) ?></code></td>
                    <td><?= htmlspecialchars($row['detail'], ENT_QUOTES) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</body>
</html>
