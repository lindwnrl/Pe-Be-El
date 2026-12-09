# Deploying Nina Rasa to Vercel

PHP on Vercel runs as a single serverless function. That changes two things, and
both are already handled in this repo:

- **Routing.** `vercel.json` rewrites every `*.php` request and `/` to
  `api/index.php`, which dispatches to a whitelist of pages. Static files under
  `assets/` pass through untouched.
- **Sessions.** Lambda instances share no filesystem, so PHP's default file
  sessions lose the login between requests. Sessions are stored in the
  `php_sessions` table instead (`includes/session-boot.php`).

---

## 1. Check the PHP runtime first

The application needs three extensions beyond a bare PHP build. Two are
required; without them a request dies as a fatal error and the browser sees a
blank 500:

| Extension | Needed for | Missing means |
|---|---|---|
| `pdo_pgsql` | every database call | `could not find driver` |
| `mbstring` | `mb_strlen()` in registration, checkout, owner console, password reset | **empty 500** on every write |
| `curl` | the HTTPS mail transport only | mail falls back; nothing else breaks |

`openssl` is needed for SMTP over TLS, which the mailer uses directly.

Check the binary that actually serves the site — the CLI and the FPM pool are
configured separately, and having it in one does not imply the other:

```bash
php -m | grep -iE 'pdo_pgsql|mbstring|curl|openssl'
php-fpm8.x -m 2>/dev/null | grep -i mbstring    # when PHP-FPM serves requests
```

Or ask the application itself:

```bash
php Preflight.php
```

which prints every check as `OK`, `WARN` or `FAIL` and exits non-zero when a
required one fails.

Install what is missing:

```bash
sudo apt install php8.3-mbstring          # Debian / Ubuntu
sudo systemctl restart php8.3-fpm
docker-php-ext-install mbstring           # Alpine / official Docker images
```

On cPanel or Plesk, enable it under the PHP version's extensions.

A host may also leave the extension installed but strip its functions with
`disable_functions`. That fails identically, and `extension_loaded()` alone will
not reveal it — `Preflight.php` checks `function_exists()` as well.

---

## 2. Create the database

Vercel's function filesystem is ephemeral — a local PostgreSQL will not work.
Use a managed provider: **Neon**, **Supabase**, or **Vercel Postgres**.

Copy the connection string (it looks like
`postgresql://user:pass@host/db?sslmode=require`).

Then provision the schema:

```bash
psql "$DATABASE_URL" -f sql/deploy.sql
```

`sql/deploy.sql` creates every table, the `pgcrypto` extension, the session
table, and seeds all 11 products.

**Change the admin password** before running it — edit the
`crypt('CHANGE_ME_BEFORE_DEPLOY', ...)` line near the bottom, or set it after:

```sql
UPDATE akun SET password_hash = crypt('your-real-password', gen_salt('bf'))
WHERE username = 'admin';
```

---

## 3. Set the environment variable

Copy `.env.example` to `.env` and fill it in. `includes/env.php` reads that file;
a real environment variable always wins, so the same code works on a host that
sets variables itself.

```bash
cp .env.example .env
```

| Name | Value |
|---|---|
| `DATABASE_URL` | `postgresql://user:pass@host:5432/ninarasa` |
| `APP_URL` | `http://localhost:8000` locally, `https://your-domain` in production |
| `APP_ENV` | `production` on a real host, unset locally |
| `SMTP_HOST` | `smtp.gmail.com` — see **Email** below |
| `SMTP_PORT` | `587` (STARTTLS) or `465` (implicit TLS) |
| `SMTP_USER` | the mailbox you send from |
| `SMTP_PASS` | an app password, **not** the account password |
| `SMTP_FROM` | optional; defaults to `SMTP_USER` |

`APP_URL` is what password-reset links are built from. It is deliberately not
derived from the request's `Host` header: that header is attacker-controlled, and
building a reset link from it hands the token to whoever asked.

`api/db.php` reads `DATABASE_URL` (or `POSTGRES_URL`) first, then falls back to
`DB_HOST`/`DB_NAME`/`DB_USER`/`DB_PASS`, then to localhost. No credentials are
stored in the repository.

Managed providers require TLS; the DSN adds `sslmode=require` automatically
when the host is not localhost.

---

## 3b. Email — making reset links actually arrive

Three transports, picked by whichever variables are set:

| Configured | Transport | Use it when |
|---|---|---|
| `SMTP_HOST` | SMTP | **Default choice.** A real mailbox: Gmail, Outlook, your host's mail server. No domain needed. |
| `MAIL_API_KEY` | HTTPS API | You have a domain and a provider account (Resend and similar). |
| neither | log file | Local development only. Refuses to send when `APP_ENV=production`. |

### Gmail (no domain required)

1. Turn on **2-Step Verification** for the account.
   <https://myaccount.google.com/security>
2. Create an **app password**: <https://myaccount.google.com/apppasswords>
   Choose "Mail" → "Other", name it `Nina Rasa`. Google shows 16 characters.
3. Put it in `.env`:

```ini
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_SECURE=tls
SMTP_USER=you@gmail.com
SMTP_PASS=abcdefghijklmnop
```

4. Prove it before trusting it:

```bash
php tools/mail-test.php you@gmail.com
```

The tool prints the SMTP conversation. `OK — the transport accepted the message`
means reset links will arrive. A `535` means the app password is wrong (or 2-Step
Verification is off). Gmail allows roughly 500 recipients a day on a free account,
which is far more than a single shop needs.

`SMTP_FROM` defaults to `SMTP_USER` because Gmail refuses to send as any address
that is not the authenticated mailbox. Set it only for a verified alias.

### Another provider

Anything that speaks SMTP works — your hosting provider's `mail.yourdomain`
usually does:

```ini
SMTP_HOST=mail.yourdomain.com
SMTP_PORT=465
SMTP_SECURE=ssl
SMTP_USER=no-reply@yourdomain.com
SMTP_PASS=...
```

Port 465 wraps the socket in TLS from the start (`ssl`); port 587 upgrades with
STARTTLS (`tls`). Both are supported; `none` exists for a local relay and is
never the default.

### If sending fails

`/api/password-reset.php` answers **503** and withdraws the token, so the visitor
can retry immediately and you see the failure instead of a fake success. The
server's own reply is in the PHP error log, and `tools/mail-test.php` prints it
directly.

---

## 4. Deploy

```bash
npm i -g vercel
vercel login
vercel --prod
```

Or connect the Git repository in the Vercel dashboard — every push to the
default branch deploys.

No build step, no `composer.json`, no Node dependencies. The runtime is
`vercel-php@0.9.0` (PHP 8.5), declared in `vercel.json`.

---

## 5. Verify the deployment

Start with the self-check. It exercises the runtime, the schema, a real
`INSERT`, the session table and the mail transport in one pass:

```bash
php Preflight.php                        # on the server
curl -s -o /dev/null -w "%{http_code}\n" $BASE/Preflight.php   # 302 without an admin session
```

Every line must read `OK`; `FAIL` names the missing piece and how to install it.

Then the pages, and — the part that is easy to skip — one write:

```bash
BASE=https://your-project.vercel.app

curl -s -o /dev/null -w "%{http_code}\n" $BASE/                 # 302 -> Dashboard.php
curl -s -o /dev/null -w "%{http_code}\n" $BASE/Dashboard.php    # 200 (landing)
curl -s $BASE/api/menu-public.php | head -c 200                 # {"ok":true,"items":[...]
curl -s -o /dev/null -w "%{http_code}\n" $BASE/Admin.php        # 302 -> Login.php

# a read-only deployment passes every check above and fails here
curl -s -X POST $BASE/api/register.php \
     -H 'Content-Type: application/json' \
     -d '{"username":"probe_001","password":"rahasia123","confirm_password":"rahasia123"}'
# {"ok":true}
```

An empty body with `Content-Type: text/html` and status 500 is a PHP fatal, not
an application error — see **Troubleshooting**.

Then in a browser: register, log in, save a profile, reload — the profile must
still be there. That round trip is what proves the session table is working.

Finally, prove mail delivery: request a reset from `/ForgotPassword.php` and
confirm the message arrives. If it does not, check the function logs for
`mailer: provider rejected the message` (bad key or unverified sender) or
`password-reset: link issued ... but could not be delivered`.

---

## What `vercel.json` does

```json
{
  "functions": {
    "api/index.php": {
      "runtime": "vercel-php@0.9.0",
      "memory": 1024,
      "maxDuration": 30,
      "includeFiles": "**/*.php"
    }
  },
  "routes": [
    { "src": "/(.*\\.php)", "dest": "/api/index.php" },
    { "src": "/", "dest": "/api/index.php" },
    { "handle": "filesystem" }
  ]
}
```

The order matters. PHP rewrites come **before** `handle: filesystem` so that
`/Login.php` is executed, never served as a static file — otherwise the source
code would be downloadable.

`api/index.php` maps only known paths:

```
/                     -> /index.php
/Dashboard.php        -> /Dashboard.php
/Login.php            -> /Login.php
/api/menu-public.php  -> /api/menu-public.php
...
```

Anything else returns a 404 page. The whitelist is the reason the front
controller cannot be used to include arbitrary files.

---

## Excluded from the deployment

`.vercelignore` drops what the app never serves:

| Path | Why |
|---|---|
| `pbl/` | duplicate copy of the project |
| `tai.java` | unrelated |
| `sql/` | migrations are run against the database, not served |
| `*.md` | docs |
| `.git/`, `.vscode/` | tooling |
| `assets/documentasi/*.mp4` | 25 MB, unreferenced |

---

## Hosting somewhere other than Vercel

Nothing in the PHP code is Vercel-specific: `vercel.json`, `.vercelignore`,
`router.php` and `api/index.php` exist only to make a serverless host behave like
a normal one. On Apache, nginx, or shared hosting you can ignore all four.

What you do **not** get for free outside Vercel is the file gatekeeper. Vercel
only uploads what `.vercelignore` allows; a plain server serves whatever sits in
the document root. Two things to add:

**Apache** — `.htaccess` in the repository root already handles it (denies
`sql/`, `pbl/`, `includes/`, `tools/`, documents, and dotfiles; disables
directory listing).

**nginx** — the equivalent, inside the `server { }` block:

```nginx
location ~ ^/(sql|pbl|includes|tools)/ { return 404; }
location ~ /\.(?!well-known)          { return 404; }
location ~* \.(md|txt|pdf|docx|zip|sql|log|ini|yml|yaml|json|lock|bak)$ { return 404; }
```

Both assume the app is served from the repository root. If it lives in a
subdirectory, adjust the patterns accordingly.

Sessions and mail work unchanged: `includes/session-boot.php` falls back to
file-based sessions when the `php_sessions` table is unreachable, and the mail
log transport writes to `sys_get_temp_dir()`, which is a real directory on a
normal host (on Vercel it is ephemeral).

## Local development

Not affected by any of the above.

```bash
php -S 127.0.0.1:8000 -t .
```

Pages are served directly; `api/index.php` is not involved.

To exercise the **exact Vercel routing** locally, use the router shim:

```bash
php -S 127.0.0.1:8030 router.php
```

`router.php` reproduces `vercel.json`: `*.php` and `/` go through the front
controller, static files are served as-is.

---

## Troubleshooting

**500 with an empty body, and only on actions that write**
That is a PHP fatal, not an application error. The two are distinguishable by
the response:

| Response | Cause |
|---|---|
| `500` + `application/json` + `{"ok":false,"error":"..."}` | the application caught a database error and reported it |
| `500` + `text/html` + **no body** | PHP died before it could answer |

`includes/bootstrap.php` now installs a shutdown handler, so a fatal answers in
JSON for `/api/` requests and with a short HTML page otherwise, and writes the
real message — file, line, exception — to the PHP error log as
`nina: fatal ...`. Read that line first; it names the cause exactly.

The most common cause is a missing `mbstring`, because every write path
validates text with `mb_strlen()`:

```bash
php Preflight.php           # FAIL extension: mbstring
php -m | grep mbstring
```

See **1. Check the PHP runtime first**.

**Every request 500s with "could not find driver"**
The runtime ships `pdo_pgsql`. If you see this, the DSN is wrong — usually a
`DATABASE_URL` that is a MySQL URL rather than PostgreSQL.

**Login works, but the next request is logged out**
The `php_sessions` table is missing, so `session_store_ready()` fell back to
file sessions. Run the session part of `sql/deploy.sql`:

```sql
CREATE TABLE IF NOT EXISTS php_sessions (
    id TEXT PRIMARY KEY, data TEXT NOT NULL, last_activity INTEGER NOT NULL
);
```

**Every existing session was signed out at once**
`sql/migrations/010_pw_version_and_email_unique.sql` added `akun.pw_version` and a session only
survives while its stored copy matches. Sessions opened before the migration carry no version, so
they end on the next request. Sign in again; this happens once.

**`request` answers 503 "Layanan email sedang tidak tersedia"**
The reset flow now reports a real infrastructure failure instead of a fake success. Check the
function logs: a missing `password_reset` table, an unreachable database, or an unset `APP_URL`
all land here.

**A reset code is requested but no mail arrives**
`MAIL_API_KEY` and `SMTP_HOST` are both unset, so the log transport is in use. It writes to
`MAIL_LOG_FILE` in local development and refuses to send when `APP_ENV=production`. Run
`php tools/mail-test.php you@example.com` to see which transport is active.

**"Coba lagi dalam N detik" and the user swears they only clicked once**
The limiter is keyed on the identifier and the IP, not the account — three requests per hour
per identifier, ten per IP, sixty seconds apart. Old rows live in `reset_attempt`; they are
pruned after thirty days, and clearing the table is safe if a demo needs a clean slate:

```sql
DELETE FROM reset_attempt;
```

Check the function logs for `session store unavailable` — that log line means
the fallback kicked in.

**404 on every page**
`vercel.json` routes are not being applied. Confirm the file sits at the
repository root and that the project's Root Directory setting in Vercel is not
pointing at a subfolder.

**Images broken but pages load**
`handle: filesystem` was placed before the PHP routes, or `assets/` was excluded.
Check `.vercelignore`.

**Cold-start slowness**
Expected with serverless. The DB round trip on first request dominates. Keep
`memory` at 1024 MB or higher; the PHP runtime is memory-bound, not CPU-bound.
