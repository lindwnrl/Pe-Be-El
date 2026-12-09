<?php
declare(strict_types=1);

/**
 * Password recovery by one-time code.
 *
 * Two steps, no link:
 *
 *   1. `request`  — the visitor types an email or username. A six-digit code is
 *                   mailed, and a random *challenge* is returned in the response
 *                   body. Nothing is placed in a URL, so nothing reaches an
 *                   access log or a mail scanner.
 *   2. `consume`  — the visitor submits challenge + code + new password. The
 *                   code must match, must be unexpired, and must not have been
 *                   guessed at more than NINA_OTP_MAX_ATTEMPTS times.
 *
 * Neither the code nor the password ever leaves the request body.
 *
 * The challenge is not a secret in the way the old link token was: it only
 * identifies *which* pending reset is being answered. The code is the credential,
 * which is why it is bcrypt-hashed at rest and capped by attempts.
 */

require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/password-policy.php';

/** How long a code stays valid. Short, because it is short. */
const NINA_OTP_TTL_MINUTES = 10;

/** Wrong guesses allowed before the code dies. 6 digits, 5 tries: 1 in 200k. */
const NINA_OTP_MAX_ATTEMPTS = 5;

/** Requests allowed per identifier per hour, and per IP per hour. */
const NINA_OTP_MAX_PER_HOUR_IDENTIFIER = 3;
const NINA_OTP_MAX_PER_HOUR_IP = 10;

/** Seconds between two requests for the same identifier. */
const NINA_OTP_COOLDOWN_SECONDS = 60;

/** Attempt rows older than this are swept on each request. */
const NINA_RESET_RETENTION_DAYS = 30;

/** A fresh six-digit code, with leading zeros preserved. */
function nina_otp_new_code(): string
{
    return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
}

/** The random value that identifies a pending reset. */
function nina_otp_new_challenge(): string
{
    return bin2hex(random_bytes(32));
}

/** What the database stores for a challenge. */
function nina_reset_hash(string $challenge): string
{
    return hash('sha256', $challenge);
}

/** Stable key for throttling, independent of whether the account exists. */
function nina_reset_identifier_hash(string $identifier): string
{
    return hash('sha256', mb_strtolower(trim($identifier)));
}

/**
 * Proxies allowed to state the visitor's address.
 *
 * Empty by default: a request that arrives directly can put anything in
 * `X-Forwarded-For`, and trusting it would let one visitor mint a new throttle
 * identity per attempt. Only list a peer you control — normally the reverse
 * proxy in front of this application, or Cloudflare's ranges when the origin
 * accepts traffic from nowhere else.
 *
 * Read from `TRUSTED_PROXIES` as a comma-separated list of addresses or CIDR
 * blocks:
 *
 *     TRUSTED_PROXIES=173.245.48.0/20,103.21.244.0/22,…
 *
 * @return list<string>
 */
function nina_trusted_proxies(): array
{
    static $proxies = null;

    if ($proxies !== null) {
        return $proxies;
    }

    $raw = getenv('TRUSTED_PROXIES');

    $proxies = $raw === false || trim($raw) === ''
        ? []
        : array_values(array_filter(array_map('trim', explode(',', $raw))));

    return $proxies;
}

/** True when $ip falls inside $cidr, which may be a bare address. */
function nina_ip_in_cidr(string $ip, string $cidr): bool
{
    $parts = explode('/', $cidr, 2);
    $network = inet_pton($parts[0]);
    $address = inet_pton($ip);

    // A malformed entry, or mixing IPv4 with IPv6, never matches.
    if ($network === false || $address === false || strlen($network) !== strlen($address)) {
        return false;
    }

    $bits = isset($parts[1]) ? (int) $parts[1] : strlen($network) * 8;

    if ($bits < 0 || $bits > strlen($network) * 8) {
        return false;
    }

    $whole = intdiv($bits, 8);

    if ($whole > 0 && substr($address, 0, $whole) !== substr($network, 0, $whole)) {
        return false;
    }

    $remainder = $bits % 8;

    if ($remainder === 0) {
        return true;
    }

    $mask = chr((0xFF << (8 - $remainder)) & 0xFF);

    return (substr($address, $whole, 1) & $mask) === (substr($network, $whole, 1) & $mask);
}

/**
 * The visitor's address.
 *
 * Behind a proxy, `REMOTE_ADDR` is the proxy, so every visitor shares one
 * throttle bucket — the per-IP reset limit became global on the live host.
 * `nginx`'s `real_ip` module is the primary fix; this is the fallback for a
 * host where it cannot be configured.
 *
 * The header is only consulted when the immediate peer is on the trusted list,
 * and the first valid address wins. `CF-Connecting-IP` is preferred because
 * Cloudflare overwrites it; `X-Forwarded-For` is leftmost-first, which a client
 * can prepend to, so it is the weaker of the two.
 */
function nina_request_ip(): ?string
{
    $peer = trim((string) ($_SERVER['REMOTE_ADDR'] ?? ''));

    $candidates = [];

    foreach (nina_trusted_proxies() as $cidr) {
        if ($peer !== '' && nina_ip_in_cidr($peer, $cidr)) {
            $candidates[] = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');

            foreach (explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')) as $hop) {
                $candidates[] = $hop;
            }

            break;
        }
    }

    $candidates[] = $peer;

    foreach ($candidates as $candidate) {
        $candidate = trim($candidate);

        if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
            return $candidate;
        }
    }

    return null;
}

/** Strip spaces and dashes a user may have copied along with the code. */
function nina_otp_normalise_code(string $code): string
{
    return preg_replace('/\D+/', '', $code) ?? '';
}

/**
 * Resolve the account a visitor typed in.
 *
 * A username is matched first and wins outright: usernames cannot contain `@`,
 * so a username can never shadow somebody's email address. Email is only
 * consulted when no username matches, and only when exactly one account claims
 * it (the unique index makes that the normal case).
 *
 * @return array{akun_id:int, username:string, email:string, role:string}|null
 */
function nina_reset_find_account(PDO $pdo, string $identifier): ?array
{
    if ($identifier === '') {
        return null;
    }

    $byUsername = $pdo->prepare(
        'SELECT a.akun_id, a.username, a.role, p.email '
        . 'FROM akun a LEFT JOIN pelanggan p ON p.pelanggan_id = a.pelanggan_id '
        . 'WHERE a.username = :identifier'
    );
    $byUsername->execute([':identifier' => $identifier]);
    $row = $byUsername->fetch();

    if ($row !== false) {
        return [
            'akun_id'  => (int) $row['akun_id'],
            'username' => (string) $row['username'],
            'email'    => (string) ($row['email'] ?? ''),
            'role'     => (string) $row['role'],
        ];
    }

    $byEmail = $pdo->prepare(
        'SELECT a.akun_id, a.username, a.role, p.email '
        . 'FROM akun a JOIN pelanggan p ON p.pelanggan_id = a.pelanggan_id '
        . 'WHERE lower(p.email) = lower(:identifier)'
    );
    $byEmail->execute([':identifier' => $identifier]);
    $rows = $byEmail->fetchAll();

    if (count($rows) !== 1) {
        return null;
    }

    $row = $rows[0];

    return [
        'akun_id'  => (int) $row['akun_id'],
        'username' => (string) $row['username'],
        'email'    => (string) $row['email'],
        'role'     => (string) $row['role'],
    ];
}

/**
 * How long the visitor must wait before another request is allowed.
 *
 * Keyed on the identifier and the IP, never on the account, so the answer is the
 * same whether or not the address is registered.
 *
 * @return int seconds to wait; 0 when a request may proceed
 */
function nina_otp_retry_after(PDO $pdo, string $identifier, ?string $ip): int
{
    $hash = nina_reset_identifier_hash($identifier);

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FILTER (WHERE created_at > now() - interval \'1 hour\') AS recent, '
        . 'MAX(created_at) AS last_at '
        . 'FROM reset_attempt WHERE identifier_hash = :hash'
    );
    $stmt->execute([':hash' => $hash]);
    $row = $stmt->fetch();

    if ((int) ($row['recent'] ?? 0) >= NINA_OTP_MAX_PER_HOUR_IDENTIFIER) {
        $oldest = $pdo->prepare(
            'SELECT EXTRACT(EPOCH FROM (min(created_at) + interval \'1 hour\' - now())) '
            . 'FROM reset_attempt WHERE identifier_hash = :hash '
            . 'AND created_at > now() - interval \'1 hour\''
        );
        $oldest->execute([':hash' => $hash]);
        $wait = (int) ceil((float) $oldest->fetchColumn());

        return max(1, $wait);
    }

    $last = $row['last_at'] ?? null;

    if ($last !== null) {
        $elapsed = time() - strtotime((string) $last);

        if ($elapsed >= 0 && $elapsed < NINA_OTP_COOLDOWN_SECONDS) {
            return NINA_OTP_COOLDOWN_SECONDS - $elapsed;
        }
    }

    if ($ip !== null) {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM reset_attempt '
            . 'WHERE ip = :ip AND created_at > now() - interval \'1 hour\''
        );
        $stmt->execute([':ip' => $ip]);

        if ((int) $stmt->fetchColumn() >= NINA_OTP_MAX_PER_HOUR_IP) {
            return 600;
        }
    }

    return 0;
}

/** Drop rows that can never be used again. Cheap, keeps the tables bounded. */
function nina_reset_prune(PDO $pdo): void
{
    try {
        $pdo->prepare(
            'DELETE FROM password_reset WHERE created_at < now() - (:days || \' days\')::interval'
        )->execute([':days' => (string) NINA_RESET_RETENTION_DAYS]);

        $pdo->prepare(
            'DELETE FROM reset_attempt WHERE created_at < now() - (:days || \' days\')::interval'
        )->execute([':days' => (string) NINA_RESET_RETENTION_DAYS]);
    } catch (PDOException $e) {
        error_log('password-reset: prune failed: ' . $e->getMessage());
    }
}

/** Record one attempt, for throttling. Failure here must not block the request. */
function nina_otp_record_attempt(PDO $pdo, string $identifier, ?string $ip): void
{
    try {
        $pdo->prepare(
            'INSERT INTO reset_attempt (identifier_hash, ip) VALUES (:hash, :ip)'
        )->execute([
            ':hash' => nina_reset_identifier_hash($identifier),
            ':ip'   => $ip,
        ]);
    } catch (PDOException $e) {
        error_log('password-reset: could not record the attempt: ' . $e->getMessage());
    }
}

/**
 * Issue a code for whatever the visitor typed.
 *
 * @return array{outcome:string, retry_after:int|null, challenge:string}
 *         outcome: 'sent' | 'skipped' | 'throttled' | 'failed'
 *
 *         A challenge is returned in every case, including 'skipped'. If only
 *         real accounts received one, the presence of a challenge would tell the
 *         browser whether the address exists. With an always-random challenge,
 *         an unknown address proceeds to the code step and fails there exactly
 *         like a wrong code would.
 */
function nina_password_reset_request(PDO $pdo, string $identifier): array
{
    $identifier = trim($identifier);
    $ip         = nina_request_ip();
    $challenge  = nina_otp_new_challenge();

    if ($identifier === '' || mb_strlen($identifier) > 255) {
        return ['outcome' => 'skipped', 'retry_after' => null, 'challenge' => $challenge];
    }

    try {
        $wait = nina_otp_retry_after($pdo, $identifier, $ip);
    } catch (PDOException $e) {
        error_log('password-reset: throttle check failed: ' . $e->getMessage());

        return ['outcome' => 'failed', 'retry_after' => null, 'challenge' => $challenge];
    }

    if ($wait > 0) {
        // Not recorded: a refused request must not extend the wait, or clicking
        // the button repeatedly would lock the visitor out of their own recovery.
        return ['outcome' => 'throttled', 'retry_after' => $wait, 'challenge' => $challenge];
    }

    // Recorded before the lookup, so an unknown identifier is throttled exactly
    // like a known one and a failing mail server cannot be hammered.
    nina_otp_record_attempt($pdo, $identifier, $ip);

    try {
        $account = nina_reset_find_account($pdo, $identifier);
    } catch (PDOException $e) {
        error_log('password-reset: account lookup failed: ' . $e->getMessage());

        return ['outcome' => 'failed', 'retry_after' => null, 'challenge' => $challenge];
    }

    if ($account === null) {
        error_log('password-reset: no unique account for the supplied identifier');

        return ['outcome' => 'skipped', 'retry_after' => null, 'challenge' => $challenge];
    }

    // No inbox to deliver to. Issuing a code would only leave a row nobody can
    // ever answer, so skip it — the visitor sees the same step 2 either way.
    if (!filter_var($account['email'], FILTER_VALIDATE_EMAIL)) {
        error_log('password-reset: akun_id ' . $account['akun_id'] . ' has no usable email');

        return ['outcome' => 'skipped', 'retry_after' => null, 'challenge' => $challenge];
    }

    $base = nina_app_url();

    if ($base === null) {
        error_log('password-reset: APP_URL is required in production');

        return ['outcome' => 'failed', 'retry_after' => null, 'challenge' => $challenge];
    }

    nina_reset_prune($pdo);

    $code = nina_otp_new_code();

    // The code is mailed FIRST, and the row is written only once the transport
    // has accepted it. The old flow retired the previous link before trying to
    // send, so a failure destroyed the link the user already had.
    if (!nina_send_mail(
        $account['email'],
        'Kode atur ulang password Nina Rasa',
        nina_reset_code_mail_body($account['username'], $code, NINA_OTP_TTL_MINUTES)
    )) {
        error_log('password-reset: code for akun_id ' . $account['akun_id'] . ' could not be delivered');

        return ['outcome' => 'failed', 'retry_after' => null, 'challenge' => $challenge];
    }

    $pdo->beginTransaction();

    try {
        // A fresh code retires every earlier pending one for this account.
        $pdo->prepare(
            'UPDATE password_reset SET used_at = now() WHERE akun_id = :id AND used_at IS NULL'
        )->execute([':id' => $account['akun_id']]);

        $pdo->prepare(
            'INSERT INTO password_reset (akun_id, token_hash, code_hash, expires_at, requested_ip) '
            . 'VALUES (:id, :challenge, crypt(:code, gen_salt(\'bf\', 10)), '
            . '        now() + (:minutes || \' minutes\')::interval, :ip)'
        )->execute([
            ':id'        => $account['akun_id'],
            ':challenge' => nina_reset_hash($challenge),
            ':code'      => $code,
            ':minutes'   => (string) NINA_OTP_TTL_MINUTES,
            ':ip'        => $ip,
        ]);

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('password-reset: could not store the code: ' . $e->getMessage());

        return ['outcome' => 'failed', 'retry_after' => null, 'challenge' => $challenge];
    }

    return ['outcome' => 'sent', 'retry_after' => null, 'challenge' => $challenge];
}

/**
 * Check a challenge + code and, when both are good, write the new password.
 *
 * A wrong code is a normal outcome, not an error: it returns the number of tries
 * left so the page can say something useful.
 *
 * @return array{ok:bool, error:string, attempts_left:int|null}
 */
function nina_password_reset_consume(PDO $pdo, string $challenge, string $code, string $password): array
{
    $invalid = ['ok' => false, 'error' => 'Kode salah atau sudah kedaluwarsa.', 'attempts_left' => null];

    $challenge = trim($challenge);
    $code      = nina_otp_normalise_code($code);

    if (!preg_match('/^[a-f0-9]{64}$/', $challenge) || strlen($code) !== 6) {
        return $invalid;
    }

    $pdo->beginTransaction();

    try {
        // Lock the row: two tabs answering the same code race, and only one may win.
        $stmt = $pdo->prepare(
            'SELECT r.reset_id, r.akun_id, r.code_hash, r.attempts, '
            . '       a.username, a.role, p.email '
            . 'FROM password_reset r '
            . 'JOIN akun a ON a.akun_id = r.akun_id '
            . 'LEFT JOIN pelanggan p ON p.pelanggan_id = a.pelanggan_id '
            . 'WHERE r.token_hash = :challenge '
            . '  AND r.used_at IS NULL '
            . '  AND r.expires_at > now() '
            . 'FOR UPDATE OF r'
        );
        $stmt->execute([':challenge' => nina_reset_hash($challenge)]);
        $row = $stmt->fetch();

        if ($row === false) {
            $pdo->rollBack();

            return $invalid;
        }

        $resetId  = (int) $row['reset_id'];
        $attempts = (int) $row['attempts'];

        if ($attempts >= NINA_OTP_MAX_ATTEMPTS) {
            $pdo->rollBack();

            return ['ok' => false, 'error' => 'Terlalu banyak percobaan. Minta kode baru.', 'attempts_left' => 0];
        }

        // Counted before the comparison, and committed even when the code is
        // wrong, so a guess can never be free.
        $pdo->prepare('UPDATE password_reset SET attempts = attempts + 1 WHERE reset_id = :id')
            ->execute([':id' => $resetId]);

        $matches = $pdo->prepare('SELECT crypt(:code, :hash) = :hash AS ok');
        $matches->execute([':code' => $code, ':hash' => (string) $row['code_hash']]);

        if ($matches->fetchColumn() !== true) {
            $pdo->commit();

            $left = max(0, NINA_OTP_MAX_ATTEMPTS - $attempts - 1);

            return [
                'ok'            => false,
                'error'         => $left > 0
                    ? 'Kode salah. Sisa percobaan: ' . $left . '.'
                    : 'Terlalu banyak percobaan. Minta kode baru.',
                'attempts_left' => $left,
            ];
        }

        $akunId = (int) $row['akun_id'];
        $role   = (string) $row['role'];

        // The policy depends on the account's role, known only here.
        $policyError = nina_password_error($password, $role);

        if ($policyError !== null) {
            $pdo->commit(); // keep the attempt count, the code stays valid

            return ['ok' => false, 'error' => $policyError, 'attempts_left' => NINA_OTP_MAX_ATTEMPTS - $attempts - 1];
        }

        // Bumping the generation invalidates every session opened with the old
        // password, so recovery also evicts whoever else was signed in.
        $pdo->prepare(
            'UPDATE akun '
            . 'SET password_hash = crypt(:password, gen_salt(\'bf\')), '
            . '    pw_version = pw_version + 1 '
            . 'WHERE akun_id = :id'
        )->execute([':password' => $password, ':id' => $akunId]);

        // Single use: retire this code and any sibling still pending.
        $pdo->prepare(
            'UPDATE password_reset SET used_at = now() WHERE akun_id = :id AND used_at IS NULL'
        )->execute([':id' => $akunId]);

        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('password-reset: consume failed: ' . $e->getMessage());

        return ['ok' => false, 'error' => 'Password gagal diperbarui. Silakan coba lagi.', 'attempts_left' => null];
    }

    // Tell the owner, so a recovery they did not ask for is visible. Best effort:
    // the password is already changed and a mail failure must not undo that.
    $email = (string) ($row['email'] ?? '');

    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        nina_send_mail(
            $email,
            'Password Nina Rasa Anda telah diubah',
            nina_password_changed_mail_body((string) $row['username'])
        );
    }

    return ['ok' => true, 'error' => '', 'attempts_left' => null];
}
