-- Migration 017: reservations are per table per day.
--
-- A booking for MO7 on 16 Dec must block MO7 only on 16 Dec; the same table
-- stays available on other dates. The open-row uniqueness moves from (meja)
-- to (meja, tanggal). The 15-minute hold lifecycle from migration 016 is
-- unchanged.

DROP INDEX IF EXISTS reservasi_meja_aktif_idx;
DROP INDEX IF EXISTS reservasi_meja_tanggal_aktif_idx;

CREATE UNIQUE INDEX IF NOT EXISTS reservasi_meja_tanggal_aktif_idx
    ON reservasi (meja, tanggal)
    WHERE status IN ('menunggu_pembayaran', 'aktif');

CREATE INDEX IF NOT EXISTS reservasi_tanggal_status_idx
    ON reservasi (tanggal, status);
