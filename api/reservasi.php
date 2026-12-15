<?php
declare(strict_types=1);

/**
 * Table reservations.
 *
 *   GET  → every currently occupied table, plus the caller's own booking
 *   POST → book a table
 *
 * A booking stays `aktif` until an admin releases it; nothing expires on its
 * own, which is what keeps a table unavailable for everyone else.
 *
 * GET reports `seat` — the reservation belonging to the current account — so
 * the browser never has to remember which table is its own. Booking a second
 * table releases the first one in the same transaction.
 */

require __DIR__ . '/db.php';
require __DIR__ . '/../includes/session-boot.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/tables.php';
require __DIR__ . '/../includes/reservation.php';

auth_start();

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $rows = $pdo->query(
        "SELECT r.reservasi_id, r.meja, r.nama_pemesan, r.jumlah_orang, r.tanggal, r.waktu, "
        . "to_char(r.dibuat_pada, 'YYYY-MM-DD\"T\"HH24:MI:SS') AS dibuat_pada, "
        . "p.nama AS nama_pelanggan "
        . "FROM reservasi r LEFT JOIN pelanggan p ON p.pelanggan_id = r.pelanggan_id "
        . "WHERE r.status = 'aktif' ORDER BY r.meja"
    )->fetchAll();

    $tables = [];

    foreach ($rows as $row) {
        $tables[(string) $row['meja']] = [
            'reservasi_id' => (int) $row['reservasi_id'],
            'meja'         => (string) $row['meja'],
            'nama'         => (string) ($row['nama_pemesan'] !== '' ? $row['nama_pemesan'] : ($row['nama_pelanggan'] ?? '')),
            'jumlah_orang' => (int) $row['jumlah_orang'],
            'tanggal'      => (string) $row['tanggal'],
            'waktu'        => substr((string) $row['waktu'], 0, 5),
            'dibuat_pada'  => (string) $row['dibuat_pada'],
        ];
    }

    $seat = auth_user() === null
        ? null
        : nina_active_reservation($pdo, (int) ($_SESSION['pelanggan_id'] ?? 0));

    json_response(['ok' => true, 'tables' => $tables, 'seat' => $seat]);
}

if ($method !== 'POST') {
    json_response(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

require_json_request();

if (auth_user() === null) {
    json_response(['ok' => false, 'error' => 'Login diperlukan.'], 401);
}

$input = request_input();

$meja   = trim((string) ($input['meja'] ?? ''));
$nama   = trim((string) ($input['nama'] ?? ''));
$orang  = filter_var($input['jumlah_orang'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$tanggal = trim((string) ($input['tanggal'] ?? ''));
$waktu  = trim((string) ($input['waktu'] ?? ''));

$kapasitas = nina_tables();

if (!isset($kapasitas[$meja])) {
    json_response(['ok' => false, 'error' => 'Meja tidak dikenal.'], 400);
}

if ($nama === '') {
    $nama = (string) ($_SESSION['nama'] ?? '');
}

if ($nama === '') {
    json_response(['ok' => false, 'error' => 'Nama pemesan wajib diisi.'], 400);
}

if ($orang === false || $orang > $kapasitas[$meja]) {
    json_response(
        ['ok' => false, 'error' => 'Jumlah orang melebihi kapasitas meja ' . $meja . ' (' . $kapasitas[$meja] . ' kursi).'],
        400
    );
}

// Validate the shape AND the calendar: a bare regex accepts 2026-02-31, which
// the DATE column then rejects with SQLSTATE 22008 — a 500 instead of a 400.
$tanggalObj = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal);
if ($tanggalObj === false || $tanggalObj->format('Y-m-d') !== $tanggal) {
    json_response(['ok' => false, 'error' => 'Tanggal reservasi tidak valid.'], 400);
}

if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $waktu)) {
    json_response(['ok' => false, 'error' => 'Waktu reservasi tidak valid.'], 400);
}

// The slot must still be in the future. "now" is Asia/Jakarta because
// includes/bootstrap.php pins the clock; the browser is never trusted for this.
$slot = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $tanggal . ' ' . $waktu);
$now  = new DateTimeImmutable('now');

if ($slot === false || $slot <= $now) {
    json_response([
        'ok'    => false,
        'error' => 'Waktu reservasi sudah lewat. Pilih waktu setelah sekarang.',
        'code'  => 'slot_past',
    ], 400);
}

$pelangganId = (int) ($_SESSION['pelanggan_id'] ?? 0);
$pelanggan   = $pelangganId > 0 ? $pelangganId : null;

try {
    $pdo->beginTransaction();

    // Moving to another table: release what this account held before, so one
    // customer can never occupy two tables at once.
    if ($pelanggan !== null) {
        $pdo->prepare(
            "UPDATE reservasi SET status = 'selesai', dirilis_pada = NOW() "
            . "WHERE pelanggan_id = :pelanggan AND status = 'aktif' AND meja <> :meja"
        )->execute([':pelanggan' => $pelanggan, ':meja' => $meja]);
    }

    // Re-booking the table you already hold updates the details instead of
    // failing on the unique index.
    $stmt = $pdo->prepare(
        "SELECT reservasi_id FROM reservasi "
        . "WHERE meja = :meja AND status = 'aktif' AND pelanggan_id IS NOT DISTINCT FROM :pelanggan"
    );
    $stmt->execute([':meja' => $meja, ':pelanggan' => $pelanggan]);
    $existingId = $stmt->fetchColumn();

    if ($existingId !== false) {
        $id = (int) $existingId;

        $pdo->prepare(
            'UPDATE reservasi SET nama_pemesan = :nama, jumlah_orang = :orang, '
            . 'tanggal = :tanggal, waktu = :waktu WHERE reservasi_id = :id'
        )->execute([
            ':nama'    => $nama,
            ':orang'   => $orang,
            ':tanggal' => $tanggal,
            ':waktu'   => $waktu,
            ':id'      => $id,
        ]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO reservasi (meja, pelanggan_id, nama_pemesan, jumlah_orang, tanggal, waktu) '
            . 'VALUES (:meja, :pelanggan, :nama, :orang, :tanggal, :waktu) '
            . 'RETURNING reservasi_id'
        );
        $stmt->execute([
            ':meja'      => $meja,
            ':pelanggan' => $pelanggan,
            ':nama'      => $nama,
            ':orang'     => $orang,
            ':tanggal'   => $tanggal,
            ':waktu'     => $waktu,
        ]);

        $id = (int) $stmt->fetchColumn();
    }

    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // 23505 = unique violation on the partial index: the table is already held.
    if ($e->getCode() === '23505') {
        json_response(
            ['ok' => false, 'error' => 'Meja ' . $meja . ' sedang dipakai. Silakan pilih meja lain.'],
            409
        );
    }

    error_log('reservasi.php: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Reservasi gagal disimpan. Silakan coba lagi.'], 500);
}

json_response([
    'ok'          => true,
    'reservation' => [
        'reservasi_id' => $id,
        'meja'         => $meja,
        'nama'         => $nama,
        'jumlah_orang' => (int) $orang,
        'tanggal'      => $tanggal,
        'waktu'        => $waktu,
    ],
    // The row as the rest of the app reads it.
    'seat'        => nina_active_reservation($pdo, $pelanggan),
]);