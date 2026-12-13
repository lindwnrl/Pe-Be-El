<?php
declare(strict_types=1);

/**
 * Admin order history.
 *
 *   GET ?from=2026-12-01&to=2026-12-13&status=dibayar&q=rah&page=2
 *
 * Every order, newest first, filterable by date range, status and a free-text
 * search over order number, customer name and the Midtrans order id. Twenty per
 * page.
 *
 * This is not a report — `sales-daily.php` and `best-sellers.php` already cover
 * aggregate revenue. The question here is "what happened to order #37?", which
 * is why each row carries its payment attempts: an order can have several, and
 * only one of them can hold the money.
 *
 * Customer contact details are returned for the detail view only, never in the
 * list, so the table itself stays about orders rather than people.
 */

require __DIR__ . '/../db.php';
require __DIR__ . '/../../includes/auth.php';

require_admin();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    json_response(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

const NINA_HISTORY_PER_PAGE = 20;
const NINA_HISTORY_STATUSES = ['menunggu_pembayaran', 'dibayar', 'selesai', 'gagal', 'dibatalkan'];

/** Escape the wildcards so a typed `%` searches for a literal percent sign. */
function nina_history_like(string $value): string
{
    return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value) . '%';
}

$pdo = db();

// --- Filters ----------------------------------------------------------------

$from   = trim((string) ($_GET['from'] ?? ''));
$to     = trim((string) ($_GET['to'] ?? ''));
$status = trim((string) ($_GET['status'] ?? ''));
$query  = trim((string) ($_GET['q'] ?? ''));
$page   = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($page === false) {
    $page = 1;
}

$where  = [];
$params = [];

// A shape check is not enough: `2026-13-99` matches the pattern and then makes
// PostgreSQL raise on the cast, turning a bad request into a 500.
$isDate = static function (string $value): bool {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
        return false;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

    return $date !== false && $date->format('Y-m-d') === $value;
};

if ($from !== '') {
    if (!$isDate($from)) {
        json_response(['ok' => false, 'error' => 'Tanggal awal tidak valid.'], 400);
    }

    $where[]        = 'p.tanggal_pesanan >= CAST(:from AS date)';
    $params[':from'] = $from;
}

if ($to !== '') {
    if (!$isDate($to)) {
        json_response(['ok' => false, 'error' => 'Tanggal akhir tidak valid.'], 400);
    }

    $where[]      = "p.tanggal_pesanan < CAST(:to AS date) + INTERVAL '1 day'";
    $params[':to'] = $to;
}

if ($status !== '' && $status !== 'semua') {
    if (!in_array($status, NINA_HISTORY_STATUSES, true)) {
        json_response(['ok' => false, 'error' => 'Status tidak dikenal.'], 400);
    }

    $where[]          = 'p.status_pesanan = :status';
    $params[':status'] = $status;
}

if ($query !== '') {
    // A number is an order number; anything else is text. Searching both keeps
    // one box useful without a mode switch.
    $clauses = [
        'p.nama_pemesan ILIKE :like',
        'EXISTS (SELECT 1 FROM pembayaran b WHERE b.pesanan_id = p.pesanan_id AND b.order_id ILIKE :like)',
    ];

    $params[':like'] = nina_history_like($query);

    if (ctype_digit($query)) {
        array_unshift($clauses, 'p.pesanan_id = :id');
        $params[':id'] = (int) $query;
    }

    $where[] = '(' . implode(' OR ', $clauses) . ')';
}

$clause = $where === [] ? '' : ' WHERE ' . implode(' AND ', $where);

// --- Summary over the whole filtered set ------------------------------------

try {
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS total, '
        . "COUNT(*) FILTER (WHERE p.status_pesanan IN ('dibayar', 'selesai')) AS paid, "
        . "COALESCE(SUM(p.total_harga) FILTER (WHERE p.status_pesanan IN ('dibayar', 'selesai')), 0) AS received, "
        . "COUNT(*) FILTER (WHERE p.status_pesanan = 'gagal') AS failed "
        . 'FROM pesanan p' . $clause
    );
    $stmt->execute($params);
    $summary = $stmt->fetch();
} catch (PDOException $e) {
    error_log('admin/history.php: summary failed: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Riwayat pesanan tidak dapat dimuat.'], 500);
}

$total = (int) $summary['total'];
$pages = max(1, (int) ceil($total / NINA_HISTORY_PER_PAGE));

if ($page > $pages) {
    $page = $pages;
}

// --- One page of orders -----------------------------------------------------

try {
    $stmt = $pdo->prepare(
        'SELECT p.pesanan_id, p.tanggal_pesanan, p.total_harga, p.status_pesanan, '
        . 'p.jenis_pesanan, p.meja, p.catatan, p.nama_pemesan, p.pelanggan_id '
        . 'FROM pesanan p' . $clause
        . ' ORDER BY p.tanggal_pesanan DESC, p.pesanan_id DESC'
        . ' LIMIT :limit OFFSET :offset'
    );

    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }

    $stmt->bindValue(':limit', NINA_HISTORY_PER_PAGE, PDO::PARAM_INT);
    $stmt->bindValue(':offset', ($page - 1) * NINA_HISTORY_PER_PAGE, PDO::PARAM_INT);
    $stmt->execute();
    $rows = $stmt->fetchAll();
} catch (PDOException $e) {
    error_log('admin/history.php: page failed: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Riwayat pesanan tidak dapat dimuat.'], 500);
}

if ($rows === []) {
    json_response([
        'ok'       => true,
        'page'     => $page,
        'pages'    => $pages,
        'per_page' => NINA_HISTORY_PER_PAGE,
        'summary'  => [
            'total'    => $total,
            'paid'     => (int) $summary['paid'],
            'received' => (float) $summary['received'],
            'failed'   => (int) $summary['failed'],
        ],
        'items'    => [],
    ]);
}

$ids = array_map(static fn (array $row): int => (int) $row['pesanan_id'], $rows);
$in  = implode(',', array_fill(0, count($ids), '?'));

// --- Lines, payments and contact, in three queries for the whole page -------

$lines = [];
$stmt = $pdo->prepare(
    "SELECT d.pesanan_id, d.jumlah, d.subtotal, m.nama_menu "
    . "FROM detail_pesanan d LEFT JOIN menu m ON m.menu_id = d.menu_id "
    . "WHERE d.pesanan_id IN ($in) ORDER BY d.detail_id"
);
$stmt->execute($ids);

foreach ($stmt->fetchAll() as $line) {
    $lines[(int) $line['pesanan_id']][] = [
        'nama'     => (string) ($line['nama_menu'] ?? 'Menu dihapus'),
        'jumlah'   => (int) $line['jumlah'],
        'subtotal' => (float) $line['subtotal'],
    ];
}

$payments = [];
$stmt = $pdo->prepare(
    "SELECT pesanan_id, order_id, status, metode, jumlah, paid_at, created_at "
    . "FROM pembayaran WHERE pesanan_id IN ($in) ORDER BY created_at"
);
$stmt->execute($ids);

foreach ($stmt->fetchAll() as $payment) {
    $payments[(int) $payment['pesanan_id']][] = [
        'order_id'   => (string) $payment['order_id'],
        'status'     => (string) $payment['status'],
        'metode'     => $payment['metode'] !== null ? (string) $payment['metode'] : null,
        'jumlah'     => (float) $payment['jumlah'],
        'paid_at'    => $payment['paid_at'] !== null ? (string) $payment['paid_at'] : null,
        'created_at' => (string) $payment['created_at'],
    ];
}

$contact = [];
$stmt = $pdo->prepare(
    "SELECT pelanggan_id, no_hp, email FROM pelanggan WHERE pelanggan_id IN ("
    . "SELECT pelanggan_id FROM pesanan WHERE pesanan_id IN ($in) AND pelanggan_id IS NOT NULL)"
);
$stmt->execute($ids);

foreach ($stmt->fetchAll() as $row) {
    $contact[(int) $row['pelanggan_id']] = [
        'no_hp' => (string) ($row['no_hp'] ?? ''),
        'email' => (string) ($row['email'] ?? ''),
    ];
}

$items = array_map(static function (array $row) use ($lines, $payments, $contact): array {
    $pelangganId = $row['pelanggan_id'] !== null ? (int) $row['pelanggan_id'] : 0;

    return [
        'pesanan_id' => (int) $row['pesanan_id'],
        'tanggal'    => (string) $row['tanggal_pesanan'],
        'nama'       => (string) ($row['nama_pemesan'] ?? ''),
        'jenis'      => (string) ($row['jenis_pesanan'] ?? ''),
        'meja'       => (string) ($row['meja'] ?? ''),
        'catatan'    => (string) ($row['catatan'] ?? ''),
        'total'      => (float) $row['total_harga'],
        'status'     => (string) $row['status_pesanan'],
        'items'      => $lines[(int) $row['pesanan_id']] ?? [],
        'payments'   => $payments[(int) $row['pesanan_id']] ?? [],
        'contact'    => $contact[$pelangganId] ?? null,
    ];
}, $rows);

json_response([
    'ok'       => true,
    'page'     => $page,
    'pages'    => $pages,
    'per_page' => NINA_HISTORY_PER_PAGE,
    'summary'  => [
        'total'    => $total,
        'paid'     => (int) $summary['paid'],
        'received' => (float) $summary['received'],
        'failed'   => (int) $summary['failed'],
    ],
    'items'    => $items,
]);