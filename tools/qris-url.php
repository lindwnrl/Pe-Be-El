<?php
declare(strict_types=1);

/**
 * Print the QRIS image URL for a transaction, so the sandbox simulator can pay it.
 *
 *   php tools/qris-url.php --order=NR-11-E5BB391D
 *   php tools/qris-url.php --pesanan=11
 *
 * Why this exists: Midtrans' sandbox cannot be paid by any real banking or
 * e-wallet app — the QR is not a real QRIS payload. Payment is simulated at
 *
 *     https://simulator.sandbox.midtrans.com/v2/qris/index
 *
 * and that page asks for a **QR Code Image Url**, not the QR string. Snap shows
 * the QR but never the URL, so it has to come from the transaction status API.
 *
 * Paste the printed URL into that field and press "Scan QR".
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/env.php';
require_once __DIR__ . '/../includes/midtrans.php';

$options = getopt('', ['order:', 'pesanan:']);

if (!isset($options['order']) && !isset($options['pesanan'])) {
    fwrite(STDERR, "Usage: php tools/qris-url.php --order=NR-11-XXXX | --pesanan=11\n");
    exit(2);
}

$orderId = isset($options['order']) ? (string) $options['order'] : '';

if ($orderId === '') {
    require_once __DIR__ . '/../api/db.php';

    $pesanan = filter_var($options['pesanan'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($pesanan === false) {
        fwrite(STDERR, "  --pesanan must be a positive integer\n");
        exit(2);
    }

    $stmt = db()->prepare(
        'SELECT order_id FROM pembayaran WHERE pesanan_id = :id '
        . 'ORDER BY pembayaran_id DESC LIMIT 1'
    );
    $stmt->execute([':id' => $pesanan]);
    $found = $stmt->fetchColumn();

    if ($found === false) {
        fwrite(STDERR, "  order {$pesanan} has no payment attempt\n");
        exit(1);
    }

    $orderId = (string) $found;
}

$config = nina_midtrans_config();

if ($config === null) {
    fwrite(STDERR, "  Midtrans is not configured. Set the keys in .env.\n");
    exit(1);
}

echo '  order_id   ' . $orderId . "\n";
echo '  environment ' . ($config['production'] ? 'production' : 'sandbox') . "\n\n";

$result = nina_midtrans_transaction_status($orderId);

if (!$result['ok']) {
    fwrite(STDERR, '  ' . ($result['error'] ?? 'unknown error') . "\n");
    exit(1);
}

$data = $result['data'];

$status = (string) ($data['transaction_status'] ?? 'unknown');
$amount = (string) ($data['gross_amount'] ?? '');
$type   = (string) ($data['payment_type'] ?? '');

echo "  status     {$status}\n";

if ($amount !== '') {
    echo "  amount     {$amount}\n";
}

if ($type !== '') {
    echo "  method     {$type}\n";
}

if ($status !== 'pending') {
    echo "\n  This transaction is '{$status}', not pending — a QR only exists while pending.\n";
    echo "  Place a new order and run this again.\n";
}

$qrUrl = nina_midtrans_extract_qr_url($data);
$derived = false;

// A Snap transaction has no `actions` array; derive the documented path from
// the transaction id and only offer it if Midtrans actually serves an image.
if ($qrUrl === null && $status === 'pending') {
    $candidate = nina_midtrans_derived_qr_url($data);

    if ($candidate !== null) {
        echo "\n  No actions in the response (Snap transaction). Probing the derived URL…\n";

        if (nina_midtrans_url_is_image($candidate)) {
            $qrUrl = $candidate;
            $derived = true;
        } else {
            echo "  That URL did not return an image.\n";
        }
    }
}

if ($qrUrl === null) {
    echo "\n  No QR action in the response. The transaction is not a QRIS charge,\n";
    echo "  or it has already been paid or expired.\n";

    if (isset($data['actions']) && is_array($data['actions'])) {
        echo "  Available actions:\n";

        foreach ($data['actions'] as $action) {
            if (is_array($action)) {
                echo '    - ' . ($action['name'] ?? '?') . "\n";
            }
        }
    }

    exit(1);
}

echo "\n  QR image URL" . ($derived ? ' (derived from transaction_id)' : '') . ":\n";
echo '  ' . $qrUrl . "\n\n";
echo "  Paste that into the simulator's \"QR Code Image Url\" field:\n";
echo "  https://simulator.sandbox.midtrans.com/v2/qris/index\n\n";
echo "  It expires with the transaction, so use it promptly.\n";