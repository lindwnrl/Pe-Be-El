-- Migration 009: password reset tokens.
--
-- Passwords were unrecoverable: nothing in the app could issue a new one, so a
-- forgotten password meant a dead account.
--
-- Only the SHA-256 of a token is stored. The plaintext token exists in the
-- email and nowhere else, so a database leak cannot be replayed as a login.
-- `expires_at` is TIMESTAMPTZ because it is compared against a real instant.

CREATE TABLE IF NOT EXISTS password_reset (
    reset_id     SERIAL PRIMARY KEY,
    akun_id      INTEGER NOT NULL REFERENCES akun(akun_id) ON DELETE CASCADE,
    token_hash   CHAR(64) NOT NULL,
    expires_at   TIMESTAMPTZ NOT NULL,
    used_at      TIMESTAMPTZ,
    requested_ip INET,
    created_at   TIMESTAMPTZ NOT NULL DEFAULT now()
);

-- One row per token; lookups go straight to it.
CREATE UNIQUE INDEX IF NOT EXISTS password_reset_token_idx
    ON password_reset (token_hash);

-- Throttling and "retire older links" both scan by account, newest first.
CREATE INDEX IF NOT EXISTS password_reset_akun_idx
    ON password_reset (akun_id, created_at DESC);
