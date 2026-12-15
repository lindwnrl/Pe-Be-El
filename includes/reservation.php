<?php
declare(strict_types=1);

/**
 * Table reservations, lifecycle helpers.
 *
 * `reservasi` is the only source of truth for "which table is mine". A new
 * booking is a short-lived hold (`menunggu_pembayaran`) that blocks the table
 * only for customers in the middle of paying; the Midtrans webhook promotes it
 * to `aktif` once the linked order is paid. An unpaid hold expires after
 * NINA_RESERVATION_HOLD_MINUTES and is released lazily by the next request that
 * touches reservations.
 *
 * States:
 *   menunggu_pembayaran  held for a customer who is paying; has kedaluwarsa_pada
 *   aktif                confirmed by a settled payment; no expiry
 *   selesai              released, expired, or replaced; kept for history
 */

require_once __DIR__ . '/tables.php';

/** How long a customer has to finish paying before the hold is released. */
const NINA_RESERVATION_HOLD_MINUTES = 15;

/** States that still occupy a table for everyone else. */
const NINA_RESERVATION_OPEN_STATUSES = ['menunggu_pembayaran', 'aktif'];

/** Limits new holds per account, so rotating tables cannot pin the floor plan. */
const NINA_RESERVATION_MAX_NEW_HOLDS = 5;
const NINA_RESERVATION_HOLD_WINDOW_MINUTES = 10;

/**
 * Release every hold whose payment window has passed.
 *
 * Called lazily from read/write paths instead of a cron job: an expired hold
 * stays out of the way the next time anyone looks at the floor plan or tries to
 * book. The row is kept with status `selesai` so history and the rate counter
 * still see it.
 */
function nina_release_expired_holds(PDO $pdo): int
{
    $stmt = $pdo->prepare(
        "UPDATE reservasi SET status = 'selesai', dirilis_pada = NOW() "
        . "WHERE status = 'menunggu_pembayaran' "
        . "AND kedaluwarsa_pada IS NOT NULL AND kedaluwarsa_pada <= NOW()"
    );
    $stmt->execute();

    return $stmt->rowCount();
}

/**
 * Release every open reservation held by one customer.
 *
 * Used when the customer moves to another table (exceptMeja keeps the row being
 * booked) and when a takeaway order gives the table up. Deliberately leaves
 * kedaluwarsa_pada untouched: a hold released before its deadline must not be
 * revived by a later settlement.
 */
function nina_release_open_reservations(
    PDO $pdo,
    int $pelangganId,
    ?string $exceptMeja = null,
    ?string $exceptTanggal = null
): void {
    $sql = "UPDATE reservasi SET status = 'selesai', dirilis_pada = NOW() "
        . "WHERE pelanggan_id = :pelanggan "
        . "AND status IN ('menunggu_pembayaran', 'aktif')";
    $params = [':pelanggan' => $pelangganId];

    if ($exceptMeja !== null && $exceptTanggal !== null) {
        // Keep the row for the table+date being re-confirmed; release every
        // other open reservation this account holds (including another date).
        $sql .= ' AND NOT (meja = :meja AND tanggal = CAST(:tanggal AS date))';
        $params[':meja']    = $exceptMeja;
        $params[':tanggal'] = $exceptTanggal;
    } elseif ($exceptMeja !== null) {
        $sql .= ' AND meja <> :meja';
        $params[':meja'] = $exceptMeja;
    }

    $pdo->prepare($sql)->execute($params);
}

/**
 * The seat an account currently holds, or null.
 *
 * Both a live hold and a confirmed reservation count as the customer's seat:
 * a hold is what allows them to get to the checkout and pay for it.
 *
 * @return array{reservasi_id:int,table_id:string,capacity:int,guests:int,date:string,time:string,status:string,expires_at:?string}|null
 */
function nina_active_reservation(PDO $pdo, ?int $pelangganId): ?array
{
    if ($pelangganId === null || $pelangganId <= 0) {
        return null;
    }

    nina_release_expired_holds($pdo);

    $stmt = $pdo->prepare(
        "SELECT reservasi_id, meja, jumlah_orang, status, "
        . "to_char(tanggal, 'YYYY-MM-DD') AS tanggal, "
        . "to_char(waktu, 'HH24:MI') AS waktu, "
        . "to_char(kedaluwarsa_pada, 'YYYY-MM-DD\"T\"HH24:MI:SS') AS expires_at "
        . 'FROM reservasi '
        . 'WHERE pelanggan_id = :id '
        . "AND (status = 'aktif' OR (status = 'menunggu_pembayaran' "
        . 'AND (kedaluwarsa_pada IS NULL OR kedaluwarsa_pada > NOW()))) '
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
        'status'       => (string) $row['status'],
        'expires_at'   => $row['expires_at'] !== null ? (string) $row['expires_at'] : null,
    ];
}

/**
 * Midtrans Snap `expiry` payload for the hold attached to a reservation.
 *
 * The Snap transaction uses the hold's own start time, so a payment opened at
 * minute 14 of the hold expires at minute 15 — not fifteen minutes after the
 * customer opened Snap. Returns null for a confirmed reservation: once the
 * table is paid for, a later order on it has no hold to race.
 *
 * @return array{start_time:string,unit:string,duration:int}|null
 */
function nina_reservation_snap_expiry(PDO $pdo, ?int $reservasiId): ?array
{
    if ($reservasiId === null || $reservasiId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        "SELECT status, dibuat_pada, "
        . "(kedaluwarsa_pada IS NOT NULL AND kedaluwarsa_pada <= NOW()) AS expired "
        . 'FROM reservasi WHERE reservasi_id = :id'
    );
    $stmt->execute([':id' => $reservasiId]);
    $row = $stmt->fetch();

    if ($row === false || $row['status'] !== 'menunggu_pembayaran' || $row['expired']) {
        return null;
    }

    $start = new DateTimeImmutable((string) $row['dibuat_pada']);

    return [
        'start_time' => $start->format('Y-m-d H:i:s O'),
        'unit'       => 'minute',
        'duration'   => NINA_RESERVATION_HOLD_MINUTES,
    ];
}

/**
 * A paid order confirms the reservation it was placed against.
 *
 * Normally the hold is still `menunggu_pembayaran` and becomes `aktif`. A hold
 * that expired by a few seconds while the settlement notification was in flight
 * is revived if — and only if — the table is still free and the customer holds
 * no other open reservation. A row an admin released before its deadline is
 * never revived automatically.
 *
 * Must be called inside the caller's transaction (the webhook already holds the
 * payment and order row locks).
 */
function nina_reservation_confirm_payment(PDO $pdo, int $reservasiId): bool
{
    $stmt = $pdo->prepare(
        "SELECT pelanggan_id, meja, to_char(tanggal, 'YYYY-MM-DD') AS tanggal, status, "
        . '(kedaluwarsa_pada IS NOT NULL AND kedaluwarsa_pada <= NOW()) AS expired '
        . 'FROM reservasi WHERE reservasi_id = :id FOR UPDATE'
    );
    $stmt->execute([':id' => $reservasiId]);
    $row = $stmt->fetch();

    if ($row === false) {
        return false;
    }

    $status = (string) $row['status'];

    if ($status === 'aktif') {
        return true;
    }

    if ($status === 'menunggu_pembayaran') {
        $pdo->prepare(
            "UPDATE reservasi SET status = 'aktif', kedaluwarsa_pada = NULL, dirilis_pada = NULL "
            . 'WHERE reservasi_id = :id'
        )->execute([':id' => $reservasiId]);

        return true;
    }

    // `selesai`: only an expired hold may be revived. A release that happened
    // while the hold was still inside its window (move to another table,
    // takeaway, admin action) is intentional and stays released.
    if ($status !== 'selesai' || !$row['expired']) {
        return false;
    }

    $pelangganId = $row['pelanggan_id'] !== null ? (int) $row['pelanggan_id'] : null;

    if ($pelangganId !== null) {
        $stmt = $pdo->prepare(
            "SELECT 1 FROM reservasi WHERE pelanggan_id = :pelanggan "
            . "AND reservasi_id <> :id AND status IN ('menunggu_pembayaran', 'aktif') LIMIT 1"
        );
        $stmt->execute([':pelanggan' => $pelangganId, ':id' => $reservasiId]);

        if ($stmt->fetchColumn() !== false) {
            return false;
        }
    }

    $stmt = $pdo->prepare(
        "SELECT 1 FROM reservasi WHERE meja = :meja AND tanggal = CAST(:tanggal AS date) "
        . "AND reservasi_id <> :id AND status IN ('menunggu_pembayaran', 'aktif') LIMIT 1"
    );
    $stmt->execute([
        ':meja'    => (string) $row['meja'],
        ':tanggal' => (string) $row['tanggal'],
        ':id'      => $reservasiId,
    ]);

    if ($stmt->fetchColumn() !== false) {
        return false;
    }

    try {
        $stmt = $pdo->prepare(
            "UPDATE reservasi SET status = 'aktif', kedaluwarsa_pada = NULL, dirilis_pada = NULL "
            . "WHERE reservasi_id = :id AND status = 'selesai'"
        );
        $stmt->execute([':id' => $reservasiId]);

        return $stmt->rowCount() === 1;
    } catch (PDOException $e) {
        // A concurrent booking grabbed the table between the check and update.
        if ($e->getCode() === '23505') {
            return false;
        }

        throw $e;
    }
}

/**
 * A failed or expired order releases the hold it was paying for.
 *
 * Only when the reservation is still a hold and no other order linked to it is
 * pending or paid: a customer with a second live attempt keeps the table.
 */
function nina_reservation_release_unused(PDO $pdo, int $reservasiId, int $excludePesananId): bool
{
    $stmt = $pdo->prepare('SELECT status FROM reservasi WHERE reservasi_id = :id FOR UPDATE');
    $stmt->execute([':id' => $reservasiId]);
    $status = $stmt->fetchColumn();

    if ($status === false || (string) $status !== 'menunggu_pembayaran') {
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT 1 FROM pesanan WHERE reservasi_id = :reservasi AND pesanan_id <> :pesanan '
        . "AND status_pesanan IN ('menunggu_pembayaran', 'dibayar', 'selesai') LIMIT 1"
    );
    $stmt->execute([':reservasi' => $reservasiId, ':pesanan' => $excludePesananId]);

    if ($stmt->fetchColumn() !== false) {
        return false;
    }

    $stmt = $pdo->prepare(
        "UPDATE reservasi SET status = 'selesai', dirilis_pada = NOW() "
        . "WHERE reservasi_id = :id AND status = 'menunggu_pembayaran'"
    );
    $stmt->execute([':id' => $reservasiId]);

    return $stmt->rowCount() === 1;
}
