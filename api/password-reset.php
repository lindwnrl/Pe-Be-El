<?php
declare(strict_types=1);

/**
 * Password recovery endpoint.
 *
 *   POST { action: "request", identifier }
 *        → { ok, challenge, message, retry_after? }
 *
 *   POST { action: "reset", challenge, code, password, confirm_password }
 *        → { ok, redirect } | { ok: false, error, attempts_left }
 *
 * Nothing is delivered in a URL: the challenge is a body value, the code is
 * mailed, and the password is submitted. That is the whole point of the flow.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/../includes/session-boot.php';
require __DIR__ . '/../includes/password-reset.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

require_json_request();

$input  = request_input();
$action = (string) ($input['action'] ?? '');

if ($action === 'request') {
    $identifier = trim((string) ($input['identifier'] ?? $input['email'] ?? ''));

    if ($identifier === '') {
        json_response(['ok' => false, 'error' => 'Masukkan email atau username Anda.'], 400);
    }

    $result = nina_password_reset_request(db(), $identifier);

    if ($result['outcome'] === 'failed') {
        // A real infrastructure problem. Saying "we sent it" here is what once
        // hid a missing table for a whole afternoon.
        json_response([
            'ok'    => false,
            'error' => 'Layanan email sedang tidak tersedia. Silakan hubungi admin kedai.',
        ], 503);
    }

    if ($result['outcome'] === 'throttled') {
        $wait = (int) $result['retry_after'];

        // Safe to report: the limit is keyed on what was typed and on the IP,
        // never on whether the account exists.
        json_response([
            'ok'          => false,
            'error'       => 'Terlalu banyak permintaan. Coba lagi dalam ' . $wait . ' detik.',
            'retry_after' => $wait,
            'challenge'   => $result['challenge'],
        ], 429);
    }

    // 'sent' and 'skipped' answer identically, and both carry a challenge, so
    // the browser cannot tell whether the address exists.
    json_response([
        'ok'        => true,
        'challenge' => $result['challenge'],
        'message'   => 'Jika akun itu terdaftar, kode sudah dikirim ke emailnya. '
            . 'Kode berlaku ' . NINA_OTP_TTL_MINUTES . ' menit.',
    ]);
}

if ($action === 'reset') {
    $challenge = trim((string) ($input['challenge'] ?? ''));
    $code      = (string) ($input['code'] ?? '');
    $password  = (string) ($input['password'] ?? '');
    $confirm   = (string) ($input['confirm_password'] ?? '');

    if ($challenge === '' || $code === '') {
        json_response(['ok' => false, 'error' => 'Lengkapi kode dan password baru.'], 400);
    }

    if ($password !== $confirm) {
        json_response(['ok' => false, 'error' => 'Password dan konfirmasi tidak cocok.'], 400);
    }

    // Length rules live with the policy, which needs the account's role — the
    // reset function resolves that itself and reports the failure.
    $result = nina_password_reset_consume(db(), $challenge, $code, $password);

    if (!$result['ok']) {
        json_response([
            'ok'            => false,
            'error'         => $result['error'],
            'attempts_left' => $result['attempts_left'],
        ], 400);
    }

    json_response(['ok' => true, 'redirect' => '/Login.php?reset=1']);
}

json_response(['ok' => false, 'error' => 'Aksi tidak dikenal.'], 400);
