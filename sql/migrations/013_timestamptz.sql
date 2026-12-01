-- Migration 013: timestamps become timezone-aware.
--
-- THE PROBLEM
--
-- `pesanan.tanggal_pesanan`, `reservasi.dibuat_pada` and `reservasi.dirilis_pada`
-- were `TIMESTAMP` (without time zone). Such a column stores a bare wall clock
-- with no indication of which zone it belongs to. `NOW()` fills it with the
-- *session* timezone's wall clock, so the meaning of every row depended on a
-- server setting nobody had pinned:
--
--   session TimeZone : Asia/Bangkok          (the machine default here)
--   NOW() -> timestamp  : 2026-11-30 09:40   <- +07 wall clock
--   NOW() -> UTC        : 2026-11-30 02:40
--
-- On this machine the stored value happens to be correct WIB (Bangkok and
-- Jakarta are both UTC+07), but on a host configured for UTC the same code
-- would store 02:40, and the receipt — which prints `format('H:i') . ' WIB'` —
-- would claim 02:40 WIB for an order placed at 09:40. The schema was not
-- self-describing; it inherited meaning from ambient configuration.
--
-- THE FIX
--
-- 1. Convert to TIMESTAMPTZ: an absolute instant, independent of any session
--    setting.
-- 2. Pin the session timezone to Asia/Jakarta on every connection
--    (api/db.php), so display and date bucketing are deterministic.
-- 3. Pin PHP's default timezone to the same zone (includes/bootstrap.php), so
--    `date()` in the mailer and DateTimeImmutable in the receipt agree.
--
-- THE CONVERSION
--
-- The existing values were written under UTC+07, so they are interpreted as
-- Jakarta local time. `AT TIME ZONE` is used explicitly rather than relying on
-- the ambient session zone, so the result does not depend on how this script is
-- invoked.
--
-- VERIFY BEFORE RUNNING on any other database:
--
--   SHOW TimeZone;
--   SELECT max(tanggal_pesanan) FROM pesanan;   -- should look like local time
--
-- If that database was written under UTC, replace 'Asia/Jakarta' below with
-- 'UTC' — otherwise every historical timestamp shifts by seven hours.
--
-- Safe to run twice: each ALTER is guarded on the current type.

DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'pesanan'
          AND column_name = 'tanggal_pesanan' AND data_type = 'timestamp without time zone'
    ) THEN
        ALTER TABLE pesanan
            ALTER COLUMN tanggal_pesanan TYPE TIMESTAMPTZ
            USING tanggal_pesanan AT TIME ZONE 'Asia/Jakarta';
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'reservasi'
          AND column_name = 'dibuat_pada' AND data_type = 'timestamp without time zone'
    ) THEN
        ALTER TABLE reservasi
            ALTER COLUMN dibuat_pada TYPE TIMESTAMPTZ
            USING dibuat_pada AT TIME ZONE 'Asia/Jakarta';
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'reservasi'
          AND column_name = 'dirilis_pada' AND data_type = 'timestamp without time zone'
    ) THEN
        ALTER TABLE reservasi
            ALTER COLUMN dirilis_pada TYPE TIMESTAMPTZ
            USING dirilis_pada AT TIME ZONE 'Asia/Jakarta';
    END IF;
END $$;

-- `dibuat_pada` keeps its default; NOW() is timestamptz already, so the default
-- now yields an instant rather than a floating wall clock.
ALTER TABLE reservasi ALTER COLUMN dibuat_pada SET DEFAULT NOW();
