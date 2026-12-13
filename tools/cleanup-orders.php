<?php
declare(strict_types=1);

/**
 * Remove test orders and put the stock back.
 *
 *   php tools/cleanup-orders.php --pesanan=8,10,12
 *   php tools/cleanup-orders.php --pesanan=8,10,12 --apply
 *
 * Dry run by default: it prints exactly what it would delete and what stock it
 * would restore, and changes nothing until `--apply` is given. Deleting orders
 * is irreversible, and the ids are easy to mistype.
 *
 * Stock handling is the part worth understanding. An order reserves stock when
 * it is placed; a failed payment already returned it (`stock_returned = true`).
 * A paid order never did. So the restore only applies to orders whose stock is
 * still consumed, which is exactly what makes the cleanup leave the catalogue
 * as it was before the tests.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/env.php';
require_once __DIR__ . '/../api/db.php';

$options = getopt('', ['pesanan:', 'apply']);

if (!isset($options['pesanan'])) {
    fwrite(STDERR, "Usage: php tools/cleanup-orders.php --pesanan=8,10,12 [--apply]\n");
    exit(2);
}

$ids = [];

foreach (explode(',', (string) $options['pesanan']) as $part) {
    $id = filter_var(trim($part), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($id === false) {
        fwrite(STDERR, "  '" . trim($part) . "' is not a positive integer\n");
        exit(2);
    }

    $ids[$id] = true;
}

$ids  = array_keys($ids);
$apply = isset($options['apply']);
$pdo   = db();

echo $apply ? "  MODE  apply\n\n" : "  MODE  dry run — nothing will change\n\n";

// --- Inspect ----------------------------------------------------------------

$placeholders = implode(',', array_fill(0, count($ids), '?'));

$stmt = $pdo->prepare(
    "SELECT p.pesanan_id, p.status_pesanan, p.total_harga, p.nama_pemesan, "
    . "p.tanggal_pesanan, "
    . "(SELECT count(*) FROM pembayaran b WHERE b.pesanan_id = p.pesanan_id) AS attempts, "
    . "(SELECT bool_or(b.stock_returned) FROM pembayaran b WHERE b.pesanan_id = p.pesanan_id) AS returned "
    . "FROM pesanan p WHERE p.pesanan_id IN ($placeholders) ORDER BY p.pesanan_id"
);
$stmt->execute($ids);
$orders = $stmt->fetchAll();

if ($orders === []) {
    fwrite(STDERR, "  none of those orders exist\n");
    exit(1);
}

$found = array_column($orders, 'pesanan_id');
$missing = array_diff($ids, array_map('intval', $found));

printf("  %-6s %-22s %-10s %s\n", 'order', 'status', 'attempts', 'stock');
echo '  ' . str_repeat('-', 56) . "\n";

$restore = [];

foreach ($orders as $order) {
    $status = (string) $order['status_pesanan'];
    $returned = $order['returned'];

    // Stock is back already when: the order failed (the webhook returned it), or
    // no payment was ever recorded and the order never got past creation.
    $alreadyBack = $status === 'gagal' || $returned === true;

    if ($status === 'dibayar' || $status === 'selesai') {
        $alreadyBack = false;
    }

    $note = $alreadyBack ? 'already returned' : 'would be restored';
    $restore[(int) $order['pesanan_id']] = !$alreadyBack;

    printf(
        "  %-6d %-22s %-10d %s\n",
        (int) $order['pesanan_id'],
        $status,
        (int) $order['attempts'],
        $note
    );
}

if ($missing !== []) {
    echo "\n  not found: " . implode(', ', $missing) . "\n";
}

// --- What the stock would become -------------------------------------------

$stmt = $pdo->prepare(
    "SELECT d.menu_id, m.nama_menu, d.jumlah, m.stok "
    . "FROM detail_pesanan d JOIN menu m ON m.menu_id = d.menu_id "
    . "WHERE d.pesanan_id = ? ORDER BY d.menu_id"
);

$stockPlan = [];

foreach ($restore as $pesananId => $shouldRestore) {
    if (!$shouldRestore) {
        continue;
    }

    $stmt->execute([$pesananId]);

    foreach ($stmt->fetchAll() as $line) {
        $menuId = (int) $line['menu_id'];
        $stockPlan[$menuId] ??= [
            'nama'   => (string) $line['nama_menu'],
            'now'    => (int) $line['stok'],
            'return' => 0,
        ];
        $stockPlan[$menuId]['return'] += (int) $line['jumlah'];
    }
}

if ($stockPlan !== []) {
    echo "\n  stock to restore:\n";
    printf("    %-28s %6s %6s %6s\n", 'menu', 'now', '+', 'after');

    foreach ($stockPlan as $plan) {
        printf(
            "    %-28s %6d %6d %6d\n",
            substr($plan['nama'], 0, 28),
            $plan['now'],
            $plan['return'],
            $plan['now'] + $plan['return']
        );
    }
}

// --- Apply -----------------------------------------------------------------

if (!$apply) {
    echo "\n  Re-run with --apply to delete these orders and restore the stock.\n";
    exit(0);
}

try {
    $pdo->beginTransaction();

    // `pembayaran` cascades from pesanan; `detail_pesanan` does not, so its rows
    // must go first or the delete is refused by the foreign key.
    $dropLines  = $pdo->prepare('DELETE FROM detail_pesanan WHERE pesanan_id = ?');
    $dropOrder  = $pdo->prepare('DELETE FROM pesanan WHERE pesanan_id = ?');
    $give       = $pdo->prepare('UPDATE menu SET stok = stok + ? WHERE menu_id = ?');

    foreach ($restore as $pesananId => $shouldRestore) {
        if ($shouldRestore) {
            $stmt->execute([$pesananId]);

            foreach ($stmt->fetchAll() as $line) {
                $give->execute([(int) $line['jumlah'], (int) $line['menu_id']]);
            }
        }

        $dropLines->execute([$pesananId]);
        $dropOrder->execute([$pesananId]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, "\n  failed, nothing was changed: " . $e->getMessage() . "\n");
    exit(1);
}

printf("\n  deleted %d order(s)\n", count($found));

if ($stockPlan !== []) {
    echo "  stock restored for " . count($stockPlan) . " menu item(s)\n";
}

// --- Confirm ---------------------------------------------------------------

$stmt = $pdo->prepare("SELECT count(*) FROM pesanan WHERE pesanan_id IN ($placeholders)");
$stmt->execute($ids);
$left = (int) $stmt->fetchColumn();

echo '  orders remaining from that list: ' . $left . "\n";
exit($left === 0 ? 0 : 1);