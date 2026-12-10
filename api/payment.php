<?php
declare(strict_types=1);

/**
 * Start or resume payment for an existing order.
 *
 *   POST { pesanan_id }  → { ok, token, redirect_url }
 *
 * The order is already committed with its stock reserved; this only opens a
 * Snap transaction for it. It is the recovery path for the customer who closed
 * the popup, and the only way back to an order that is still unpaid.
 *
 * Ownership is checked against the session, never against the request body: a
 * customer may pay for their own order and no one else's.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/../includes/session-boot.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/midtrans.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

require_json_request();
auth_start();

$user = auth_user();

if ($user === null) {
    json_response(['ok' => false, 'error' => 'Login diperlukan.'], 401);
}

if (!nina_midtrans_enabled()) {
    json_response(['ok' => false, 'error' => 'Pembayaran daring belum dikonfigurasi.'], 503);
}

$input     = request_input();
$pesananId = filter_var($input['pesanan_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($pesananId === false) {
    json_response(['ok' => false, 'error' => 'Pesanan tidak valid.'], 400);
}

$pdo = db();

$stmt = $pdo->prepare(
    'SELECT p.pesanan_id, p.total_harga, p.status_pesanan, p.pelanggan_id, '
    . 'c.nama, c.email '
    . 'FROM pesanan p LEFT JOIN pelanggan c ON c.pelanggan_id = p.pelanggan_id '
    . 'WHERE p.pesanan_id = :id'
);
$stmt->execute([':id' => $pesananId]);
$order = $stmt->fetch();

if ($order === false) {
    json_response(['ok' => false, 'error' => 'Pesanan tidak ditemukan.'], 404);
}

// Only the owner of the order may pay for it. Staff are not offered this path:
// the counter settles its own orders.
if ((int) $order['pelanggan_id'] !== (int) ($_SESSION['pelanggan_id'] ?? 0)) {
    json_response(['ok' => false, 'error' => 'Pesanan ini bukan milik Anda.'], 403);
}

if (in_array((string) $order['status_pesanan'], ['dibayar', 'selesai'], true)) {
    json_response(['ok' => false, 'error' => 'Pesanan ini sudah dibayar.'], 409);
}

if ((string) $order['status_pesanan'] === 'dibatalkan') {
    json_response(['ok' => false, 'error' => 'Pesanan ini sudah dibatalkan.'], 409);
}

$attempt = nina_midtrans_start_payment(
    $pdo,
    $pesananId,
    (float) $order['total_harga'],
    $order['email'] !== null ? (string) $order['email'] : null,
    $order['nama'] !== null ? (string) $order['nama'] : null
);

if (!$attempt['ok']) {
    json_response(['ok' => false, 'error' => $attempt['error'] ?? 'Pembayaran gagal disiapkan.'], 502);
}

json_response([
    'ok'           => true,
    'pesanan_id'   => $pesananId,
    'token'        => $attempt['token'],
    'redirect_url' => $attempt['redirect_url'] ?? '',
    'total'        => (float) $order['total_harga'],
]);