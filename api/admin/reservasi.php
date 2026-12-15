<?php
declare(strict_types=1);

/**
 * Admin table management.
 *
 *   GET  → every held or confirmed table, with who holds it and since when
 *   POST → { reservasi_id, action: 'release' }
 *
 * Holds that outlived their payment window are released before the list is
 * read. Releasing closes the reservation row; the table becomes bookable again
 * and the history is kept.
 */

require __DIR__ . '/../db.php';
require __DIR__ . '/../../includes/auth.php';
require __DIR__ . '/../../includes/reservation.php';

require_admin();

$pdo    = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    nina_release_expired_holds($pdo);

    $rows = $pdo->query(
        "SELECT r.reservasi_id, r.meja, r.nama_pemesan, r.jumlah_orang, r.tanggal, r.waktu, "
        . "r.status, r.dibuat_pada, "
        . "to_char(r.kedaluwarsa_pada, 'YYYY-MM-DD\"T\"HH24:MI:SS') AS expires_at, "
        . "a.username, p.nama AS nama_pelanggan "
        . "FROM reservasi r "
        . "LEFT JOIN pelanggan p ON p.pelanggan_id = r.pelanggan_id "
        . "LEFT JOIN akun a ON a.pelanggan_id = r.pelanggan_id "
        . "WHERE r.status IN ('menunggu_pembayaran', 'aktif') ORDER BY r.meja"
    )->fetchAll();

    $items = array_map(static function (array $row): array {
        return [
            'reservasi_id' => (int) $row['reservasi_id'],
            'meja'         => (string) $row['meja'],
            'nama'         => (string) ($row['nama_pemesan'] !== '' ? $row['nama_pemesan'] : ($row['nama_pelanggan'] ?? '')),
            'username'     => $row['username'] !== null ? (string) $row['username'] : '',
            'jumlah_orang' => (int) $row['jumlah_orang'],
            'tanggal'      => (string) $row['tanggal'],
            'waktu'        => substr((string) $row['waktu'], 0, 5),
            'status'       => (string) $row['status'],
            'dibuat_pada'  => (string) $row['dibuat_pada'],
            'expires_at'   => $row['expires_at'] !== null ? (string) $row['expires_at'] : null,
        ];
    }, $rows);

    json_response(['ok' => true, 'items' => $items]);
}

if ($method !== 'POST') {
    json_response(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
}

require_json_request();

$input  = request_input();
$action = (string) ($input['action'] ?? '');

if ($action !== 'release') {
    json_response(['ok' => false, 'error' => 'Aksi tidak dikenal.'], 400);
}

$id = filter_var($input['reservasi_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if ($id === false) {
    json_response(['ok' => false, 'error' => 'Reservasi tidak valid.'], 400);
}

try {
    // A hold or a confirmed table can be released; a repeat call reports 404
    // rather than silently succeeding, so the console can tell the state changed.
    $stmt = $pdo->prepare(
        "UPDATE reservasi SET status = 'selesai', dirilis_pada = NOW() "
        . "WHERE reservasi_id = :id AND status IN ('menunggu_pembayaran', 'aktif') "
        . "RETURNING meja, to_char(tanggal, 'YYYY-MM-DD') AS tanggal"
    );
    $stmt->execute([':id' => $id]);
    $released = $stmt->fetch();

    if ($released === false) {
        json_response(['ok' => false, 'error' => 'Reservasi tidak ditemukan atau sudah dilepas.'], 404);
    }

    $meja    = (string) $released['meja'];
    $tanggal = (string) $released['tanggal'];
} catch (PDOException $e) {
    error_log('admin/reservasi.php: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Gagal mengaktifkan meja. Silakan coba lagi.'], 500);
}

json_response([
    'ok'      => true,
    'meja'    => $meja,
    'tanggal' => $tanggal,
    'note'    => 'Meja ' . $meja . ' pada ' . $tanggal . ' sudah bisa dipesan lagi.',
]);