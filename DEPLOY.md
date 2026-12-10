# Deploying Nina Rasa

A plain PHP 8.1+ application served by nginx and PHP-FPM from a Debian host.
No framework, no build step, no Node.

Two things the server has to provide, both handled outside PHP:

- **Extensions.** `pdo_pgsql` and `mbstring` are required — see step 1.
- **Request gating.** PHP files run; `sql/`, `includes/`, `tools/` and document
  formats must not be served. `deploy/nginx.conf` does this. **`.htaccess` is
  not read by nginx**, so the repository copy protects Apache hosts only.

The configuration that ships here is `deploy/nginx.conf`; step 4 installs it.

> **Legacy:** this project was previously deployed to Vercel. The front
> controller (`api/index.php`), the local routing shim (`router.php`) and
> `vercel.json` have been removed, because a normal web server makes them
> unnecessary and they were the source of two separate faults.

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

PostgreSQL 13 or newer, reachable from the web server. Local, or managed —
Neon, Supabase, and a hosted Postgres all work; the connection string is what
matters.

```bash
sudo -u postgres createuser --pwprompt ninarasa
sudo -u postgres createdb -O ninarasa ninarasa
```

Then provision the schema:

```bash
psql "postgresql://ninarasa:password@localhost:5432/ninarasa" -f sql/deploy.sql
```

`sql/deploy.sql` creates every table, the `pgcrypto` extension, the session
table, and seeds all 11 products. It is idempotent, so running it again on an
existing database is safe.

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
| `TRUSTED_PROXIES` | optional; comma-separated addresses or CIDR blocks of proxies in front of this app |

`TRUSTED_PROXIES` exists because the password-reset limiter keys one of its
buckets on the visitor's address, and `REMOTE_ADDR` behind nginx or Cloudflare
is the proxy, not the visitor — which made that limit global instead of per
person. nginx's `real_ip` module (configured in `deploy/nginx.conf`) fixes it
properly; this variable is the fallback for a host where that cannot be set.

```ini
# Only when the origin accepts traffic from Cloudflare alone.
TRUSTED_PROXIES=173.245.48.0/20,103.21.244.0/22,103.22.200.0/22,…
```

Leave it unset when requests reach PHP directly. A header is only believed when
the immediate peer is on this list, so an unset value cannot be spoofed.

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

## 3c. Payment — Midtrans Snap

Orders are settled online. Without keys the application still runs: it refuses
new orders with a `503` rather than creating one nobody can pay for.

### Get the keys

1. Sign in at <https://dashboard.sandbox.midtrans.com> for testing, or
   <https://dashboard.midtrans.com> for real money.
2. **Settings → Access Keys → General Credentials**. Recent dashboards show
   three values, and all three are needed:

   | On screen | Goes to | Purpose |
   |---|---|---|
   | **Signature Secret Key** | `MIDTRANS_SIGNATURE_KEY` | signs notifications |
   | **Client Key** | `MIDTRANS_CLIENT_KEY` | embedded in the page |
   | **Server Key** (named, under *Server Keys*) | `MIDTRANS_SERVER_KEY` | authenticates API calls |

   The named Server Key is created with **Generate server key**; give it
   **Snap Checkout → Write** and nothing else. Click its name in the table to
   reveal the value.

   Older accounts have a single Server Key that serves both roles. In that case
   leave `MIDTRANS_SIGNATURE_KEY` unset — the webhook accepts a notification
   signed by either value.

3. Put them in `.env`:

```ini
MIDTRANS_SERVER_KEY=xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
MIDTRANS_CLIENT_KEY=xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
MIDTRANS_SIGNATURE_KEY=xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx
MIDTRANS_IS_PRODUCTION=false
```

Keys carry no environment prefix. The dashboard shows the keys belonging to
whichever environment is selected in the dropdown; which endpoint is called is
decided by `MIDTRANS_IS_PRODUCTION`, not by the key's shape.

A **Server Key is shown only once**, at generation. The details panel for an
existing key never reveals the value again — if it was not copied, generate a
new one, deploy it, then revoke the old.

`MIDTRANS_IS_PRODUCTION` must be exactly `true` to charge real money. Unset,
empty, or anything else uses the sandbox.

### Point Midtrans at the webhook

**Settings → Configuration → Payment Notification URL:**

```text
https://your-domain/api/midtrans-webhook.php
```

It must be reachable from the public internet over HTTPS. The application does
not need to reach Midtrans for this direction — Midtrans calls in.

The endpoint verifies `signature_key` (SHA-512 of order id, status code, gross
amount and the Server Key) before reading any field. A body that fails is
answered `401` and discarded.

### How an order moves

```text
POST /api/orders.php
  → order committed, stock reserved, status menunggu_pembayaran
  → Snap token returned, snap.js opens the payment sheet

Midtrans → POST /api/midtrans-webhook.php
  settlement / capture  → status dibayar
  pending               → status menunggu_pembayaran
  expire / deny / cancel / failure → status gagal, stock returned
  refund                → status dibatalkan
```

The order status is recomputed from **all** payment attempts on that order, not
just the one in the notification. That is what makes a retry safe: an old
attempt expiring cannot cancel an order whose newer attempt is still waiting.

`POST /api/payment.php` reopens a pending order. It is what the "Bayar sekarang"
button on `/PesananSaya.php` calls, and the recovery path for a customer who
closed the popup.

### Test it in the sandbox

1. `php Preflight.php` — `midtrans keys`, `midtrans notification URL` and
   `midtrans snap reachable` must all read `OK`.
2. Register as a customer, add something to the cart, check out.
3. In the Snap sheet pick **BCA VA** or **QRIS**. Sandbox gives you a fake
   number; a "simulator" link next to it marks the payment as paid.
4. Within a few seconds the order flips to **Dibayar** on `/PesananSaya.php`.

Card testing uses `4811 1111 1111 1114`, any future expiry, CVV `123`, OTP
`112233`.

### If nothing arrives

| Symptom | Cause |
|---|---|
| order stays `menunggu_pembayaran` | webhook URL wrong, or nginx/Cloudflare blocking the POST |
| `401` in the Midtrans dashboard | `MIDTRANS_SERVER_KEY` in `.env` differs from the account that sent it |
| `503` on checkout | keys missing — `php Preflight.php` names which |
| Snap sheet never opens | snap.js blocked by the CSP in `deploy/nginx.conf`; it allows `app.sandbox.midtrans.com` and `app.midtrans.com` |

Check the application log for `midtrans-webhook: rejected a notification` and
`midtrans: snap rejected the transaction`.

### Going live

1. Switch the dashboard to production, copy the **production** keys.
2. Set `MIDTRANS_IS_PRODUCTION=true` and replace both keys.
3. Set the production Payment Notification URL.
4. Enable the payment methods you actually want under
   **Settings → Snap Preferences**. The application does not choose them.

---

## 4. Deploy

There is no build. Deploying means: put the files in place, configure nginx,
and make `.env` readable by PHP-FPM only.

```bash
# 1. One checkout, and it is the one being served. Never a second copy.
sudo mkdir -p /var/www
sudo git clone https://github.com/lindwnrl/Pe-Be-El.git /var/www/nina-rasa
sudo chown -R www-data:www-data /var/www/nina-rasa

# 2. Configuration
sudo cp deploy/nginx.conf /etc/nginx/sites-available/nina-rasa
sudo ln -sf /etc/nginx/sites-available/nina-rasa /etc/nginx/sites-enabled/nina-rasa
sudo rm -f /etc/nginx/sites-enabled/default

# 3. Secrets: owner root, group www-data, no world read
sudo install -m 640 -g www-data .env /var/www/nina-rasa/.env

# 4. Reload
sudo nginx -t && sudo systemctl reload nginx
```

`deploy/nginx.conf` assumes `/var/www/nina-rasa`, PHP 8.3 and the domain
`ninarasa.lindhu.dev`. Change those if yours differ — in particular, `root` must
name the directory that holds `Dashboard.php`, and `fastcgi_pass` must name a
socket that exists in `/run/php/`.

### One directory, or none of it works

The site directory must be the git checkout itself. Two failure modes come from
splitting them:

| Symptom | Cause |
|---|---|
| `git pull` says "Already up to date" but the site runs old code | you pulled in a second clone that nginx does not serve |
| `Permission denied` on `includes/` when run as `www-data` | the checkout lives under `/home/<user>`, which is mode `750` and unreadable by the web user |

If you already have a copy elsewhere, remove it after confirming the served
directory is the checkout:

```bash
grep -r "root " /etc/nginx/sites-enabled/     # the directory that matters
cd /var/www/nina-rasa && git status           # must say "On branch main"
```

Update the site with `sudo -u www-data git -C /var/www/nina-rasa pull`, not by
copying files into it. `git status` there is the only reliable answer to "is the
live site up to date?".

The certificate comes from Let's Encrypt, which needs port 80 reachable first:

```bash
sudo apt install certbot python3-certbot-nginx
sudo certbot --nginx -d ninarasa.lindhu.dev
```

### What the nginx config enforces

| Rule | Why |
|---|---|
| `client_max_body_size 4m` | the owner console posts a base64 image; nginx's 1m default rejected large ones with its own HTML 413 |
| `set_real_ip_from …` + `real_ip_header CF-Connecting-IP` | so `REMOTE_ADDR` is the visitor, not the Cloudflare edge |
| `location ~ ^/(sql\|includes\|tools\|pbl)(/\|$)` → 404 | those directories must never be served |
| `location ~ /\.(?!well-known)` → 404 | `.env`, `.git`, `.htaccess` |
| `location ~* \.(md\|txt\|pdf\|…)$` → 404 | docs were downloadable before this rule existed |
| `fastcgi_param HTTPS on` | lets PHP mark the session cookie `secure` |
| security headers | HSTS, `nosniff`, `X-Frame-Options`, a CSP |

Regex `location` blocks are matched in order, so the deny rules come **before**
`location ~ \.php$` — otherwise `/includes/env.php` would reach FastCGI.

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
BASE=https://your-domain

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

## Hosting on Apache instead

Nothing in the PHP is nginx-specific. On Apache, the repository `.htaccess`
already denies `sql/`, `includes/`, `tools/`, dotfiles and document formats, and
disables directory listing — `deploy/nginx.conf` is simply the same policy
written for nginx. Pick one; they are not meant to be combined.

---

## Local development

Not affected by any of the above.

```bash
php -S 127.0.0.1:8000 -t .
```

Pages are served directly. The built-in server does not read `.htaccess` either,
so it also serves `sql/` and `.env` — fine on localhost, never expose it.

```bash
php Preflight.php        # same checks, no web server needed
```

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
nginx is not reading the site config. Check `sudo nginx -t`, confirm the symlink
in `/etc/nginx/sites-enabled/`, and confirm `root` points at the directory that
holds `Dashboard.php`.

**404 on `/api/...` or `/includes/...`**
That is the deny rule working. `/api/` is allowed; `/includes/`, `/sql/`,
`/tools/` and `/pbl/` are not, and never should be.

**404 on every image or stylesheet**
The static `location` block or the `root` path is wrong. `curl -I
https://your-domain/assets/css/style.css` must return `200` with a
`Content-Type: text/css`.

**413 Request Entity Too Large, and the page is nginx's HTML**
`client_max_body_size` is below the upload. `deploy/nginx.conf` sets `4m`; if you
wrote your own config, nginx defaults to `1m`, while
`api/owner/menu.php` accepts up to 2.5 MB of base64.

**Password reset says "Coba lagi dalam N detik" for everyone**
`REMOTE_ADDR` is the proxy, so every visitor shares one throttle bucket. Either
keep the `set_real_ip_from` block in `deploy/nginx.conf`, or set
`TRUSTED_PROXIES` in `.env` — see step 3.

**Cold-start slowness**
Not applicable to a persistent PHP-FPM host. If the first request is slow, it is
the database round trip or DNS, not PHP startup.
