-- Migration 010: session invalidation on password change, and one email per account.
--
-- 1. `pw_version` — a password reset (or any future credential change) bumps it,
--    and every request compares the session's copy against the row. A session
--    opened with the old password stops working immediately instead of surviving
--    until it expires, which is the whole point of "reset your password".
--
-- 2. `akun_email_unique` — reset by email is only meaningful when one address
--    maps to one account. Two accounts sharing an address made the reset
--    ambiguous, and the resolver answered "no match", silently locking both out.
--
-- Safe to run twice.

-- 1. Session generation counter ------------------------------------------------

ALTER TABLE akun ADD COLUMN IF NOT EXISTS pw_version INTEGER NOT NULL DEFAULT 1;

-- 2. One account per email address ---------------------------------------------
--
-- Blank and NULL addresses are excluded: accounts that have not filled a profile
-- yet legitimately share "no email". The index is on lower(email) so case
-- differences cannot slip a second account past it.

DO $$
DECLARE
    dupes TEXT;
BEGIN
    SELECT string_agg(format('%s x%s (%s)', email, n, users), E'\n  ')
    INTO dupes
    FROM (
        SELECT lower(p.email) AS email, count(*) AS n, string_agg(a.username, ', ') AS users
        FROM akun a
        JOIN pelanggan p ON p.pelanggan_id = a.pelanggan_id
        WHERE p.email IS NOT NULL AND btrim(p.email) <> ''
        GROUP BY 1
        HAVING count(*) > 1
    ) d;

    IF dupes IS NOT NULL THEN
        RAISE EXCEPTION
            'Cannot add a unique email index: these addresses are shared by more than one account.%'
            ' Clear the duplicate address on one of the accounts, then re-run this migration:%',
            E'\n', dupes;
    END IF;
END $$;

CREATE UNIQUE INDEX IF NOT EXISTS akun_email_unique
    ON pelanggan (lower(email))
    WHERE email IS NOT NULL AND btrim(email) <> '';

-- 3. Token housekeeping --------------------------------------------------------
-- Expired and spent reset rows are pruned on each request; this keeps that
-- sweep from scanning the whole table.

CREATE INDEX IF NOT EXISTS password_reset_created_idx
    ON password_reset (created_at);
