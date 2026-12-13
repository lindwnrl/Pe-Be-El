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
 * the QR but never the URL, so it has to be fetched from the transaction status
 * API and derived from `transaction_id`.
 *
 * One order may hold several payment attempts — every "Bayar sekarang" opens a
 * new one, because Midtrans refuses a reused order_id. All of them are listed,
 * and the first that is still pending is the one whose QR is offered.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/env.php';
require_once __DIR__ . '/../includes/midtrans.php';

$options = getopt('', ['order:', 'pesanan:']);

if (!isset($options['order']) && !isset($options['pesanan'])) {
    fwrite(STDERR, "Usage: php tools/qris-url.php --order=NR-11-XXXX | --pesanan=11\n");
    exit(2);
}

$config = nina_midtrans_config();

if ($config === null) {
    fwrite(STDERR, "  Midtrans is not configured. Set the keys in .env.\n");
    exit(1);
}

echo '  environment ' . ($config['production'] ? 'production' : 'sandbox') . "\n\n";

// --- Which transaction(s) to ask about ---------------------------------------

$candidates = [];

if (isset($options['order'])) {
    $candidates = [(string) $options['order']];
} else {
    require_once __DIR__ . '/../api/db.php';

    $pesanan = filter_var($options['pesanan'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($pesanan === false) {
        fwrite(STDERR, "  --pesanan must be a positive integer\n");
        exit(2);
    }

    $stmt = db()->prepare(
        'SELECT order_id, status, created_at FROM pembayaran '
        . 'WHERE pesanan_id = :id ORDER BY pembayaran_id DESC'
    );
    $stmt->execute([':id' => $pesanan]);
    $attempts = $stmt->fetchAll();

    if ($attempts === []) {
        fwrite(STDERR, "  order {$pesanan} has no payment attempt\n");
        exit(1);
    }

    if (count($attempts) > 1) {
        echo '  order ' . $pesanan . ' has ' . count($attempts) . " payment attempts:\n";

        foreach ($attempts as $attempt) {
            printf(
                "    %-24s %-10s %s\n",
                $attempt['order_id'],
                $attempt['status'],
                substr((string) $attempt['created_at'], 0, 19)
            );
        }

        echo "\n";
    }

    $candidates = array_map(
        static fn (array $row): string => (string) $row['order_id'],
        $attempts
    );
}

// --- Ask Midtrans about each, keep the first still payable --------------------

$chosen  = null;
$data    = null;
$lastErr = null;

foreach ($candidates as $candidate) {
    $result = nina_midtrans_transaction_status($candidate);

    if (!$result['ok']) {
        $lastErr = $result['error'] ?? 'unknown error';
        continue;
    }

    $status = (string) ($result['data']['transaction_status'] ?? 'unknown');

    if (count($candidates) > 1) {
        printf("  %-24s %s\n", $candidate, $status);
    }

    if ($chosen === null) {
        $chosen = $candidate;
        $data   = $result['data'];
    }

    // A pending transaction is the only one with a payable QR.
    if ($status === 'pending') {
        $chosen = $candidate;
        $data   = $result['data'];
        break;
    }
}

if ($chosen === null || $data === null) {
    fwrite(STDERR, '  ' . ($lastErr ?? 'Midtrans returned nothing usable') . "\n");
    exit(1);
}

$status = (string) ($data['transaction_status'] ?? 'unknown');
$amount = (string) ($data['gross_amount'] ?? '');
$type   = (string) ($data['payment_type'] ?? '');

echo "\n  order_id   {$chosen}\n";
echo "  status     {$status}\n";

if ($amount !== '') {
    echo "  amount     {$amount}\n";
}

if ($type !== '') {
    echo "  method     {$type}\n";
}

if ($status !== 'pending') {
    echo "\n  Nothing is pending, so there is no QR to pay. Place a new order,\n";
    echo "  or click \"Bayar sekarang\" to open a fresh attempt.\n";
    exit(1);
}

// --- The QR image ------------------------------------------------------------

$qrUrl   = nina_midtrans_extract_qr_url($data);
$derived = false;

// A Snap transaction carries no `actions` array — that only appears on a Core
// API charge. The image still lives at the documented path, so derive it from
// transaction_id and only offer it when Midtrans really serves an image.
if ($qrUrl === null) {
    $candidate = nina_midtrans_derived_qr_url($data);

    if ($candidate !== null) {
        echo "\n  No actions in the response (Snap transaction). Probing the derived URL…\n";

        if (nina_midtrans_url_is_image($candidate)) {
            $qrUrl   = $candidate;
            $derived = true;
        } else {
            echo "  That URL did not return an image.\n";
            echo "  Open the Snap sheet instead and copy the QR image address from the browser.\n";
        }
    }
}

if ($qrUrl === null) {
    echo "\n  No QR image could be produced for this transaction.\n";
    exit(1);
}

echo "\n  QR image URL" . ($derived ? ' (derived from transaction_id)' : '') . ":\n";
echo '  ' . $qrUrl . "\n\n";
echo "  Paste that into the simulator's \"QR Code Image Url\" field:\n";
echo "  https://simulator.sandbox.midtrans.com/v2/qris/index\n\n";
echo "  It expires with the transaction, so use it promptly.\n";