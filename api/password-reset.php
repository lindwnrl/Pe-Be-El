<?php
declare(strict_types=1);

/**
 * Password reset endpoint.
 *
 *   POST { action: "request", identifier }
 *        → 200 always, except when the deployment itself is broken (500)
 *   POST { action: "reset", token, password, confirm_password }
 *        → { ok: true, redirect } or 400 with a reason
 *
 * Two actions over one URL because both are the same feature; the shape of the
 * body picks the branch.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/../includes/session-boot.php';
require __DIR__ . '/../includes/password-reset.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

require_json_request();

$startedAt = microtime(true);

$input  = request_input();
$action = (string) ($input['action'] ?? '');

if ($action === 'request') {
    $identifier = trim((string) ($input['identifier'] ?? $input['email'] ?? ''));

    if ($identifier === '') {
        json_response(['ok' => false, 'error' => 'Masukkan email atau username Anda.'], 400);
    }

    $outcome = nina_password_reset_request(db(), $identifier);

    // Equalise the response time: the known-account path inserts a row and sends
    // mail, the other does not, and the difference was measurable.
    nina_reset_pad($startedAt);

    if ($outcome === 'failed') {
        // A real infrastructure problem. Saying "we sent it" here is what hid a
        // missing table for a whole afternoon.
        json_response([
            'ok'    => false,
            'error' => 'Layanan email sedang tidak tersedia. Silakan hubungi admin kedai.',
        ], 503);
    }

    json_response([
        'ok'      => true,
        'message' => 'Jika akun itu terdaftar, kami sudah mengirim tautan untuk mengatur ulang password. '
            . 'Tautan berlaku selama 1 jam.',
    ]);
}

if ($action === 'reset') {
    $token    = trim((string) ($input['token'] ?? ''));
    $password = (string) ($input['password'] ?? '');
    $confirm  = (string) ($input['confirm_password'] ?? '');

    if ($token === '') {
        json_response(['ok' => false, 'error' => 'Tautan reset tidak lengkap.'], 400);
    }

    if ($password === '') {
        json_response(['ok' => false, 'error' => 'Password baru wajib diisi.'], 400);
    }

    if ($password !== $confirm) {
        json_response(['ok' => false, 'error' => 'Password dan konfirmasi tidak cocok.'], 400);
    }

    // Length rules live with the policy, which needs the account's role — the
    // reset function looks that up and reports the failure itself.
    $result = nina_password_reset_consume(db(), $token, $password);

    if (!$result['ok']) {
        json_response(['ok' => false, 'error' => $result['error']], 400);
    }

    json_response(['ok' => true, 'redirect' => '/Login.php?reset=1']);
}

json_response(['ok' => false, 'error' => 'Aksi tidak dikenal.'], 400);
