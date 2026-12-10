-- 015: Midtrans payments.
--
-- Until now nothing recorded payment: `pesanan.status_pesanan` was written as
-- 'selesai' at insert and settlement happened at the counter. Adding an online
-- gateway needs three things — a payment record, a pending order state, and a
-- guard that stops one order being settled twice (Midtrans retries its
-- notification until it receives a 2xx).
--
-- Order lifecycle after this migration:
--
--   menunggu_pembayaran → dibayar → (selesai)
--                        ↘ gagal / dibatalkan
--
-- 'selesai' is kept because the reporting queries and the receipt already know
-- it; a paid order counts as revenue in both states.

CREATE TABLE IF NOT EXISTS pembayaran (
    pembayaran_id  SERIAL PRIMARY KEY,
    pesanan_id     INTEGER NOT NULL REFERENCES pesanan(pesanan_id) ON DELETE CASCADE,

    -- The identifier sent to Midtrans. Unique per attempt, not per order:
    -- a retry issues a new one, because Midtrans refuses a reused order_id.
    order_id       VARCHAR(64) NOT NULL UNIQUE,

    status         VARCHAR(30) NOT NULL DEFAULT 'pending',
    jumlah         NUMERIC(12,2) NOT NULL,

    metode         VARCHAR(40),
    snap_token     TEXT,
    redirect_url   TEXT,
    transaction_id VARCHAR(64),
    fraud_status   VARCHAR(20),

    -- The notification body, kept so a disputed settlement can be replayed.
    raw            JSONB,

    -- Set once when a terminal failure has returned the reserved stock.
    stock_returned BOOLEAN NOT NULL DEFAULT false,

    created_at     TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at     TIMESTAMPTZ NOT NULL DEFAULT now(),
    paid_at        TIMESTAMPTZ,

    CONSTRAINT cek_pembayaran_status CHECK (status IN (
        'pending', 'capture', 'settlement',
        'deny', 'cancel', 'expire', 'failure', 'refund'
    )),
    CONSTRAINT cek_pembayaran_jumlah CHECK (jumlah >= 0)
);

CREATE INDEX IF NOT EXISTS pembayaran_pesanan_idx
    ON pembayaran (pesanan_id, created_at DESC);

-- One successful payment per order. A retry inserts another row, but only the
-- first one may reach a settled state — the second fails loudly instead of
-- silently charging the customer twice.
CREATE UNIQUE INDEX IF NOT EXISTS pembayaran_paid_idx
    ON pembayaran (pesanan_id)
    WHERE status IN ('capture', 'settlement');

-- Orders waiting for money are the ones every page filters for.
CREATE INDEX IF NOT EXISTS pesanan_status_idx
    ON pesanan (status_pesanan, tanggal_pesanan DESC);