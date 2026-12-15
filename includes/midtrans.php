<?php
declare(strict_types=1);

/**
 * Midtrans Snap.
 *
 * Two halves that never meet:
 *
 *   - The browser asks this application for a Snap token, receives it together
 *     with the public client key, and hands it to snap.js. The Server Key never
 *     leaves the host.
 *   - Midtrans posts a notification to `api/midtrans-webhook.php` once the
 *     customer has paid (or the transaction expired). That endpoint verifies the
 *     SHA-512 signature before believing a single field of it.
 *
 * Nothing here trusts the browser: the amount comes from the database row, and
 * the order status changes only from a signed notification.
 *
 * Configuration, all optional so a host without a Midtrans account still runs:
 *
 *   MIDTRANS_SERVER_KEY         secret; Basic auth on Snap API calls
 *   MIDTRANS_CLIENT_KEY         public; embedded in the page
 *   MIDTRANS_IS_PRODUCTION      `true` for real money, anything else is sandbox
 *   MIDTRANS_NOTIFICATION_URL   where Midtrans should post; defaults to APP_URL
 *   MIDTRANS_SIGNATURE_KEY      optional; see nina_midtrans_signature_secrets()
 */

require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/reservation.php';

/** Payment states this application recognises. */
const NINA_MIDTRANS_PAID_STATUSES = ['capture', 'settlement'];

/** States that end an attempt badly; the reserved stock is returned. */
const NINA_MIDTRANS_DEAD_STATUSES = ['deny', 'cancel', 'expire', 'failure'];

/** Read an env var, treating empty as unset. */
function nina_midtrans_env(string $key): ?string
{
    $value = getenv($key);

    return $value === false || trim($value) === '' ? null : trim($value);
}

/** True when the configured keys belong to a production account. */
function nina_midtrans_is_production(): bool
{
    return strtolower(nina_midtrans_env('MIDTRANS_IS_PRODUCTION') ?? '') === 'true';
}

/**
 * Everything needed to talk to Midtrans, or null when it is not set up.
 *
 * @return array{server_key:string, client_key:string, production:bool, notification_url:?string}|null
 */
function nina_midtrans_config(): ?array
{
    static $resolved = false;
    static $config = null;

    if ($resolved) {
        return $config;
    }

    $resolved = true;

    $server = nina_midtrans_env('MIDTRANS_SERVER_KEY');
    $client = nina_midtrans_env('MIDTRANS_CLIENT_KEY');

    // Half-configured is worse than absent: the page would render a payment
    // button that cannot work. Treat it as off.
    if ($server === null || $client === null) {
        return $config = null;
    }

    $notification = nina_midtrans_env('MIDTRANS_NOTIFICATION_URL');
    $appUrl       = nina_midtrans_env('APP_URL');

    if ($notification === null && $appUrl !== null) {
        $notification = rtrim($appUrl, '/') . '/api/midtrans-webhook.php';
    }

    return $config = [
        'server_key'       => $server,
        'client_key'       => $client,
        'production'       => nina_midtrans_is_production(),
        'notification_url' => $notification,
        'signature_key'    => nina_midtrans_env('MIDTRANS_SIGNATURE_KEY'),
    ];
}

/**
 * Which environment a key appears to belong to, from its prefix.
 *
 * Older Midtrans accounts prefix keys with the environment — `SB-Mid-server-…`
 * for sandbox, `Mid-server-…` for production. Current accounts use no prefix at
 * all, so this returns null when the shape is unrecognised. It is a hint for
 * diagnostics only; the endpoint actually called is decided by
 * `MIDTRANS_IS_PRODUCTION`, never by the key.
 *
 * The mismatch it detects is real and quiet: a production key sent to the
 * sandbox API is rejected with a bare `ditolak`, which reads like a permissions
 * problem and is easy to chase for an hour.
 */
function nina_midtrans_key_environment(string $key): ?string
{
    if (str_starts_with($key, 'SB-Mid-')) {
        return 'sandbox';
    }

    if (str_starts_with($key, 'Mid-')) {
        return 'production';
    }

    return null;
}

/** True when online payment is available on this host. */
function nina_midtrans_enabled(): bool
{
    return nina_midtrans_config() !== null;
}

/** Snap's transaction endpoint for the configured environment. */
function nina_midtrans_snap_url(): string
{
    $config = nina_midtrans_config();

    if ($config !== null && $config['production']) {
        return 'https://app.midtrans.com/snap/v1/transactions';
    }

    return 'https://app.sandbox.midtrans.com/snap/v1/transactions';
}

/** What the browser is allowed to know. */
function nina_midtrans_public_config(): ?array
{
    $config = nina_midtrans_config();

    if ($config === null) {
        return null;
    }

    return [
        'client_key' => $config['client_key'],
        'production' => $config['production'],
        'snap_js'    => $config['production']
            ? 'https://app.midtrans.com/snap/snap.js'
            : 'https://app.sandbox.midtrans.com/snap/snap.js',
    ];
}

/**
 * One payment attempt's identifier.
 *
 * Unique per attempt, because Midtrans rejects a reused order_id. Retrying an
 * unpaid order therefore opens a new attempt rather than reusing its row.
 */
function nina_midtrans_order_id(int $pesananId): string
{
    return sprintf('NR-%d-%s', $pesananId, strtoupper(bin2hex(random_bytes(4))));
}

/**
 * Signature over the fields Midtrans signed.
 *
 * SHA-512 of order_id + status_code + gross_amount + Server Key, compared with
 * a constant-time function so a wrong answer cannot be timed out of us.
 */
function nina_midtrans_signature(string $orderId, string $statusCode, string $grossAmount, string $serverKey): string
{
    return hash('sha512', $orderId . $statusCode . $grossAmount . $serverKey);
}

/**
 * Secrets a notification signature may be computed from.
 *
 * Midtrans once had a single "Server Key" used for both API authentication and
 * notification signatures. The dashboard now separates them: a
 * **Signature Secret Key** signs notifications, and named **Server Keys** are
 * issued per integration for API authentication. On older accounts the two
 * values are identical.
 *
 * Rather than guess which account shape a host has, a notification is accepted
 * when it verifies against any configured secret. That is not a weakening:
 * every candidate is a secret, and an attacker who knows none of them cannot
 * produce any of the hashes.
 *
 * @return list<string>
 */
function nina_midtrans_signature_secrets(): array
{
    $config = nina_midtrans_config();

    if ($config === null) {
        return [];
    }

    $secrets = [$config['server_key']];

    if ($config['signature_key'] !== null && $config['signature_key'] !== '') {
        $secrets[] = $config['signature_key'];
    }

    return array_values(array_unique($secrets));
}

/** True when a notification really came from Midtrans. */
function nina_midtrans_signature_valid(array $notification): bool
{
    if (nina_midtrans_config() === null) {
        return false;
    }

    $required = ['order_id', 'status_code', 'gross_amount', 'signature_key'];

    foreach ($required as $field) {
        if (!isset($notification[$field]) || !is_scalar($notification[$field])) {
            return false;
        }
    }

    $given = (string) $notification['signature_key'];

    foreach (nina_midtrans_signature_secrets() as $secret) {
        $expected = nina_midtrans_signature(
            (string) $notification['order_id'],
            (string) $notification['status_code'],
            (string) $notification['gross_amount'],
            $secret
        );

        if (hash_equals($expected, $given)) {
            return true;
        }
    }

    return false;
}

/**
 * Collapse Midtrans' vocabulary into one we can store.
 *
 * `capture` arrives before a fraud review finishes, so a challenge is not yet
 * money: it stays pending until the review passes.
 */
function nina_midtrans_payment_status(string $transactionStatus, ?string $fraudStatus): ?string
{
    switch ($transactionStatus) {
        case 'capture':
            return $fraudStatus === 'challenge' ? 'pending' : 'capture';
        case 'settlement':
            return 'settlement';
        case 'pending':
            return 'pending';
        case 'deny':
            return 'deny';
        case 'cancel':
            return 'cancel';
        case 'expire':
            return 'expire';
        case 'failure':
            return 'failure';
        case 'refund':
        case 'partial_refund':
            return 'refund';
        default:
            return null;
    }
}

/** The order state implied by a payment state. */
function nina_midtrans_order_status(string $paymentStatus): string
{
    if (in_array($paymentStatus, NINA_MIDTRANS_PAID_STATUSES, true)) {
        return 'dibayar';
    }

    if (in_array($paymentStatus, NINA_MIDTRANS_DEAD_STATUSES, true)) {
        return 'gagal';
    }

    if ($paymentStatus === 'refund') {
        return 'dibatalkan';
    }

    return 'menunggu_pembayaran';
}

/**
 * Create a Snap transaction and record the attempt.
 *
 * The order row is already committed when this runs, so a network failure here
 * leaves a pending order that can be paid later from "Pesanan Saya" — never a
 * half-written order inside a transaction that also holds row locks.
 *
 * @param  array<int,array{nama:string,jumlah:int,harga:float}> $lines
 * @return array{ok:bool, token?:string, redirect_url?:string, order_id?:string, error?:string}
 */
function nina_midtrans_start_payment(
    PDO $pdo,
    int $pesananId,
    float $total,
    ?string $email,
    ?string $nama,
    ?array $expiry = null
): array {
    $config = nina_midtrans_config();

    if ($config === null) {
        return ['ok' => false, 'error' => 'Pembayaran daring belum dikonfigurasi.'];
    }

    $orderId  = nina_midtrans_order_id($pesananId);
    $amount   = (int) round($total);
    $snapBody = [
        'transaction_details' => [
            'order_id'     => $orderId,
            'gross_amount' => $amount,
        ],
    ];

    // Where Snap sends the browser once it closes. Built from APP_URL, never
    // from the request's Host header, which the visitor controls.
    $appUrl = nina_midtrans_env('APP_URL');

    if ($appUrl !== null) {
        $snapBody['callbacks'] = ['finish' => rtrim($appUrl, '/') . '/PesananSaya.php'];
    }

    // The transaction cannot outlive the table hold: if Snap is opened at
    // minute 14, its own expiry is still minute 15 of the reservation.
    if ($expiry !== null) {
        $snapBody['expiry'] = $expiry;
    }

    if ($email !== null && $email !== '') {
        $snapBody['customer_details'] = [
            'first_name' => $nama !== null && $nama !== '' ? $nama : 'Pelanggan',
            'email'      => $email,
        ];
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO pembayaran (pesanan_id, order_id, status, jumlah) '
            . "VALUES (:pesanan, :order_id, 'pending', :jumlah) "
            . 'RETURNING pembayaran_id'
        );
        $stmt->execute([
            ':pesanan'  => $pesananId,
            ':order_id' => $orderId,
            ':jumlah'   => $total,
        ]);
        $pembayaranId = (int) $stmt->fetchColumn();
    } catch (PDOException $e) {
        error_log('midtrans: could not record the attempt: ' . $e->getMessage());

        return ['ok' => false, 'error' => 'Pembayaran gagal disiapkan.'];
    }

    $response = nina_midtrans_snap_request($config, $snapBody);

    if (!$response['ok']) {
        error_log('midtrans: snap rejected the transaction: ' . $response['error']);

        return ['ok' => false, 'order_id' => $orderId, 'error' => $response['error']];
    }

    try {
        $stmt = $pdo->prepare(
            'UPDATE pembayaran SET snap_token = :token, redirect_url = :url, updated_at = now() '
            . 'WHERE pembayaran_id = :id'
        );
        $stmt->execute([
            ':token' => $response['token'],
            ':url'   => $response['redirect_url'],
            ':id'    => $pembayaranId,
        ]);
    } catch (PDOException $e) {
        error_log('midtrans: could not store the token: ' . $e->getMessage());
    }

    return [
        'ok'           => true,
        'token'        => $response['token'],
        'redirect_url' => $response['redirect_url'],
        'order_id'     => $orderId,
    ];
}

/**
 * Pull the QR image URL out of a Midtrans status or charge response.
 *
 * A QRIS transaction carries an `actions` array; the entry named
 * `generate-qr-code` (or `-v2`) holds a URL that returns the QR as an image.
 * That URL is what Midtrans' sandbox simulator wants — it asks for a "QR Code
 * Image Url", not the QR string itself.
 *
 * Pure: no I/O, so it can be tested against a captured response.
 */
function nina_midtrans_extract_qr_url(array $response): ?string
{
    $actions = $response['actions'] ?? null;

    if (!is_array($actions)) {
        return null;
    }

    // v2 first: the newer form encodes the acquirer reference, and the old one
    // is kept for compatibility rather than because it is preferred.
    foreach (['generate-qr-code-v2', 'generate-qr-code'] as $wanted) {
        foreach ($actions as $action) {
            if (!is_array($action) || ($action['name'] ?? null) !== $wanted) {
                continue;
            }

            $url = $action['url'] ?? null;

            if (is_string($url) && $url !== '') {
                return $url;
            }
        }
    }

    return null;
}

/**
 * The QR image URL for a transaction, when Midtrans did not list it.
 *
 * A Snap transaction's status response carries no `actions` array — that is
 * only present on a Core API charge. The QR image still exists at the
 * documented path:
 *
 *     {api}/v2/qris/{transaction_id}/qr-code
 *
 * so the URL can be derived from the transaction id, which the status response
 * always includes. Deriving it is not a guess about the format: it is the same
 * URL Midtrans itself puts in `actions` for a charge response.
 */
function nina_midtrans_derived_qr_url(array $response): ?string
{
    $transactionId = $response['transaction_id'] ?? null;

    if (!is_string($transactionId) || $transactionId === '') {
        return null;
    }

    return nina_midtrans_api_base() . '/v2/qris/' . rawurlencode($transactionId) . '/qr-code';
}

/**
 * True when a URL answers with an image.
 *
 * The derived URL is only useful if Midtrans actually serves a QR there, which
 * depends on the acquirer and the transaction's age. Checking the content type
 * turns a dead link into a clear answer instead of a broken simulator screen.
 */
function nina_midtrans_url_is_image(string $url): bool
{
    if (!function_exists('curl_init')) {
        return false;
    }

    $config = nina_midtrans_config();

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_NOBODY         => false,
        CURLOPT_USERPWD        => $config !== null ? $config['server_key'] . ':' : '',
    ]);

    $body = curl_exec($ch);
    $type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    return $code === 200
        && $body !== false
        && $body !== ''
        && str_starts_with(strtolower($type), 'image/');
}

/** Base URL of the Midtrans transaction API for the configured environment. */
function nina_midtrans_api_base(): string
{
    $config = nina_midtrans_config();

    return $config !== null && $config['production']
        ? 'https://api.midtrans.com'
        : 'https://api.sandbox.midtrans.com';
}

/**
 * Fetch one transaction's status.
 *
 * @return array{ok:bool, data?:array, error?:string}
 */
function nina_midtrans_transaction_status(string $orderId): array
{
    $config = nina_midtrans_config();

    if ($config === null) {
        return ['ok' => false, 'error' => 'Pembayaran daring belum dikonfigurasi.'];
    }

    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'Ekstensi curl tidak tersedia.'];
    }

    $url = nina_midtrans_api_base() . '/v2/' . rawurlencode($orderId) . '/status';

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        CURLOPT_USERPWD        => $config['server_key'] . ':',
    ]);

    $raw    = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error  = curl_error($ch);

    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'error' => 'Tidak dapat menghubungi Midtrans: ' . $error];
    }

    $decoded = json_decode((string) $raw, true);

    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'Jawaban Midtrans tidak dapat dibaca.'];
    }

    if ($status === 404) {
        return ['ok' => false, 'error' => 'Transaksi tidak ditemukan di Midtrans.'];
    }

    if ($status === 401) {
        return ['ok' => false, 'error' => 'Server Key ditolak Midtrans (HTTP 401): kunci salah atau milik environment lain.'];
    }

    if ($status === 403) {
        // Not a bad key — a key without the permission. The status endpoint is
        // Core API, so a key generated for Snap Checkout alone is refused here
        // while Snap itself keeps working. That split is easy to miss.
        return [
            'ok'    => false,
            'error' => 'Server Key tidak punya izin Core API (HTTP 403). '
                . 'Endpoint status termasuk Core API; Snap Checkout tidak cukup. '
                . 'Buat Server Key baru dengan Core API = Read dan Snap Checkout = Write.',
        ];
    }

    if ($status < 200 || $status >= 300) {
        $message = (string) ($decoded['status_message'] ?? 'HTTP ' . $status);

        return ['ok' => false, 'error' => 'Midtrans menolak permintaan: ' . $message];
    }

    return ['ok' => true, 'data' => $decoded];
}

/**
 * POST to Snap.
 *
 * @return array{ok:bool, token?:string, redirect_url?:string, error?:string}
 */
function nina_midtrans_snap_request(array $config, array $payload): array
{
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'Ekstensi curl tidak tersedia.'];
    }

    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    if ($body === false) {
        return ['ok' => false, 'error' => 'Permintaan pembayaran tidak dapat disusun.'];
    }

    $ch = curl_init(nina_midtrans_snap_url());

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 20,
        CURLOPT_HTTPHEADER     => [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode($config['server_key'] . ':'),
        ],
        CURLOPT_POSTFIELDS     => $body,
    ]);

    $raw    = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error  = curl_error($ch);

    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'error' => 'Tidak dapat menghubungi Midtrans: ' . $error];
    }

    $decoded = json_decode((string) $raw, true);

    if ($status < 200 || $status >= 300 || !is_array($decoded)) {
        $message = is_array($decoded)
            ? (string) ($decoded['error_messages'][0] ?? $decoded['status_message'] ?? 'ditolak')
            : 'HTTP ' . $status;

        return ['ok' => false, 'error' => 'Midtrans menolak permintaan: ' . $message];
    }

    if (empty($decoded['token'])) {
        return ['ok' => false, 'error' => 'Midtrans tidak mengembalikan token.'];
    }

    return [
        'ok'           => true,
        'token'        => (string) $decoded['token'],
        'redirect_url' => (string) ($decoded['redirect_url'] ?? ''),
    ];
}

/**
 * Apply a signed notification.
 *
 * Idempotent: Midtrans retries until it receives a 2xx, so one body may arrive
 * several times. Rather than trusting a single row, the order's state is
 * recomputed from *every* attempt on that order. That matters because a retry
 * creates a second row: an old attempt expiring must not cancel an order whose
 * newer attempt is still waiting for the customer to finish paying.
 *
 * @return array{handled:bool, status?:string, reason?:string}
 */
function nina_midtrans_apply(PDO $pdo, array $notification): array
{
    $orderId = (string) ($notification['order_id'] ?? '');

    if ($orderId === '') {
        return ['handled' => false, 'reason' => 'order_id missing'];
    }

    $paymentStatus = nina_midtrans_payment_status(
        (string) ($notification['transaction_status'] ?? ''),
        isset($notification['fraud_status']) ? (string) $notification['fraud_status'] : null
    );

    if ($paymentStatus === null) {
        return ['handled' => false, 'reason' => 'unknown transaction_status'];
    }

    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            'SELECT pembayaran_id, pesanan_id, status '
            . 'FROM pembayaran WHERE order_id = :order_id FOR UPDATE'
        );
        $stmt->execute([':order_id' => $orderId]);
        $payment = $stmt->fetch();

        if ($payment === false) {
            $pdo->rollBack();

            return ['handled' => false, 'reason' => 'unknown order_id'];
        }

        $pesananId = (int) $payment['pesanan_id'];

        // Lock the order too, so two notifications for the same order cannot
        // interleave their recomputation.
        $stmt = $pdo->prepare(
            'SELECT status_pesanan, reservasi_id FROM pesanan WHERE pesanan_id = :id FOR UPDATE'
        );
        $stmt->execute([':id' => $pesananId]);
        $order = $stmt->fetch();
        $orderStatus = (string) ($order['status_pesanan'] ?? '');
        $reservasiId = isset($order['reservasi_id']) && $order['reservasi_id'] !== null
            ? (int) $order['reservasi_id']
            : null;

        // A late duplicate must not walk money back. Keep the settled state on
        // the row, but still record the fields it carries: an earlier
        // notification may have arrived without settlement_time or payment_type.
        $effective = $paymentStatus;

        if (in_array((string) $payment['status'], NINA_MIDTRANS_PAID_STATUSES, true) && $paymentStatus !== 'refund') {
            $effective = (string) $payment['status'];
        }

        $paidAt = in_array($effective, NINA_MIDTRANS_PAID_STATUSES, true)
            ? ($notification['settlement_time'] ?? $notification['transaction_time'] ?? null)
            : null;

        $pdo->prepare(
            'UPDATE pembayaran SET '
            . 'status = :status, metode = :metode, transaction_id = :transaction_id, '
            . 'fraud_status = :fraud, raw = :raw, updated_at = now(), '
            . 'paid_at = COALESCE(CAST(:paid_at AS timestamptz), paid_at) '
            . 'WHERE pembayaran_id = :id'
        )->execute([
            ':status'         => $effective,
            ':metode'         => isset($notification['payment_type']) ? (string) $notification['payment_type'] : null,
            ':transaction_id' => isset($notification['transaction_id']) ? (string) $notification['transaction_id'] : null,
            ':fraud'          => isset($notification['fraud_status']) ? (string) $notification['fraud_status'] : null,
            ':raw'            => json_encode($notification, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':paid_at'        => $paidAt,
            ':id'             => (int) $payment['pembayaran_id'],
        ]);

        // The order may already be paid; the row update above was still worth
        // doing, so stop here rather than re-deriving the order state. The
        // reservation confirmation is idempotent, so a duplicate notification
        // still nudges a reservation that somehow missed the first one.
        if (in_array($orderStatus, ['dibayar', 'selesai'], true) && $paymentStatus !== 'refund') {
            if ($reservasiId !== null && !nina_reservation_confirm_payment($pdo, $reservasiId)) {
                error_log(
                    'midtrans: paid order ' . $pesananId
                    . ' could not confirm reservation ' . $reservasiId
                );
            }

            $pdo->commit();

            return ['handled' => true, 'status' => $effective, 'reason' => 'already paid'];
        }

        // Recompute from every attempt, newest state wins.
        $stmt = $pdo->prepare('SELECT status FROM pembayaran WHERE pesanan_id = :id');
        $stmt->execute([':id' => $pesananId]);
        $statuses = array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));

        if (in_array('refund', $statuses, true)) {
            $resolved = 'dibatalkan';
        } elseif (array_intersect($statuses, NINA_MIDTRANS_PAID_STATUSES) !== []) {
            $resolved = 'dibayar';
        } elseif (in_array('pending', $statuses, true)) {
            $resolved = 'menunggu_pembayaran';
        } else {
            $resolved = 'gagal';
        }

        $pdo->prepare('UPDATE pesanan SET status_pesanan = :status WHERE pesanan_id = :id')
            ->execute([':status' => $resolved, ':id' => $pesananId]);

        // Stock goes back only when the order is finally dead and nothing was
        // ever returned for it. The order keeps its rows so the receipt and the
        // report still explain what happened.
        if ($resolved === 'gagal') {
            $stmt = $pdo->prepare(
                'SELECT 1 FROM pembayaran WHERE pesanan_id = :id AND stock_returned = true LIMIT 1'
            );
            $stmt->execute([':id' => $pesananId]);

            if ($stmt->fetchColumn() === false) {
                $pdo->prepare(
                    'UPDATE menu m SET stok = m.stok + d.jumlah '
                    . 'FROM detail_pesanan d '
                    . 'WHERE d.pesanan_id = :pesanan AND d.menu_id = m.menu_id'
                )->execute([':pesanan' => $pesananId]);

                $pdo->prepare('UPDATE pembayaran SET stock_returned = true WHERE pesanan_id = :id')
                    ->execute([':id' => $pesananId]);
            }
        }

        // A reservation is a hold until money arrives. Settlement confirms it;
        // a dead order releases the hold when no other live order depends on it.
        if ($reservasiId !== null) {
            if ($resolved === 'dibayar') {
                if (!nina_reservation_confirm_payment($pdo, $reservasiId)) {
                    error_log(
                        'midtrans: paid order ' . $pesananId
                        . ' could not confirm reservation ' . $reservasiId
                    );
                }
            } elseif ($resolved === 'gagal' || $resolved === 'dibatalkan') {
                nina_reservation_release_unused($pdo, $reservasiId, $pesananId);
            }
        }

        $pdo->commit();

        return ['handled' => true, 'status' => $effective, 'order_status' => $resolved];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('midtrans: notification could not be applied: ' . $e->getMessage());

        return ['handled' => false, 'reason' => 'storage failure'];
    }
}
