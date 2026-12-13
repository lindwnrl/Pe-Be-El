<?php
declare(strict_types=1);

/**
 * Admin order fulfilment.
 *
 *   GET  → paid orders waiting to be served, newest first
 *   POST → { pesanan_id, action: 'complete' }   dibayar → selesai
 *
 * Payment and fulfilment are different events. Midtrans decides that an order is
 * `dibayar`; only a person can decide the food was handed over. That is what
 * `selesai` records, and why it is a staff action rather than an automatic
 * transition — an order settles while the customer is still waiting.
 *
 * One-way on purpose: `selesai` is the end of the order's life. A mistake is
 * corrected in the database, not by letting a button walk a served order back
 * into the kitchen queue.
 */

require __DIR__ . '/../db.php';
require __DIR__ . '/../../includes/auth.php';

require_admin();

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/** One order with its lines, ready for the kitchen list. */
function nina_admin_order_row(PDO $pdo, array $row): array
{
    $stmt = $pdo->prepare(
        'SELECT d.jumlah, d.harga, d.subtotal, m.nama_menu '
        . 'FROM detail_pesanan d '
        . 'LEFT JOIN menu m ON m.menu_id = d.menu_id '
        . 'WHERE d.pesanan_id = :id ORDER BY d.detail_id'
    );
    $stmt->execute([':id' => (int) $row['pesanan_id']]);

    $lines = array_map(static function (array $line): array {
        return [
            'nama'     => (string) ($line['nama_menu'] ?? 'Menu dihapus'),
            'jumlah'   => (int) $line['jumlah'],
            'subtotal' => (float) $line['subtotal'],
        ];
    }, $stmt->fetchAll());

    return [
        'pesanan_id' => (int) $row['pesanan_id'],
        'tanggal'    => (string) $row['tanggal_pesanan'],
        'nama'       => (string) ($row['nama_pemesan'] ?? ''),
        'jenis'      => (string) ($row['jenis_pesanan'] ?? ''),
        'meja'       => (string) ($row['meja'] ?? ''),
        'catatan'    => (string) ($row['catatan'] ?? ''),
        'total'      => (float) $row['total_harga'],
        'status'     => (string) $row['status_pesanan'],
        'metode'     => $row['metode'] !== null ? (string) $row['metode'] : null,
        'items'      => $lines,
    ];
}

if ($method === 'GET') {
    // Paid but not served: the kitchen's queue. A few recent `selesai` orders
    // are included so staff can confirm what they just completed.
    $paid = $pdo->query(
        "SELECT p.pesanan_id, p.tanggal_pesanan, p.total_harga, p.status_pesanan, "
        . "p.jenis_pesanan, p.meja, p.catatan, p.nama_pemesan, pay.metode "
        . "FROM pesanan p "
        . "LEFT JOIN LATERAL ("
        . "    SELECT metode FROM pembayaran WHERE pesanan_id = p.pesanan_id "
        . "    ORDER BY (status IN ('capture','settlement')) DESC, created_at DESC LIMIT 1"
        . ") pay ON true "
        . "WHERE p.status_pesanan = 'dibayar' "
        . "ORDER BY p.tanggal_pesanan ASC"
    )->fetchAll();

    $done = $pdo->query(
        "SELECT p.pesanan_id, p.tanggal_pesanan, p.total_harga, p.status_pesanan, "
        . "p.jenis_pesanan, p.meja, p.catatan, p.nama_pemesan, pay.metode "
        . "FROM pesanan p "
        . "LEFT JOIN LATERAL ("
        . "    SELECT metode FROM pembayaran WHERE pesanan_id = p.pesanan_id "
        . "    ORDER BY (status IN ('capture','settlement')) DESC, created_at DESC LIMIT 1"
        . ") pay ON true "
        . "WHERE p.status_pesanan = 'selesai' "
        . "ORDER BY p.tanggal_pesanan DESC LIMIT 10"
    )->fetchAll();

    json_response([
        'ok'    => true,
        'paid'  => array_map(static fn (array $r): array => nina_admin_order_row($pdo, $r), $paid),
        'done'  => array_map(static fn (array $r): array => nina_admin_order_row($pdo, $r), $done),
    ]);
}

if ($method !== 'POST') {
    json_response(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

require_json_request();

$input  = request_input();
$action = (string) ($input['action'] ?? '');

if ($action !== 'complete') {
    json_response(['ok' => false, 'error' => 'Aksi tidak dikenal.'], 400);
}

$pesananId = filter_var(
    $input['pesanan_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if ($pesananId === false) {
    json_response(['ok' => false, 'error' => 'Pesanan tidak valid.'], 400);
}

try {
    $pdo->beginTransaction();

    // Lock the row so two staff clicking at once cannot both "complete" it and
    // one silently overwrite the other's confirmation.
    $stmt = $pdo->prepare('SELECT status_pesanan FROM pesanan WHERE pesanan_id = :id FOR UPDATE');
    $stmt->execute([':id' => $pesananId]);
    $current = $stmt->fetchColumn();

    if ($current === false) {
        $pdo->rollBack();
        json_response(['ok' => false, 'error' => 'Pesanan tidak ditemukan.'], 404);
    }

    $current = (string) $current;

    if ($current === 'selesai') {
        $pdo->rollBack();
        json_response(['ok' => true, 'status' => 'selesai', 'note' => 'Pesanan ini sudah diselesaikan.']);
    }

    // Only a paid order can be served. Completing an unpaid one would record
    // revenue that was never collected.
    if ($current !== 'dibayar') {
        $pdo->rollBack();

        $labels = [
            'menunggu_pembayaran' => 'belum dibayar',
            'gagal'               => 'gagal dibayar',
            'dibatalkan'          => 'dibatalkan',
        ];

        json_response([
            'ok'    => false,
            'error' => 'Pesanan ' . ($labels[$current] ?? $current) . ', jadi belum bisa diselesaikan.',
        ], 409);
    }

    $pdo->prepare("UPDATE pesanan SET status_pesanan = 'selesai' WHERE pesanan_id = :id")
        ->execute([':id' => $pesananId]);

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('admin/orders.php: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Pesanan gagal diselesaikan. Silakan coba lagi.'], 500);
}

json_response(['ok' => true, 'status' => 'selesai', 'pesanan_id' => $pesananId]);