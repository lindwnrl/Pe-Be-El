<?php
declare(strict_types=1);

/**
 * Midtrans payment notification.
 *
 * Midtrans posts here, server to server, after a transaction settles, expires,
 * or is denied. There is no session and no CSRF token — the caller is a machine
 * we never spoke to. The only thing that makes the body trustworthy is the
 * `signature_key` it carries, an HMAC over the order id, status code, amount
 * and the Server Key. A body that fails that check is discarded before any
 * field is read.
 *
 * Response codes matter:
 *
 *   200  accepted, or refused for a reason that will not change — Midtrans
 *        stops retrying
 *   401  signature rejected
 *   500  we could not store it; Midtrans retries, which is what we want
 *
 *   curl -s -X POST https://your-domain/api/midtrans-webhook.php \
 *        -H 'Content-Type: application/json' -d @notification.json
 */

require __DIR__ . '/db.php';
require __DIR__ . '/../includes/midtrans.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

if (!nina_midtrans_enabled()) {
    // Not configured here: nothing could have been charged through this host.
    json_response(['ok' => false, 'error' => 'Pembayaran daring tidak aktif.'], 503);
}

$raw = file_get_contents('php://input');

if (!is_string($raw) || trim($raw) === '') {
    json_response(['ok' => false, 'error' => 'Body kosong.'], 400);
}

$notification = json_decode($raw, true);

if (!is_array($notification)) {
    json_response(['ok' => false, 'error' => 'Body bukan JSON.'], 400);
}

if (!nina_midtrans_signature_valid($notification)) {
    // Deliberately vague: an attacker probing this endpoint learns nothing.
    error_log('midtrans-webhook: rejected a notification with a bad signature');

    json_response(['ok' => false, 'error' => 'Tanda tangan tidak valid.'], 401);
}

$result = nina_midtrans_apply(db(), $notification);

if (!$result['handled']) {
    // An unknown order_id will never become known, so retrying is pointless.
    error_log('midtrans-webhook: ignored a notification: ' . ($result['reason'] ?? 'unknown'));

    json_response(['ok' => true, 'ignored' => $result['reason'] ?? 'unknown']);
}

json_response(['ok' => true, 'status' => $result['status'] ?? null]);