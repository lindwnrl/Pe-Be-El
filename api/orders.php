<?php
declare(strict_types=1);

/**
 * Place an order.
 *
 * Writes `pesanan` + `detail_pesanan` and decrements `menu.stok` inside one
 * transaction, so a partial failure can never leave stock and orders out of
 * step. Prices are read from the database, never from the request.
 *
 * The table is read from the caller's open `reservasi` row, not from the
 * request body, and the profile must be complete — the browser's own guards are
 * a convenience, not the rule.
 *
 * A dine-in order is linked to that reservation (`pesanan.reservasi_id`); the
 * Midtrans webhook confirms the hold to a paid table when this order settles.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/../includes/session-boot.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/midtrans.php';
require_once __DIR__ . '/../includes/reservation.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    json_response(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

require_json_request();

auth_start();

if (auth_user() === null) {
    json_response(['ok' => false, 'error' => 'Login diperlukan.'], 401);
}

if (!auth_profile_complete()) {
    json_response(
        ['ok' => false, 'error' => 'Lengkapi profil Anda terlebih dahulu.', 'code' => 'profile_incomplete'],
        403
    );
}

$input = request_input();

$nama      = trim((string) ($input['nama'] ?? ''));
$jenis     = trim((string) ($input['jenis'] ?? 'Dine-in'));
$catatan   = trim((string) ($input['catatan'] ?? ''));
$items     = $input['items'] ?? null;

if ($nama === '') {
    json_response(['ok' => false, 'error' => 'Nama pemesan wajib diisi.'], 400);
}

if (mb_strlen($nama) > 100) {
    json_response(['ok' => false, 'error' => 'Nama pemesan terlalu panjang.'], 400);
}

if (!in_array($jenis, ['Dine-in', 'Takeaway'], true)) {
    json_response(['ok' => false, 'error' => 'Jenis pesanan tidak dikenal.'], 400);
}

if (mb_strlen($catatan) > 500) {
    json_response(['ok' => false, 'error' => 'Catatan terlalu panjang.'], 400);
}

if (!is_array($items) || $items === []) {
    json_response(['ok' => false, 'error' => 'Pesanan harus memiliki minimal satu item.'], 400);
}

// Every order is settled online, so a host without Midtrans must refuse the
// order rather than create one nobody can pay for.
if (!nina_midtrans_enabled()) {
    json_response([
        'ok'    => false,
        'error' => 'Pembayaran daring belum tersedia. Silakan hubungi admin kedai.',
    ], 503);
}

// Normalise the basket into menu_id => jumlah.
$wanted = [];

foreach ($items as $row) {
    $menuId = filter_var($row['menu_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $jumlah = filter_var($row['jumlah'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($menuId === false || $jumlah === false) {
        json_response(['ok' => false, 'error' => 'Item pesanan tidak valid.'], 400);
    }

    $wanted[$menuId] = ($wanted[$menuId] ?? 0) + $jumlah;
}

$pdo  = db();
$seat = nina_active_reservation($pdo, (int) ($_SESSION['pelanggan_id'] ?? 0));

// A table is only needed when eating in. Takeaway carries no table, and a
// takeaway order must never be attached to one even if the customer happens to
// hold a reservation — the two describe different things.
if ($jenis === 'Dine-in' && $seat === null) {
    json_response(
        ['ok' => false, 'error' => 'Pilih meja terlebih dahulu sebelum memesan.', 'code' => 'seat_required'],
        409
    );
}

// Server-owned table: a request body can no longer claim an occupied one.
$meja        = $jenis === 'Dine-in' ? $seat['table_id'] : null;
$reservasiId = $jenis === 'Dine-in' ? (int) $seat['reservasi_id'] : null;

try {
    $pdo->beginTransaction();

    // Lock the rows we are about to decrement.
    $ids = array_keys($wanted);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));

    $stmt = $pdo->prepare(
        'SELECT menu_id, nama_menu, harga, stok, aktif FROM menu '
        . 'WHERE menu_id IN (' . $placeholders . ') FOR UPDATE'
    );
    $stmt->execute($ids);
    $menu = [];

    foreach ($stmt->fetchAll() as $row) {
        $menu[(int) $row['menu_id']] = $row;
    }

    $lines = [];
    $total = 0.0;

    foreach ($wanted as $menuId => $jumlah) {
        if (!isset($menu[$menuId])) {
            throw new RuntimeException('Menu tidak ditemukan.');
        }

        $row = $menu[$menuId];

        if (!$row['aktif']) {
            throw new RuntimeException($row['nama_menu'] . ' sedang tidak tersedia.');
        }

        if ((int) $row['stok'] < $jumlah) {
            throw new RuntimeException('Stok ' . $row['nama_menu'] . ' tidak mencukupi.');
        }

        $harga    = (float) $row['harga'];
        $subtotal = $harga * $jumlah;

        $lines[] = [
            'menu_id'  => (int) $menuId,
            'nama'     => (string) $row['nama_menu'],
            'harga'    => $harga,
            'jumlah'   => $jumlah,
            'subtotal' => $subtotal,
        ];

        $total += $subtotal;
    }

    $pelangganId = (int) ($_SESSION['pelanggan_id'] ?? 0);

    $stmt = $pdo->prepare(
        'INSERT INTO pesanan '
        . '(tanggal_pesanan, total_harga, status_pesanan, pelanggan_id, meja, jenis_pesanan, catatan, nama_pemesan, reservasi_id) '
        . 'VALUES (NOW(), :total, :status, :pelanggan, :meja, :jenis, :catatan, :nama, :reservasi) '
        . 'RETURNING pesanan_id'
    );
    $stmt->execute([
        ':total'     => $total,
        ':status'    => 'menunggu_pembayaran',
        ':pelanggan' => $pelangganId > 0 ? $pelangganId : null,
        ':meja'      => $meja,
        ':jenis'     => $jenis === '' ? null : $jenis,
        ':catatan'   => $catatan === '' ? null : $catatan,
        ':nama'      => $nama,
        ':reservasi' => $reservasiId,
    ]);

    $pesananId = (int) $stmt->fetchColumn();

    $insertLine = $pdo->prepare(
        'INSERT INTO detail_pesanan (jumlah, harga, subtotal, pesanan_id, menu_id) '
        . 'VALUES (:jumlah, :harga, :subtotal, :pesanan, :menu)'
    );
    // `status` is a generated column (migration 012) — it follows stok on its
    // own. The `stok >= :jumlah` guard is what makes rowCount() a reliable
    // "did the stock actually move" signal under concurrency.
    $decrement = $pdo->prepare(
        'UPDATE menu SET stok = stok - :jumlah '
        . 'WHERE menu_id = :menu AND stok >= :jumlah'
    );

    foreach ($lines as $line) {
        $insertLine->execute([
            ':jumlah'   => $line['jumlah'],
            ':harga'    => $line['harga'],
            ':subtotal' => $line['subtotal'],
            ':pesanan'  => $pesananId,
            ':menu'     => $line['menu_id'],
        ]);

        $decrement->execute([
            ':jumlah' => $line['jumlah'],
            ':menu'   => $line['menu_id'],
        ]);

        if ($decrement->rowCount() === 0) {
            throw new RuntimeException('Stok ' . $line['nama'] . ' berubah saat memproses. Coba lagi.');
        }
    }

    // A takeaway order gives the table back. Done here, inside the same
    // transaction as the order itself, for two reasons: it is atomic with the
    // order (a failure releases nothing), and a customer who merely *clicked*
    // takeaway but never submitted keeps their table.
    if ($jenis !== 'Dine-in' && $seat !== null && $pelangganId > 0) {
        nina_release_open_reservations($pdo, $pelangganId);
    }

    $pdo->commit();
} catch (RuntimeException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    json_response(['ok' => false, 'error' => $e->getMessage()], 409);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('orders.php: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Pesanan gagal disimpan. Silakan coba lagi.'], 500);
}

// The order exists and its stock is reserved. The Snap call happens outside
// that transaction on purpose: a slow gateway must never hold menu rows locked.
// If it fails, the order stays pending and can be paid from "Pesanan Saya".
$payment = nina_midtrans_start_payment(
    $pdo,
    $pesananId,
    $total,
    isset($_SESSION['email']) ? (string) $_SESSION['email'] : null,
    isset($_SESSION['nama']) ? (string) $_SESSION['nama'] : null,
    nina_reservation_snap_expiry($pdo, $reservasiId)
);

json_response([
    'ok'    => true,
    'order' => [
        'pesanan_id' => $pesananId,
        'total'      => $total,
        'items'      => $lines,
        'status'     => 'menunggu_pembayaran',
    ],
    'payment' => $payment['ok']
        ? ['token' => $payment['token'], 'redirect_url' => $payment['redirect_url'] ?? '']
        : ['error' => $payment['error'] ?? 'Pembayaran gagal disiapkan.'],
]);