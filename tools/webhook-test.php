<?php
declare(strict_types=1);

/**
 * Send a correctly signed Midtrans notification to this installation.
 *
 * The webhook is the one part of the payment flow that cannot be exercised by
 * clicking around the site: Midtrans calls in, we never call out. This tool
 * stands in for Midtrans so the signature check, the database write and the
 * order-state transition can all be proven before a real payment.
 *
 *     php tools/webhook-test.php                 # signed, unknown order
 *     php tools/webhook-test.php --order 12      # signed, real order
 *     php tools/webhook-test.php --bad-signature # must be rejected
 *
 * A signed notification for an order that does not exist answers
 * `{"ok":true,"ignored":"unknown order_id"}` — that is a complete pass: the
 * request reached PHP, the signature verified, and the database was queried.
 *
 * With `--order`, the order is moved to the state the notification describes,
 * which is what a real settlement does. Stock is not adjusted here; this tool
 * is for verifying the wiring, not for staging a payment.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/env.php';
require_once __DIR__ . '/../includes/midtrans.php';

// `:` not `::`. An optional option (`order::`) is only recognised as
// `--order=12`; with a space PHP stores `false` and the value is lost, which is
// what made `--order 12` report "must be a positive integer".
$options = getopt('', ['order:', 'status:', 'bad-signature', 'url:']);

$config = nina_midtrans_config();

if ($config === null) {
    fwrite(STDERR, "Midtrans is not configured. Set MIDTRANS_SERVER_KEY and MIDTRANS_CLIENT_KEY in .env.\n");
    exit(1);
}

$secrets = nina_midtrans_signature_secrets();
$secret  = $secrets[count($secrets) - 1];

$orderId = 'TEST-' . time();
$gross   = '10000.00';
$status  = (string) ($options['status'] ?? 'settlement');

if (isset($options['order'])) {
    require_once __DIR__ . '/../api/db.php';

    $order = filter_var($options['order'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($order === false) {
        fwrite(STDERR, "  --order must be a positive integer\n");
        exit(1);
    }

    // A real order: use its amount and a payment row that belongs to it, so the
    // notification resolves the same way Midtrans' would.
    $stmt = db()->prepare(
        'SELECT p.total_harga, b.order_id FROM pesanan p '
        . 'LEFT JOIN pembayaran b ON b.pesanan_id = p.pesanan_id '
        . 'WHERE p.pesanan_id = :id ORDER BY b.created_at DESC LIMIT 1'
    );
    $stmt->execute([':id' => $order]);
    $row = $stmt->fetch();

    if ($row === false) {
        fwrite(STDERR, "  order {$order} not found\n");
        exit(1);
    }

    if ($row['order_id'] === null) {
        fwrite(STDERR, "  order {$order} has no payment attempt; place it through checkout first\n");
        exit(1);
    }

    $orderId = (string) $row['order_id'];
    $gross   = number_format((float) $row['total_harga'], 2, '.', '');
}

$deliberatelyBad = isset($options['bad-signature']);
$signature = $deliberatelyBad
    ? str_repeat('0', 128)
    : hash('sha512', $orderId . '200' . $gross . $secret);

$body = json_encode([
    'order_id'           => $orderId,
    'status_code'        => '200',
    'gross_amount'       => $gross,
    'transaction_status' => $status,
    'transaction_id'     => 'test-' . $orderId,
    'payment_type'       => 'qris',
    'transaction_time'   => date('Y-m-d H:i:s'),
    'settlement_time'    => date('Y-m-d H:i:s'),
    'fraud_status'       => 'accept',
    'signature_key'      => $signature,
], JSON_UNESCAPED_SLASHES);

$url = (string) ($options['url'] ?? '');
$url = $url !== '' ? $url : 'https://ninarasa.lindhu.dev/api/midtrans-webhook.php';

echo "  endpoint   {$url}\n";
echo "  order_id   {$orderId}\n";
echo "  amount     {$gross}\n";
echo "  status     {$status}\n";
echo '  signature  ' . ($deliberatelyBad ? 'DELIBERATELY INVALID' : 'valid') . "\n";
echo "  signing with " . count($secrets) . " secret(s)\n\n";

if (!function_exists('curl_init')) {
    fwrite(STDERR, "  the curl extension is missing; cannot send\n");
    exit(1);
}

$ch = curl_init($url);

curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 20,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_POSTFIELDS     => $body,
]);

$response = curl_exec($ch);
$code     = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error    = curl_error($ch);

curl_close($ch);

if ($response === false) {
    fwrite(STDERR, "  request failed: {$error}\n");
    exit(1);
}

echo "  HTTP {$code}\n";
echo "  {$response}\n\n";

$decoded = json_decode((string) $response, true);

// With --bad-signature the expected answer is 401, so the verdict inverts:
// a rejection proves the check works, an acceptance proves it does not.
if ($deliberatelyBad) {
    if ($code === 401) {
        echo "  PASS — an invalid signature was rejected, as it must be\n";
        exit(0);
    }

    if ($code === 200) {
        echo "  FAIL — an invalid signature was ACCEPTED.\n";
        echo "  Anyone could mark orders paid. Check nina_midtrans_signature_valid().\n";
        exit(1);
    }

    echo "  FAIL — expected 401, got {$code}\n";
    exit(1);
}

if ($code === 200 && is_array($decoded) && ($decoded['ok'] ?? false) === true) {
    echo "  PASS — signature verified and the notification was applied\n";
    exit(0);
}

if ($code === 401) {
    echo "  FAIL — the signature was rejected.\n";
    echo "  MIDTRANS_SIGNATURE_KEY does not match the key Midtrans signs with.\n";
    exit(1);
}

echo "  FAIL — unexpected response\n";
exit(1);