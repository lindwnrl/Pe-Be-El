<?php
declare(strict_types=1);

/**
 * The signed-in customer's own orders.
 *
 *   GET → { ok, items: [ { pesanan_id, tanggal, total, status, jenis, meja,
 *                          payment_status, metode, bayar: bool } ] }
 *
 * `bayar` is the server's opinion about whether "Bayar sekarang" should be
 * shown — the client never decides that for itself.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/../includes/session-boot.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/midtrans.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    json_response(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

auth_start();

$user = auth_user();

if ($user === null) {
    json_response(['ok' => false, 'error' => 'Login diperlukan.'], 401);
}

$pelangganId = (int) ($_SESSION['pelanggan_id'] ?? 0);

if ($pelangganId <= 0) {
    json_response(['ok' => true, 'items' => []]);
}

try {
    $stmt = db()->prepare(
        'SELECT p.pesanan_id, p.tanggal_pesanan, p.total_harga, p.status_pesanan, '
        . 'p.jenis_pesanan, p.meja, p.nama_pemesan, '
        . 'pay.status AS payment_status, pay.metode AS payment_metode, '
        . "(p.reservasi_id IS NULL OR r.status = 'aktif' OR (r.status = 'menunggu_pembayaran' "
        . 'AND (r.kedaluwarsa_pada IS NULL OR r.kedaluwarsa_pada > NOW()))) AS seat_ok '
        . 'FROM pesanan p '
        . 'LEFT JOIN reservasi r ON r.reservasi_id = p.reservasi_id '
        . 'LEFT JOIN LATERAL ('
        . '    SELECT status, metode FROM pembayaran '
        . '    WHERE pesanan_id = p.pesanan_id '
        // A settled attempt describes the order; a newer pending one does not
        // override it. Without this, a paid order whose last retry is still
        // open would read "pending" on the customer's own list.
        . "    ORDER BY (status IN ('capture', 'settlement')) DESC, created_at DESC LIMIT 1"
        . ') pay ON true '
        . 'WHERE p.pelanggan_id = :pelanggan '
        . 'ORDER BY p.tanggal_pesanan DESC '
        . 'LIMIT 50'
    );
    $stmt->execute([':pelanggan' => $pelangganId]);
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('my-orders.php: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Riwayat pesanan tidak dapat dimuat.'], 500);
}

$online = nina_midtrans_enabled();

$items = array_map(static function (array $row) use ($online): array {
    $status = (string) $row['status_pesanan'];

    return [
        'pesanan_id'     => (int) $row['pesanan_id'],
        'tanggal'        => (string) $row['tanggal_pesanan'],
        'total'          => (float) $row['total_harga'],
        'status'         => $status,
        'jenis'          => (string) ($row['jenis_pesanan'] ?? ''),
        'meja'           => (string) ($row['meja'] ?? ''),
        'nama'           => (string) ($row['nama_pemesan'] ?? ''),
        'payment_status' => $row['payment_status'] !== null ? (string) $row['payment_status'] : null,
        'metode'         => $row['payment_metode'] !== null ? (string) $row['payment_metode'] : null,
        // Only a still-pending order with a live table hold (or a confirmed
        // table) can be paid. A failed order already returned its stock, and a
        // dine-in order whose hold expired has lost its table.
        'bayar'          => $online && $status === 'menunggu_pembayaran' && (bool) $row['seat_ok'],
    ];
}, $rows);

json_response(['ok' => true, 'online' => $online, 'items' => $items]);