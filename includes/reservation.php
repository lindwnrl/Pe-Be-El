<?php
declare(strict_types=1);

/**
 * Table reservations, read side.
 *
 * `reservasi` is the only source of truth for "which table is mine". The
 * browser does not keep its own copy any more, so a reload, a second tab, or a
 * different device all resolve to the same row.
 */

require_once __DIR__ . '/tables.php';

/**
 * The seat an account currently holds, or null.
 *
 * @return array{reservasi_id:int,table_id:string,capacity:int,guests:int,date:string,time:string}|null
 */
function nina_active_reservation(PDO $pdo, ?int $pelangganId): ?array
{
    if ($pelangganId === null || $pelangganId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT reservasi_id, meja, jumlah_orang, "
        . "to_char(tanggal, 'YYYY-MM-DD') AS tanggal, "
        . "to_char(waktu, 'HH24:MI') AS waktu "
        . 'FROM reservasi '
        . "WHERE pelanggan_id = :id AND status = 'aktif' "
        . 'ORDER BY dibuat_pada DESC LIMIT 1'
    );
    $stmt->execute([':id' => $pelangganId]);
    $row = $stmt->fetch();

    if ($row === false) {
        return null;
    }

    $tables = nina_tables();
    $meja   = (string) $row['meja'];

    return [
        'reservasi_id' => (int) $row['reservasi_id'],
        'table_id'     => $meja,
        'capacity'     => $tables[$meja] ?? 0,
        'guests'       => (int) $row['jumlah_orang'],
        'date'         => (string) $row['tanggal'],
        'time'         => (string) $row['waktu'],
    ];
}
