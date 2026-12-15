-- =============================================================================
-- Nina Rasa — full production setup
--
-- One script to provision a fresh PostgreSQL database (Neon, Supabase,
-- Vercel Postgres, or any managed provider). Run it once, top to bottom.
--
-- Local development is unaffected: this is the same schema the migrations
-- already produced, just consolidated for a clean environment.
--
--   psql "$DATABASE_URL" -f sql/deploy.sql
-- =============================================================================

-- 1. Password hashing (used by crypt()/gen_salt() in api/register.php)
CREATE EXTENSION IF NOT EXISTS pgcrypto;

-- 2. Base tables -------------------------------------------------------------

CREATE TABLE IF NOT EXISTS pelanggan (
    pelanggan_id SERIAL PRIMARY KEY,
    nama VARCHAR(255) NOT NULL,
    no_hp VARCHAR(15) NOT NULL,
    alamat VARCHAR(255) NOT NULL
);

CREATE TABLE IF NOT EXISTS kategori_menu (
    kategori_id SERIAL PRIMARY KEY,
    nama_kategori VARCHAR(30) NOT NULL
);

-- `status` is added below as a GENERATED column, once `aktif` exists: it is
-- derived from stok/aktif and must never be written by hand (migration 012).
CREATE TABLE IF NOT EXISTS menu (
    menu_id SERIAL PRIMARY KEY,
    nama_menu VARCHAR(100) NOT NULL,
    harga NUMERIC(10,2) NOT NULL,
    stok INTEGER NOT NULL,
    kategori_id INTEGER REFERENCES kategori_menu(kategori_id)
);

CREATE TABLE IF NOT EXISTS pesanan (
    pesanan_id SERIAL PRIMARY KEY,
    tanggal_pesanan TIMESTAMPTZ NOT NULL,
    total_harga NUMERIC(10,2) NOT NULL,
    status_pesanan VARCHAR(30) NOT NULL,
    pelanggan_id INTEGER REFERENCES pelanggan(pelanggan_id),
    meja VARCHAR(10),
    jenis_pesanan VARCHAR(20),
    catatan VARCHAR(500),
    nama_pemesan VARCHAR(100)
);

CREATE TABLE IF NOT EXISTS detail_pesanan (
    detail_id SERIAL PRIMARY KEY,
    jumlah INTEGER NOT NULL,
    harga NUMERIC(10,2) NOT NULL,
    subtotal NUMERIC(10,2) NOT NULL,
    pesanan_id INTEGER REFERENCES pesanan(pesanan_id),
    menu_id INTEGER REFERENCES menu(menu_id)
);

-- Payment lives in `pembayaran`, created in section 7c below. Ingredient tables
-- remain out of scope for v1.0: raw-material inventory was modelled once and
-- dropped in migration 011 — an empty table is not a neutral placeholder, it is
-- a claim that the feature exists.

-- 3. Accounts ----------------------------------------------------------------
-- pelanggan_id is nullable and unconstrained here: the app links a profile row
-- at registration (api/register.php) and backfills one at login if missing.

CREATE TABLE IF NOT EXISTS akun (
    akun_id SERIAL PRIMARY KEY,
    username VARCHAR(50) UNIQUE NOT NULL,
    password_hash TEXT NOT NULL,
    role VARCHAR(20) NOT NULL,
    pelanggan_id INTEGER UNIQUE REFERENCES pelanggan(pelanggan_id),
    -- Bumped whenever the password changes; a session carrying an older value
    -- is signed out on its next request (migration 010).
    pw_version INTEGER NOT NULL DEFAULT 1,

    CONSTRAINT cek_role CHECK (role IN ('pengguna', 'admin', 'owner'))
);

-- 4. Profile columns (migration 001) -----------------------------------------

ALTER TABLE pelanggan ADD COLUMN IF NOT EXISTS email VARCHAR(255);
ALTER TABLE pelanggan ADD COLUMN IF NOT EXISTS jenis_kelamin VARCHAR(20);
ALTER TABLE pelanggan ADD COLUMN IF NOT EXISTS tanggal_lahir DATE;

-- One account per email address: the reset flow resolves an address to exactly
-- one account, so a shared one would be ambiguous and unusable for both
-- (migration 010). Blank addresses are excluded — unprofiled accounts share "".
CREATE UNIQUE INDEX IF NOT EXISTS akun_email_unique
    ON pelanggan (lower(email))
    WHERE email IS NOT NULL AND btrim(email) <> '';

-- 5. Product images + stock guard (migration 003) ----------------------------

ALTER TABLE menu ADD COLUMN IF NOT EXISTS gambar TEXT;
ALTER TABLE menu ADD COLUMN IF NOT EXISTS deskripsi VARCHAR(255);
ALTER TABLE menu ADD COLUMN IF NOT EXISTS aktif BOOLEAN NOT NULL DEFAULT TRUE;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'cek_menu_stok') THEN
        ALTER TABLE menu ADD CONSTRAINT cek_menu_stok CHECK (stok >= 0);
    END IF;
END $$;

-- `status` is derived from stok/aktif. Storing it by hand let it drift out of
-- agreement with the stock it describes, so the database computes it instead:
-- a direct write is an error (migration 012).
-- Guarded so a fresh database (where the column was never created) stays quiet
-- and an existing one is converted in place.
DO $$
BEGIN
    IF EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'menu' AND column_name = 'status'
    ) THEN
        ALTER TABLE menu DROP COLUMN status;
    END IF;

    ALTER TABLE menu
        ADD COLUMN status VARCHAR(30)
        GENERATED ALWAYS AS (
            CASE WHEN aktif AND stok > 0 THEN 'tersedia' ELSE 'habis' END
        ) STORED;
END $$;

-- 5b. Constraints that were previously only enforced in PHP (migration 012) ---

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'cek_detail_jumlah') THEN
        ALTER TABLE detail_pesanan
            ADD CONSTRAINT cek_detail_jumlah   CHECK (jumlah > 0),
            ADD CONSTRAINT cek_detail_harga    CHECK (harga >= 0),
            ADD CONSTRAINT cek_detail_subtotal CHECK (subtotal >= 0),
            ADD CONSTRAINT cek_detail_aritmatika CHECK (subtotal = harga * jumlah);
    END IF;

    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'cek_pesanan_total') THEN
        ALTER TABLE pesanan ADD CONSTRAINT cek_pesanan_total CHECK (total_harga >= 0);
    END IF;
END $$;

-- 6. Session storage (migration 005) -----------------------------------------
-- Required on serverless: file-based sessions do not survive between requests.

CREATE TABLE IF NOT EXISTS php_sessions (
    id            TEXT PRIMARY KEY,
    data          TEXT NOT NULL,
    last_activity INTEGER NOT NULL
);

CREATE INDEX IF NOT EXISTS php_sessions_last_activity_idx
    ON php_sessions (last_activity);

-- 6b. Password reset tokens (migration 009) -----------------------------------
-- Only the SHA-256 of a token is stored; the token itself lives in the email.

-- `token_hash` identifies the *challenge* handed to the browser in a response
-- body (never a URL); `code_hash` is bcrypt of the six-digit code that was
-- mailed. The code is the credential, which is why it is hashed and capped by
-- `attempts` (migration 014).
CREATE TABLE IF NOT EXISTS password_reset (
    reset_id     SERIAL PRIMARY KEY,
    akun_id      INTEGER NOT NULL REFERENCES akun(akun_id) ON DELETE CASCADE,
    token_hash   CHAR(64) NOT NULL,
    code_hash    TEXT NOT NULL,
    attempts     INTEGER NOT NULL DEFAULT 0,
    expires_at   TIMESTAMPTZ NOT NULL,
    used_at      TIMESTAMPTZ,
    requested_ip INET,
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now(),

    CONSTRAINT cek_reset_attempts CHECK (attempts >= 0)
);

CREATE UNIQUE INDEX IF NOT EXISTS password_reset_token_idx
    ON password_reset (token_hash);

CREATE INDEX IF NOT EXISTS password_reset_akun_idx
    ON password_reset (akun_id, created_at DESC);

-- Expired and spent rows are pruned on each request; this keeps the sweep cheap.
CREATE INDEX IF NOT EXISTS password_reset_created_idx
    ON password_reset (created_at);

-- 6c. Recovery throttling (migration 014) -------------------------------------
-- One row per request, keyed on a hash of what the visitor typed and on their
-- IP. Both are independent of whether the account exists, so a rate-limit
-- message can be reported honestly without becoming an enumeration oracle.

CREATE TABLE IF NOT EXISTS reset_attempt (
    id              SERIAL PRIMARY KEY,
    identifier_hash CHAR(64) NOT NULL,
    ip              INET,
    created_at      TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS reset_attempt_identifier_idx
    ON reset_attempt (identifier_hash, created_at DESC);

CREATE INDEX IF NOT EXISTS reset_attempt_ip_idx
    ON reset_attempt (ip, created_at DESC);

CREATE INDEX IF NOT EXISTS reset_attempt_created_idx
    ON reset_attempt (created_at);

-- 7. Catalog seed ------------------------------------------------------------

INSERT INTO kategori_menu (nama_kategori)
SELECT v.nama_kategori
FROM (VALUES ('Bakso'), ('Mie Ayam'), ('Minuman'), ('Tambahan')) AS v(nama_kategori)
WHERE NOT EXISTS (
    SELECT 1 FROM kategori_menu k WHERE k.nama_kategori = v.nama_kategori
);

INSERT INTO menu (menu_id, nama_menu, harga, stok, kategori_id, gambar)
SELECT v.menu_id, v.nama_menu, v.harga::numeric(10,2), 10,
       k.kategori_id, v.gambar
FROM (VALUES
    ( 1, 'Bakso Solo Campur',    20000, 'Bakso',    '/assets/documentasi/image3.png'),
    ( 2, 'Bakso Solo Tanpa Tahu',20000, 'Bakso',    '/assets/documentasi/image4.png'),
    ( 3, 'Cilok 1 Porsi',        15000, 'Tambahan', '/assets/documentasi/image5.png'),
    ( 4, 'Mie Ayam Mozarella',   15000, 'Mie Ayam', '/assets/documentasi/image1.png'),
    ( 5, 'Mie Ayam Ceker',       15000, 'Mie Ayam', '/assets/documentasi/image6.png'),
    ( 6, 'Mie Ayam Original',    10000, 'Mie Ayam', '/assets/documentasi/image7.png'),
    ( 7, 'Air Mineral',           4000, 'Minuman',  '/assets/documentasi/image8.png'),
    ( 8, 'Es Jeruk',              5000, 'Minuman',  '/assets/documentasi/image9.png'),
    ( 9, 'Es Teh',                4000, 'Minuman',  '/assets/documentasi/image10.png'),
    (10, 'Ceker Ayam',            5000, 'Tambahan', '/assets/documentasi/image11.png'),
    (11, 'Pangsit Goreng',        5000, 'Tambahan', '/assets/documentasi/image12.png')
) AS v(menu_id, nama_menu, harga, nama_kategori, gambar)
JOIN kategori_menu k ON k.nama_kategori = v.nama_kategori
WHERE NOT EXISTS (SELECT 1 FROM menu m WHERE m.nama_menu = v.nama_menu);

SELECT setval(
    pg_get_serial_sequence('menu', 'menu_id'),
    (SELECT COALESCE(MAX(menu_id), 1) FROM menu)
);

-- 7a. Reservations ----------------------------------------------------------

CREATE TABLE IF NOT EXISTS reservasi (
    reservasi_id   SERIAL PRIMARY KEY,
    meja           VARCHAR(10) NOT NULL,
    pelanggan_id   INTEGER REFERENCES pelanggan(pelanggan_id),
    nama_pemesan   VARCHAR(100) NOT NULL,
    jumlah_orang   INTEGER NOT NULL,
    tanggal        DATE NOT NULL,
    waktu          TIME NOT NULL,
    status         VARCHAR(20) NOT NULL DEFAULT 'menunggu_pembayaran',
    dibuat_pada    TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    dirilis_pada   TIMESTAMPTZ,
    kedaluwarsa_pada TIMESTAMPTZ,

    CONSTRAINT cek_reservasi_status CHECK (status IN ('menunggu_pembayaran', 'aktif', 'selesai')),
    CONSTRAINT cek_reservasi_orang  CHECK (jumlah_orang BETWEEN 1 AND 20)
);

-- Applied here as well so an older database gets the hold columns when this
-- script is re-run, not only a fresh one (migration 016).
ALTER TABLE reservasi ADD COLUMN IF NOT EXISTS kedaluwarsa_pada TIMESTAMPTZ;
ALTER TABLE reservasi ALTER COLUMN status SET DEFAULT 'menunggu_pembayaran';

DO $$
BEGIN
    ALTER TABLE reservasi DROP CONSTRAINT IF EXISTS cek_reservasi_status;
    ALTER TABLE reservasi
        ADD CONSTRAINT cek_reservasi_status
        CHECK (status IN ('menunggu_pembayaran', 'aktif', 'selesai'));
END $$;

DROP INDEX IF EXISTS reservasi_meja_aktif_idx;
DROP INDEX IF EXISTS reservasi_meja_tanggal_aktif_idx;

CREATE UNIQUE INDEX IF NOT EXISTS reservasi_meja_tanggal_aktif_idx
    ON reservasi (meja, tanggal)
    WHERE status IN ('menunggu_pembayaran', 'aktif');

CREATE INDEX IF NOT EXISTS reservasi_status_idx
    ON reservasi (status, tanggal);

CREATE INDEX IF NOT EXISTS reservasi_tanggal_status_idx
    ON reservasi (tanggal, status);

CREATE INDEX IF NOT EXISTS reservasi_hold_expiry_idx
    ON reservasi (kedaluwarsa_pada)
    WHERE status = 'menunggu_pembayaran';

CREATE INDEX IF NOT EXISTS reservasi_pelanggan_dibuat_idx
    ON reservasi (pelanggan_id, dibuat_pada DESC);

-- The order that will pay for the held table. Null for takeaway orders.
ALTER TABLE pesanan
    ADD COLUMN IF NOT EXISTS reservasi_id INTEGER REFERENCES reservasi(reservasi_id);

CREATE INDEX IF NOT EXISTS pesanan_reservasi_idx
    ON pesanan (reservasi_id)
    WHERE reservasi_id IS NOT NULL;

-- 7b. Sales indexes ---------------------------------------------------------

CREATE INDEX IF NOT EXISTS pesanan_tanggal_idx ON pesanan (tanggal_pesanan);
CREATE INDEX IF NOT EXISTS detail_pesanan_pesanan_idx ON detail_pesanan (pesanan_id);

-- 7c. Payments (Midtrans) ----------------------------------------------------
-- One row per payment attempt. A retry inserts another row, because Midtrans
-- refuses a reused order_id; `pembayaran_paid_idx` is what stops two attempts
-- from settling the same order.

CREATE TABLE IF NOT EXISTS pembayaran (
    pembayaran_id  SERIAL PRIMARY KEY,
    pesanan_id     INTEGER NOT NULL REFERENCES pesanan(pesanan_id) ON DELETE CASCADE,
    order_id       VARCHAR(64) NOT NULL UNIQUE,
    status         VARCHAR(30) NOT NULL DEFAULT 'pending',
    jumlah         NUMERIC(12,2) NOT NULL,
    metode         VARCHAR(40),
    snap_token     TEXT,
    redirect_url   TEXT,
    transaction_id VARCHAR(64),
    fraud_status   VARCHAR(20),
    raw            JSONB,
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

CREATE UNIQUE INDEX IF NOT EXISTS pembayaran_paid_idx
    ON pembayaran (pesanan_id)
    WHERE status IN ('capture', 'settlement');

CREATE INDEX IF NOT EXISTS pesanan_status_idx
    ON pesanan (status_pesanan, tanggal_pesanan DESC);

-- 8. Admin account -----------------------------------------------------------
-- CHANGE THE PASSWORD before running this in production.
-- pelanggan_id stays NULL; api/login.php creates and links a profile row on
-- first sign-in, and Admin.php's profile gate then requires it to be filled.

INSERT INTO akun (username, password_hash, role, pelanggan_id)
VALUES ('Lindwnrl', crypt('makantahu', gen_salt('bf')), 'admin', NULL),
       ('akungweh', crypt('akungweh', gen_salt('bf')), 'owner', NULL)
ON CONFLICT (username) DO update set role = excluded.role;
