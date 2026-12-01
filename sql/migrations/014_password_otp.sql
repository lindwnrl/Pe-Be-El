-- Migration 014: password recovery by one-time code instead of a link.
--
-- WHY
--
-- The link flow had three problems that could not be fixed within its shape:
--
--   1. The token travelled in the URL, so it reached server access logs and
--      browser history. Closing the Referer hole (a <meta> tag) did nothing
--      about the logs.
--   2. Mail security scanners fetch links found in incoming mail. A single-use
--      GET token can be spent before the human ever clicks it.
--   3. A failed send destroyed the link the user already had: new tokens were
--      issued and the old ones retired before delivery was attempted.
--
-- A six-digit code removes all three from the design rather than patching them:
-- nothing is in a URL, nothing can be fetched, and the code is only ever
-- submitted by the person reading their own inbox.
--
-- SCHEMA
--
--   password_reset.token_hash  now identifies the *challenge* — a random value
--                              handed to the browser in a JSON body, never in a
--                              URL. Still 64 hex characters.
--   password_reset.code_hash   bcrypt of the six-digit code. Bcrypt rather than
--                              SHA-256 because six digits is only 10^6
--                              possibilities; a plain hash would be reversible
--                              from a dump in seconds.
--   password_reset.attempts    wrong guesses so far. The cap is what makes a
--                              short code safe; it is enforced in application
--                              code and bounded here.

-- Old rows carry no code and can never be verified again. They are purged once,
-- guarded so re-running this migration cannot wipe live OTPs.
DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.columns
        WHERE table_schema = 'public' AND table_name = 'password_reset'
          AND column_name = 'code_hash'
    ) THEN
        DELETE FROM password_reset;

        ALTER TABLE password_reset ADD COLUMN code_hash TEXT NOT NULL;
        ALTER TABLE password_reset ADD COLUMN attempts  INTEGER NOT NULL DEFAULT 0;

        ALTER TABLE password_reset
            ADD CONSTRAINT cek_reset_attempts CHECK (attempts >= 0);
    END IF;
END $$;

-- `requested_ip` is superseded by reset_attempt.ip (see below), but it stays:
-- it records which address asked, which is useful when investigating abuse.

-- ---------------------------------------------------------------------------
-- Throttling that does not depend on whether the account exists.
--
-- The old per-account limiter answered "we sent it" for a throttled request,
-- which left the user clicking a button that did nothing. Reporting the wait
-- honestly would have leaked existence — unless the limit is keyed on what the
-- visitor typed rather than on the row it resolves to.
--
-- One row per attempt, keyed by a hash of the identifier and by IP. Both are
-- existence-independent, so "coba lagi dalam 43 detik" says nothing about
-- whether the address is registered.
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS reset_attempt (
    id                SERIAL PRIMARY KEY,
    identifier_hash   CHAR(64) NOT NULL,
    ip                INET,
    created_at        TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE INDEX IF NOT EXISTS reset_attempt_identifier_idx
    ON reset_attempt (identifier_hash, created_at DESC);

CREATE INDEX IF NOT EXISTS reset_attempt_ip_idx
    ON reset_attempt (ip, created_at DESC);

CREATE INDEX IF NOT EXISTS reset_attempt_created_idx
    ON reset_attempt (created_at);
