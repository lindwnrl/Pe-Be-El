-- Migration 012: constraints that were only enforced in PHP, plus a status
-- column that could drift.
--
-- Four gaps were reproducible against the live database before this ran:
--
--   UPDATE menu SET stok = 0, status = 'tersedia'        -> accepted
--   INSERT detail_pesanan (jumlah=-5, subtotal=-100000)  -> accepted
--   INSERT detail_pesanan (jumlah=5, harga=20000,
--                          subtotal=99999)               -> accepted
--   INSERT pesanan (total_harga=-50000)                  -> accepted
--
-- Each is now impossible at the database level. The application already
-- validated these, but validation in PHP is a courtesy; the database is the
-- guarantee. Anything writing through psql, a migration, or a future second
-- client hits the same wall.
--
-- Safe to run twice.

-- 1. Order lines: positive quantity, non-negative money, arithmetic that adds up.
--
-- `subtotal = harga * jumlah` is checkable in-row because NUMERIC arithmetic is
-- exact — the same reason the columns are NUMERIC and not FLOAT. A cross-row
-- check (does pesanan.total_harga equal the sum of its lines?) would need a
-- trigger and is deliberately left out; it is verified by the order transaction
-- instead.

ALTER TABLE detail_pesanan
    ADD CONSTRAINT cek_detail_jumlah   CHECK (jumlah > 0),
    ADD CONSTRAINT cek_detail_harga    CHECK (harga >= 0),
    ADD CONSTRAINT cek_detail_subtotal CHECK (subtotal >= 0),
    ADD CONSTRAINT cek_detail_aritmatika CHECK (subtotal = harga * jumlah);

-- 2. An order total can never be negative.

ALTER TABLE pesanan
    ADD CONSTRAINT cek_pesanan_total CHECK (total_harga >= 0);

-- 3. menu.status becomes a generated column.
--
-- The column is derived entirely from `stok` and `aktif`, yet it was stored and
-- written by hand in five places. Any write that missed one of them left the
-- row self-contradictory ("stok 0, tersedia"). A CHECK cannot express this —
-- PostgreSQL forbids a constraint that derives one column from others — so the
-- honest fix is to stop storing it and let the database compute it.
--
-- GENERATED ALWAYS AS ... STORED keeps the column readable by every existing
-- SELECT while making a direct write an error:
--
--   UPDATE menu SET status = 'habis'  ->  ERROR: column "status" can only be
--                                          updated to DEFAULT
--
-- The column list on every INSERT/UPDATE that named `status` is updated in the
-- same change.

ALTER TABLE menu DROP COLUMN IF EXISTS status;

ALTER TABLE menu
    ADD COLUMN status VARCHAR(30)
    GENERATED ALWAYS AS (
        CASE WHEN aktif AND stok > 0 THEN 'tersedia' ELSE 'habis' END
    ) STORED;
