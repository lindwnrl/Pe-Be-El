-- Migration 016: reservations become short-lived holds until payment settles.
--
-- A booking no longer occupies a table forever. It starts as
-- 'menunggu_pembayaran' with a 15-minute `kedaluwarsa_pada`; only a settled
-- payment (or the webhook confirming the linked order) turns it into the
-- confirmed 'aktif' state. Expired or failed holds are released and the table
-- becomes bookable again.
--
-- The partial unique index must cover both open states: a hold and a confirmed
-- booking both block the table for everyone else.

ALTER TABLE reservasi
    ADD COLUMN IF NOT EXISTS kedaluwarsa_pada TIMESTAMPTZ;

ALTER TABLE reservasi
    ALTER COLUMN status SET DEFAULT 'menunggu_pembayaran';

ALTER TABLE reservasi
    DROP CONSTRAINT IF EXISTS cek_reservasi_status;

ALTER TABLE reservasi
    ADD CONSTRAINT cek_reservasi_status
    CHECK (status IN ('menunggu_pembayaran', 'aktif', 'selesai'));

DROP INDEX IF EXISTS reservasi_meja_aktif_idx;

CREATE UNIQUE INDEX IF NOT EXISTS reservasi_meja_aktif_idx
    ON reservasi (meja)
    WHERE status IN ('menunggu_pembayaran', 'aktif');

CREATE INDEX IF NOT EXISTS reservasi_hold_expiry_idx
    ON reservasi (kedaluwarsa_pada)
    WHERE status = 'menunggu_pembayaran';

CREATE INDEX IF NOT EXISTS reservasi_pelanggan_dibuat_idx
    ON reservasi (pelanggan_id, dibuat_pada DESC);

-- The order that will pay for the table. Null for takeaway orders and for
-- orders created before this migration.
ALTER TABLE pesanan
    ADD COLUMN IF NOT EXISTS reservasi_id INTEGER REFERENCES reservasi(reservasi_id);

CREATE INDEX IF NOT EXISTS pesanan_reservasi_idx
    ON pesanan (reservasi_id)
    WHERE reservasi_id IS NOT NULL;
