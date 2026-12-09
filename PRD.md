# PRD — Nina Rasa (Pe Be El)

**Product:** Nina Rasa — restaurant web application
**Version documented:** v1.0 (PHP + PostgreSQL release)
**Status:** In progress — core flows working, ordering not yet persisted
**Last updated:** 2026-11-05

---

## 1. Overview

Nina Rasa is a web application for a bakso and mie ayam restaurant in Malang,
Indonesia. It serves three audiences from one codebase:

1. **Guests** — discover the restaurant, browse the menu, find the location.
2. **Customers** — register, maintain a profile, book a table, build a cart.
3. **Admins** — control how many of each product are available.

The product replaces an earlier static HTML prototype. All pages are now PHP,
authentication is backed by PostgreSQL, and product stock is database-driven.

---

## 2. Problem

| Problem | Consequence |
|---|---|
| Menu and prices were hardcoded in HTML | Any change required editing markup; the database could not be the source of truth |
| No authentication | No way to identify a customer or restrict admin features |
| No stock control | A sold-out product could still be ordered |
| Profile data lived in `sessionStorage` | Every login started from an empty profile |
| No public landing page | A first-time visitor had to guess where to go |

---

## 3. Users and roles

Four roles. `akun.role` currently holds `pengguna` or `admin`; `kasir` is not
used, and `owner` is planned (see §3.1).

### 3.1 Role definitions

**Guest** — no account, no session.

- May view the landing page (`Dashboard.php`) and nothing else.
- Cannot place an order, book a table, or see any price-bearing action result.
- Any purchase attempt funnels into registration: "Pesan" opens the login
  modal, which offers Login or Daftar.
- This is a deliberate commercial boundary: the catalog is a shop window; the
  ordering surface belongs to registered users.

**User** (`pengguna`) — registered customer.

- May order food, under one precondition: **a table must be booked first**.
  Ordering without `selectedSeat` is blocked and redirects to `Kursi.php`.
- Receives a **PDF receipt** (`struk`) after confirming an order — one document
  per order, containing order id, items, quantities, unit prices, subtotal,
  total, table, and timestamp.
- Owns exactly one profile row (`pelanggan`), editable and persisted.

**Admin** — operational manager.

- **Seat management**: release a table that a user has occupied, so it becomes
  available again (the "reactivate" action).
- **Product availability**: set how many of each product are sellable.
- **Sales history**: read past transactions with their line items and totals.
- **Daily sales graph and best sellers**: the same reporting the owner sees.
- Inherits user capabilities (booking, ordering) for testing purposes.

**Owner** — business owner.

- **Menu CRUD**: create, update, and remove catalog entries — name, category,
  price, stock, image, description.
- **Daily sales graph**: revenue per day over a selectable range, with the range
  total, order count, and average order value.
- **Best sellers**: the top three products by units sold for the same range.
- **Staff accounts**: create and delete `admin` and `owner` accounts.
- Cannot touch tables, stock levels through the admin console, or restricted
  admin pages. `Owner.php` is their only console.
- Removal is history-safe: a product that appears on a past order is
  deactivated instead of deleted, so `detail_pesanan` keeps its reference.

### 3.2 Capability matrix

| Capability | Guest | User | Admin | Owner |
|---|---|---|---|---|
| View landing page | ✅ | — | — | — |
| Register / log in | ✅ | — | — | — |
| Browse catalog | ✅ (read-only rail) | ✅ | ✅ | ✅ |
| Edit own profile | — | ✅ | ✅ | — |
| Book a table | — | ✅ | ✅ | — |
| Place an order (requires booking) | — | ✅ | ✅ | — |
| Receive PDF receipt | — | ⬜ | ⬜ | — |
| Release an occupied table | — | — | ✅ | — |
| Edit product stock | — | — | ✅ | — |
| View daily sales graph | — | — | ✅ | ✅ |
| View best-selling products | — | — | ✅ | ✅ |
| Create / delete a staff account | — | — | — | ✅ |
| Create / edit a menu item | — | — | — | ✅ |
| Remove a menu item | — | — | — | ✅ |
| Reactivate a removed item | — | — | — | ✅ |

### 3.3 Role routing

| Role | Lands on after login |
|---|---|
| Guest | `/Dashboard.php` (landing) |
| User | `/Profile.php` until complete, then `/Menu.php` |
| Admin | `/Profile.php` until complete, then `/Admin.php` |
| Owner | `/Profile.php` until complete, then `/Owner.php` |

`Home` is guest-only. It is the public landing page; signed-in users are
redirected away from it and the nav item is omitted for them.

---

## 4. Scope — what ships in v1.0

### 4.1 Public landing page (`Dashboard.php`)

Guest-only, single page, four sections navigated by scroll.

| Requirement | ID |
|---|---|
| Guests see `#home`, `#profile`, `#menu`, `#location` in that order | FR-1.1 |
| Signed-in users are redirected to `/Menu.php` (server-side 302) | FR-1.2 |
| Navbar items are same-page anchors; active section tracked by scroll-spy | FR-1.3 |
| Menu section renders **every** product in a horizontally scrolling rail | FR-1.4 |
| Rail has arrow controls, keyboard support, and a red progress bar | FR-1.5 |
| Location section shows an embedded Google Map and the address | FR-1.6 |
| "Pesan" on a card opens the login modal for guests; no cart is created | FR-1.7 |

### 4.2 Authentication

| Requirement | ID |
|---|---|
| Registration creates an `akun` row plus a linked blank `pelanggan` row in one transaction | FR-2.1 |
| Passwords are hashed with `crypt(..., gen_salt('bf'))` (pgcrypto) | FR-2.2 |
| Login verifies against `password_hash` and regenerates the session id | FR-2.3 |
| Logout clears `$_SESSION`, expires the cookie, destroys the session | FR-2.4 |
| Duplicate username returns a friendly message, never a stack trace | FR-2.5 |

### 4.3 Profile

| Requirement | ID |
|---|---|
| Profile is stored in `pelanggan`, keyed by `akun.pelanggan_id` | FR-3.1 |
| Required: nama, no. HP, email, jenis kelamin, tanggal lahir | FR-3.2 |
| Birth date is required; empty value shows "Tanggal lahir wajib diisi." | FR-3.3 |
| Saved profile reloads on any later login, on any device | FR-3.4 |
| `enforceProfileGate()` redirects incomplete profiles to `/Profile.php` | FR-3.5 |
| Accounts without a `pelanggan_id` get one created at login | FR-3.6 |

### 4.4 Menu and cart (`Menu.php`)

| Requirement | ID |
|---|---|
| All 11 products render from markup with `data-menu-id`, `data-price` | FR-4.1 |
| Search by name and filter by category | FR-4.2 |
| Quantity controls respect stock: `+` disables at `stok` | FR-4.3 |
| A product at `stok = 0` shows "Habis", both buttons disabled | FR-4.4 |
| Cart clamps to stock, including carts restored from `sessionStorage` | FR-4.5 |
| Checkout requires login and a complete profile | FR-4.6 |
| Before checkout the customer chooses Dine-in or Takeaway; the choice is remembered for the session | FR-4.6b |
| Dine-in requires a table, so it routes to `/Kursi.php` unless one is already held | FR-4.6c |
| Takeaway needs no table and goes straight to the confirmation form | FR-4.6d |
| The confirmation form shows the type as fixed text, not a control: changing it could contradict the table the order is attached to | FR-4.6e |
| Order confirmation is **simulated** — nothing is written to the database | FR-4.7 |

### 4.5 Table booking (`Kursi.php`)

| Requirement | ID |
|---|---|
| 10 tables with capacity; one is pre-marked unavailable | FR-5.1 |
| Confirmation requires a selected table, a date, a time, and capacity ≥ guests | FR-5.2 |
| Confirming writes a `reservasi` row; the seat stays `aktif` until an admin releases it | FR-5.3 |
| One active reservation per table — a second attempt returns 409 | FR-5.3b |
| The seat is read from the `reservasi` row on every page render, so a reload, a second tab, or another device keeps it | FR-5.3c |
| Occupied tables render as `Terisi`, are disabled, and cannot be selected | FR-5.4 |
| Occupancy is read from the server, so it holds for every visitor and browser | FR-5.5 |
| Confirmation shows a success state; the button turns green | FR-5.6 |
| After a successful booking the page returns to the menu, where the seat banner is the durable confirmation | FR-5.6b |
| The floor plan is generated from one shared table map (`includes/tables.php`) | FR-5.7 |
| Server-side booking rejects unknown tables and guests over capacity | FR-5.8 |

### 4.6 Admin stock console (`Admin.php`)

| Requirement | ID |
|---|---|
| Page requires `role = 'admin'`; others get a 302 to `/Login.php` | FR-6.1 |
| Lists every product with category, price, stock, and status badge | FR-6.2 |
| Per row: `−`, numeric input, `+`, `Simpan`; Enter also saves | FR-6.3 |
| Absolute write (`stok`) or relative write (`delta`), never both | FR-6.4 |
| Negative stock is rejected with HTTP 400 and a clear message | FR-6.5 |
| `delta` applies atomically with `GREATEST(stok + delta, 0)` | FR-6.6 |
| `status` is derived server-side: `tersedia` when `stok > 0`, else `habis` | FR-6.7 |
| Stock can never go below zero (CHECK constraint + clamp) | FR-6.8 |

### 4.7 Navigation

| Audience | Items |
|---|---|
| Guest | Home · Profile · Menu · Location · Login (anchors on the landing page) |
| Guest elsewhere | Home · Menu · Kursi · Login |
| Customer | Menu · Kursi · Profile · Logout |
| Admin | Menu · Kursi · Profile · Admin · Logout |

`Home` is guest-only: it points at the public landing page, which redirects
signed-in users away.

### 4.8 Deployment

| Requirement | ID |
|---|---|
| Runs on Vercel via `vercel-php` behind a single front controller | FR-7.1 |
| `api/index.php` dispatches only whitelisted paths; everything else 404s | FR-7.2 |
| PHP rewrites are ordered before `handle: filesystem` so source is never served | FR-7.3 |
| Sessions survive between serverless invocations via `php_sessions` | FR-7.4 |
| Database credentials come from the environment, never the repository | FR-7.5 |
| `sql/deploy.sql` provisions a fresh database idempotently | FR-7.6 |

### 4.9 Guest boundary

| Requirement | ID |
|---|---|
| A guest can read the catalog but every purchase affordance leads to auth | FR-8.1 |
| "Pesan" on a catalog card opens the auth modal with Login and Daftar | FR-8.2 |
| A guest never reaches `/Kursi.php`, `/Profile.php`, `/Admin.php`, `/Owner.php` | FR-8.3 |
| Stock state is visible to guests (so "Habis" reads truthfully) but is not actionable | FR-8.4 |

### 4.9b Catalog rendering and staff mode

| Requirement | ID |
|---|---|
| `/Menu.php` renders its cards from the `menu` table, not hardcoded markup | FR-8.5 |
| A birth date must be a real calendar date and cannot be later than today; enforced in the date picker, in `profile.js`, and in `api/profile.php` | FR-8.13 |
| Inactive products (`aktif = false`) never appear in any catalog | FR-8.6 |
| Category filters are derived from `kategori_menu`, not hardcoded | FR-8.7 |
| A menu item created by the owner appears in the catalog on next load | FR-8.8 |
| Admins and owners viewing `/Menu.php` see operational copy ("Mode staf"), not the customer greeting | FR-8.9 |
| Staff do not see the customer-only "Buka hari ini" badge | FR-8.10 |
| Admins and owners viewing `/Kursi.php` see "Status Meja" and occupancy instructions, not the customer invitation | FR-8.11 |
| Customer copy stays plain and direct on both pages — no greeting padding | FR-8.12 |

### 4.10 Ordering with a booking precondition and a PDF receipt

| Requirement | ID |
|---|---|
| Checkout is blocked unless a seat is booked; the user is sent to `/Kursi.php` with an explanation | FR-9.1 |
| Order confirmation writes `pesanan` + `detail_pesanan` in one transaction | FR-9.2 |
| Confirmation downloads a PDF receipt automatically, without leaving the page | FR-9.3 |
| Receipt contents: header, order id, date/time, customer, order type, table, notes, item lines (name × qty, unit price, subtotal), total, status | FR-9.4 |
| `GET /api/receipt.php?id=N` regenerates any order's receipt at any time | FR-9.5 |
| A customer may only download their own receipt; admin and owner may download any | FR-9.5b |
| The PDF is generated server-side with no external library (base-14 Type 1 fonts) | FR-9.5c |
| The endpoint also serves `?format=json` with the PDF base64-encoded, for fetch-based downloads | FR-9.5d |
| The client downloads via a blob built from that JSON, because Chromium hands fetch an empty body for PDF responses | FR-9.5e |
| A failed download surfaces a message instead of failing silently | FR-9.5f |
| Product stock decrements inside the same transaction that writes the order | FR-9.6 |

### 4.11 Admin operations

| Requirement | ID |
|---|---|
| Admin console lists every occupied table: table id, customer, party size, schedule, and since when | FR-10.1 |
| Admin can release an occupied table; it becomes bookable again immediately | FR-10.2 |
| Release sets `status = 'selesai'` and `dirilis_pada`; the row and its history are kept | FR-10.3 |
| Releasing an already-released reservation returns 404 rather than succeeding silently | FR-10.3b |
| Until released, an occupied table stays unavailable to every customer | FR-10.3c |
| Admin can set product stock (existing behaviour, unchanged) | FR-10.4 |
| Admin can browse sales history: date range filter, per-order drill-down | FR-10.5 |
| Sales history shows status, total, and line items per order | FR-10.6 |

### 4.12 Owner — menu CRUD

| Requirement | ID |
|---|---|
| Owner can create a menu item with name, category, price, stock, image, description | FR-11.1 |
| Owner can edit any of those fields on an existing item | FR-11.2 |
| Price accepts any non-negative number; stock must be a non-negative integer | FR-11.3 |
| Category must reference an existing `kategori_menu` row | FR-11.4 |
| Image is chosen by drag-and-drop or a file picker, styled like a form upload control | FR-11.5 |
| The chosen image is downscaled in the browser (max 900 px, JPEG q0.82) before upload | FR-11.5b |
| A path or URL may still be entered instead, for images already in `assets/` | FR-11.5c |
| Accepted types are PNG, JPEG, WEBP, GIF; source files above 8 MB are rejected | FR-11.5d |
| An empty image falls back to the brand logo | FR-11.5e |
| Deleting an item with no order history removes the row | FR-11.6 |
| Deleting an item referenced by `detail_pesanan` deactivates it instead, so history survives | FR-11.7 |
| A deactivated item disappears from the public catalog and the stock console | FR-11.8 |
| Owner can reactivate a deactivated item | FR-11.9 |
| Only the `owner` role may call the CRUD endpoints | FR-11.10 |

### 4.12b Staff account management (owner)

| Requirement | ID |
|---|---|
| Owner can create an `admin` or `owner` account with a username and password | FR-11.11 |
| Username: 3–50 chars, letters/digits/`.`/`_`/`-`, unique | FR-11.12 |
| Password: at least 8 characters for staff accounts | FR-11.13 |
| Role must be exactly `admin` or `owner`; customers cannot be created here | FR-11.14 |
| A new staff account gets a blank `pelanggan` row so the profile gate works | FR-11.15 |
| Owner can delete a staff account | FR-11.16 |
| Owner cannot delete their own account | FR-11.17 |
| Deleting a staff account removes its profile row only when unreferenced | FR-11.18 |
| Only the `owner` role may list, create, or delete staff accounts | FR-11.19 |

### 4.13 Daily sales graph (owner and admin)

| Requirement | ID |
|---|---|
| A bar chart shows revenue per day for a selectable date range | FR-12.1 |
| Range defaults to the last 7 days; both ends are editable | FR-12.2 |
| The end date cannot be earlier than the start date: the pickers bound each other, both panels refuse to query, and the endpoints answer 400 | FR-12.2b |
| Days without sales render as empty bars, not gaps | FR-12.3 |
| The peak day is highlighted in the accent colour | FR-12.4 |
| Summary cards show range revenue, order count, and average order value | FR-12.5 |
| Only `selesai` orders count toward revenue | FR-12.6 |
| Visible to `admin` and `owner`; everyone else gets 403 | FR-12.7 |
| The chart degrades to a message when the range has no sales | FR-12.8 |

### 4.13b Best-selling products (owner and admin)

| Requirement | ID |
|---|---|
| A ranked list shows the top 3 products by units sold for the selected range | FR-12.9 |
| Each row shows rank, thumbnail, name, a relative bar, and units sold | FR-12.10 |
| Ranking counts units sold, not revenue; ties break on revenue | FR-12.11 |
| The panel shares the date range controls with the sales chart | FR-12.12 |
| Only `selesai` orders count | FR-12.13 |
| The list shows an empty state when the range has no sales | FR-12.14 |
| Visible to `admin` and `owner`; everyone else gets 403 | FR-12.15 |

### 4.14 Order persistence

| Requirement | ID |
|---|---|
| Confirming an order writes `pesanan` and one `detail_pesanan` row per line | FR-13.1 |
| `pesanan.meja` is set only for Dine-in; a takeaway order stores `NULL` even when the customer holds a reservation | FR-13.1b |
| The server requires an active reservation for Dine-in and none for takeaway | FR-13.1c |
| Prices and totals are read from the database, never from the request body | FR-13.2 |
| Stock is decremented inside the same transaction as the order write | FR-13.3 |
| A line whose stock changed mid-transaction aborts the whole order with 409 | FR-13.4 |
| Menu rows are locked with `FOR UPDATE` before stock is read | FR-13.5 |
| The response returns the order id, total, and per-line breakdown | FR-13.6 |

### 4.15 Password recovery and visibility

| Requirement | ID |
|---|---|
| Every password field carries a show/hide button (`Login`, `Register`, `ForgotPassword` step 2, owner staff form) | FR-14.1 |
| The button is `type="button"`, so it never submits the form; it toggles `password`/`text` | FR-14.2 |
| The button reports state through `aria-pressed` and a changing `aria-label`; without JavaScript it is absent and the field behaves as before | FR-14.3 |
| `Login.php` links to `ForgotPassword.php` | FR-14.4 |
| The login form accepts an email address or a username, matching what recovery asks for — a visitor who recovered with an address must not meet a form that rejects it | FR-14.4b |
| A recovery request accepts an email address or a username | FR-14.5 |
| The request answers identically for unknown, ambiguous, throttled, and existing accounts | FR-14.6 |
| Recovery uses a six-digit code, not a link: nothing is delivered in a URL | FR-14.7 |
| The code is stored as a bcrypt hash; the plaintext exists only in the email | FR-14.8 |
| A code is valid for 10 minutes and can be spent once | FR-14.9 |
| Issuing a new code retires every earlier pending code for that account | FR-14.10 |
| At most 3 requests per identifier per hour and 10 per IP per hour, with a 60-second cooldown | FR-14.10b |
| A throttled request is reported honestly ("try again in N seconds"), because the limit is keyed on what was typed and on the IP, not on the account | FR-14.10c |
| A wrong code may be tried at most 5 times, after which the code dies and a new one is required | FR-14.10d |
| An account with no profile email is skipped instead of receiving an undeliverable code | FR-14.11 |
| The code is mailed *before* the database row is written, so a delivery failure cannot destroy a code the visitor already holds | FR-14.12 |
| A reset writes a new bcrypt hash and reports the same error for a wrong, expired, and already-spent code | FR-14.13 |
| Recovery does not require being signed out; the code is the credential | FR-14.14 |
| Mail goes through an HTTPS provider when `MAIL_API_KEY` is set, otherwise SMTP when configured, otherwise a log transport that refuses to run when `APP_ENV=production` | FR-14.15 |
| A username may only contain letters, digits, `.`, `_`, `-`, so it can never be mistaken for an email address | FR-14.16 |
| A username match wins outright; email is only consulted when no username matches | FR-14.17 |
| An email address belongs to at most one account (`akun_email_unique`, case-insensitive) | FR-14.18 |
| A staff account cannot be created without an email, because it could never be recovered | FR-14.19 |
| The minimum password length follows the account's role: 6 for customers, 8 for admin and owner | FR-14.20 |
| No password longer than 72 bytes is accepted anywhere — bcrypt's own limit | FR-14.21 |
| A reset bumps `akun.pw_version`, and every request compares it with the session's copy, so a reset signs out every other session | FR-14.22 |
| A session revoked this way explains itself once ("password changed, sign in again") instead of silently becoming a guest | FR-14.23 |
| Spent and expired codes and throttle rows older than 30 days are pruned | FR-14.24 |
| A genuine infrastructure failure is reported as 503, not as a successful send | FR-14.26 |
| A completed reset notifies the account owner by email | FR-14.27 |
| Every state-changing endpoint requires `Content-Type: application/json` | FR-14.28 |
| `ResetPassword.php` is a retirement stub: an old link redirects to the code form with an explanation | FR-14.30 |

---

## 5. Data model

Ten tables in PostgreSQL.

| Table | Purpose | Rows today |
|---|---|---|
| `akun` | Credentials and role | 11 |
| `pelanggan` | Customer profile | 11 |
| `menu` | Product catalog with stock | 11 |
| `kategori_menu` | Categories | 4 |
| `pesanan` | Orders | 2 |
| `detail_pesanan` | Order lines | 3 |
| `php_sessions` | Serverless session storage | 0–1 |
| `reservasi` | Booked tables; `aktif` until an admin releases it | varies |
| `password_reset` | Single-use reset tokens, SHA-256 only | 0–3 |

Nine tables in total. Payment records and raw-material inventory were modelled
once and removed in migration 011 — see §8 #1 and #11.

Columns added by migration 006:

- `menu.deskripsi` — short copy shown under the product name
- `menu.aktif` — soft-delete flag; inactive rows are hidden from every catalog
- `pesanan.meja`, `jenis_pesanan`, `catatan`, `nama_pemesan` — enough to
  reproduce a receipt from the row alone
- indexes on `pesanan.tanggal_pesanan` and `detail_pesanan.pesanan_id` for the
  sales aggregation

**Planned, not yet created** — required by §4.10 and §4.11:

| Table | Purpose | Why |
|---|---|---|
| — | — | — |
| `struk` | Receipt metadata per order | Lets a receipt be regenerated later (FR-9.5) without re-deriving it |

`akun.role` now accepts `pengguna`, `admin`, or `owner`.

### Key relationships

```
akun.pelanggan_id  ──1:1──>  pelanggan.pelanggan_id
menu.kategori_id   ──N:1──>  kategori_menu.kategori_id
pesanan.pelanggan_id ──N:1──> pelanggan
detail_pesanan.pesanan_id ──N:1──> pesanan
```

### Constraints that matter

- `akun.username` UNIQUE; `akun.pelanggan_id` UNIQUE
- `akun.role IN ('pengguna','admin','owner')` (`cek_role`)
- `pelanggan.lower(email)` UNIQUE, partial — one account per address (`akun_email_unique`)
- `menu.stok >= 0` (`cek_menu_stok`)
- `menu.status` is a `GENERATED ALWAYS AS … STORED` column; writing it is an error
- `detail_pesanan.jumlah > 0`, `harga >= 0`, `subtotal >= 0`
- `detail_pesanan.subtotal = harga * jumlah` (`cek_detail_aritmatika`)
- `pesanan.total_harga >= 0` (`cek_pesanan_total`)
- `reservasi.status IN ('aktif','selesai')`; `jumlah_orang BETWEEN 1 AND 20`
- `reservasi (meja)` UNIQUE only `WHERE status = 'aktif'` (`reservasi_meja_aktif_idx`)
- Every time column is `TIMESTAMPTZ`; the session zone is pinned to `Asia/Jakarta`

---

## 6. API surface

| Endpoint | Method | Auth | Purpose |
|---|---|---|---|
| `/api/login.php` | POST | — | Verify credentials, start session, return profile |
| `/api/register.php` | POST | — | Create `pelanggan` + `akun` in one transaction |
| `/api/logout.php` | POST | session | Destroy session and cookie |
| `/api/profile.php` | GET | session | Read the caller's profile |
| `/api/profile.php` | POST | session | Validate and update the profile |
| `/api/menu-public.php` | GET | — | Catalog for the landing rail |
| `/api/menu-stock.php` | GET | — | `menu_id`, `stok`, `tersedia` only |
| `/api/admin/menu-stock.php` | GET | admin | Full stock list |
| `/api/admin/menu-stock.php` | POST | admin | Set `stok` or apply `delta` |
| `/api/orders.php` | POST | session | Persist an order and decrement stock |
| `/api/sales-daily.php` | GET | admin, owner | Daily revenue for a date range |
| `/api/owner/menu.php` | GET | owner | Full catalog plus categories |
| `/api/owner/menu.php` | POST | owner | `create` / `update` / `delete` / `restore` |
| `/api/receipt.php` | GET | session (own) / staff | PDF receipt for one order |
| `/api/reservasi.php` | GET | — | Which tables are currently occupied |
| `/api/reservasi.php` | POST | session | Book a table |
| `/api/admin/reservasi.php` | GET | admin | Occupied tables with holder details |
| `/api/admin/reservasi.php` | POST | admin | `release` a table |
| `/api/best-sellers.php` | GET | admin, owner | Top products by units sold |
| `/api/owner/accounts.php` | GET | owner | Staff accounts |
| `/api/owner/accounts.php` | POST | owner | `create` / `delete` a staff account |

All responses are JSON with an `ok` boolean. Errors carry a human-readable
Indonesian `error` string.

---

## 7. Non-functional requirements

### Design system

Source of truth: `NIMIE_UIUX_Figma_Import.zip` (9 artboards, 1440×900).
Tokens are transcribed from its `README.txt`.

| Token | Value | Use |
|---|---|---|
| `--navy` | `#20265B` | Sidebar, customer topbar, primary button |
| `--indigo` | `#5B63E8` | Primary action, prices, active filter |
| `--orange` | `#F28C28` | Accent, brand mark, "Tambah" button, highlight word |
| `--bg` | `#F7F8FC` | Page background |
| `--surface` | `#FFFFFF` | Cards, inputs |
| `--text` | `#20243A` | Headings, body |
| `--muted` | `#7B8197` | Secondary text, labels |
| `--line` | `#E8EAF1` | Borders |
| `--success` | `#1E9B70` | Tersedia / Selesai |
| `--warning` | `#C77A20` | Menipis / Diproses |
| `--danger` | `#D94B4B` | Kritis / Dibatalkan |

- Typeface: **Inter** throughout, weights 400–800. No display face.
- Radius scale: 10 (inputs), 12 (brand mark), 14 (pills), 16 (cards), 24 (auth card).
- Elevation: one soft shadow, `0 5px 12px rgba(27,36,80,.07)`.
- Two shells: **sidebar** (250 px navy, admin/owner) and **topbar** (88 px navy,
  guest/customer).
- Tokens live in `:root` only — no raw hex anywhere else.
- No inline `style="…"` in any page.

### Redesign status

The palette, type scale, shells, and the admin console are already migrated.
Remaining pages still use the previous warm-cream layout inside the new tokens.

| Surface | State |
|---|---|
| Token layer (`:root`) | ✅ migrated to NIMIE |
| Typeface | ✅ Inter everywhere, Bevan removed |
| Brand mark | ✅ orange tile + wordmark, every page |
| Guest/customer topbar | ✅ navy, white links |
| Admin shell | ✅ 250 px navy sidebar + stat cards |
| Login / Register | ✅ split navy panel + white form card |
| Landing hero | ✅ neutral bg, orange accent word |
| Admin table, badges, buttons | ✅ pill badges, orange/indigo actions |
| Menu, Kursi, Profile layouts | ⬜ still the previous two-column/spread layout |

### Accessibility

- One `<h1>` per page; every section labelled via `aria-labelledby`.
- Visible focus ring on every interactive element (`var(--ring)`).
- Skip link on the landing page.
- Sold-out state conveyed by text, never colour alone.
- `prefers-reduced-motion` disables transforms, smooth scrolling, and the
  skeleton pulse.
- Body text contrast ≥ 4.5:1; muted text measured at 4.82:1.

### Responsive

Breakpoints at 1100, 1024, 900, 780, 720, 600, 560 px. No horizontal page
overflow at 1440, 1024, 768, or 390 px.

### Security

- Prepared statements everywhere; no string-concatenated SQL.
- bcrypt via pgcrypto.
- Session id regenerated on login.
- Cookies `HttpOnly`, `SameSite=Lax`, `Secure` over HTTPS.
- Role read exclusively from `$_SESSION`, never from a request parameter.

---

## 8. Known limitations

These are documented gaps, not bugs.

| # | Limitation | Impact |
|---|---|---|
| 1 | Payments are not modelled at all | No table, no endpoint: settlement is assumed at the cashier. A receipt proves an order happened, not that it was paid |
| 2 | A customer cannot cancel their own booking | Only staff can release a table, so a change of plan needs a request |
| 3 | Ordering is not idempotent | A double-submitted form writes two orders and decrements stock twice |
| 4 | The cart is per tab | `sessionStorage` holds it, so a second tab starts with an empty basket |
| 5 | No CSRF tokens | Write endpoints require a JSON body and cookies are `SameSite=Lax`, which blocks cross-site form posts, but there is no per-session token |
| 6 | No login rate limiting | Brute force is unthrottled |
| 7 | No automated tests | Every check so far has been manual or scripted ad hoc |
| 8 | `Owner.php` and `User.php` are placeholders | Dead links if reached |
| 9 | `Menu.php` prices still come from `data-price` attributes | Both are now generated from the same row, so they cannot drift |
| 11 | `menu.status` is a stored generated column | Recomputed by the database on every write, so it cannot drift; the value is still duplicated on disk |
| 12 | Raw-material inventory is unmodelled | Ingredients have no table, so cost per item — and therefore margin — cannot be computed |
| 13 | Reservations never expire on their own | A table stays occupied until an admin releases it — deliberate, but it means released tables are a required daily chore |
| 14 | Receipt PDFs are text-only | No logo or item thumbnails; a vector image would need an XObject stream |
| 17 | Receipt PDFs do not paginate | A single A4 page; very long orders would overflow the bottom margin |
| 15 | Booking date and time are recorded but not enforced | Only one active reservation per table exists, regardless of schedule |
| 16 | "Profit" is reported as revenue | There is no cost price per item, so the graph shows turnover, not margin |
| 18 | The request path is not padded | Both paths now perform one insert and one mail call, so the timing gap is small but not zero |
| 19 | A reset does not revoke other *devices'* passwords, only sessions | Every session is signed out, but a leaked password remains valid until changed |
| 20 | No email verification | An address is trusted as typed; a mistyped one still cannot receive reset links, though it now fails loudly at send time |
| 21 | Email format is not a database constraint | The application validates it; a direct `UPDATE pelanggan SET email = 'x'` would still be accepted |
| 22 | `pesanan.total_harga` is not checked against its lines | A cross-row invariant needs a trigger; the order transaction keeps them equal, the schema does not |

**Resolved since the previous revision:** timestamps were `TIMESTAMP` without time zone, so a receipt could print "WIB" over a UTC value depending on the host's configuration. Migration 013 converted every timestamp column to `TIMESTAMPTZ` and pinned the session zone; `menu.status` became a generated column (012); order lines gained sign and arithmetic checks (012).

---

## 9. Out of scope for v1.0

- Payment processing of any kind (no table is provisioned for it).
- Raw-material inventory management (no table is provisioned for it).
- Multi-branch support — one location is modelled.
- Email or SMS notifications (transactional password-reset mail is the one exception, see §4.15).
- Dark theme or theme switching.
- Admin user management, audit log, or reporting.
- Native mobile apps.

---

## 10. Success criteria

| Criterion | State |
|---|---|
| A guest can reach the landing page and see all 11 products | Met |
| A guest cannot reach any authenticated page without logging in | Met — every page guard runs in PHP; JSON endpoints check the session too |
| A customer's profile survives logout and a new browser | Met |
| Stock set to 0 by an admin blocks ordering immediately | Met |
| A signed-in user never sees the guest landing page | Met |
| Every page renders without console errors | Met |
| No credentials in the repository | Met |

---

## 11. Roadmap

Sequenced so each step unblocks the next. The role model in §3 is the target;
the ordering features are what make it real.

**v1.1 — Redesign to the NIMIE design system** ✅ *delivered*
Navy sidebar shell on every console, orange accent, Inter, 16px cards and the
stat-card row. The customer topbar is retained only on the landing page.

**v1.2 — Server-side guards everywhere**
`require_login()` / `require_profile()` on `Profile.php`, `Menu.php`,
`Kursi.php`. Today only `Admin.php` is protected server-side. This is the
prerequisite for a truthful guest boundary (FR-8.3).

**v1.3 — Server-side reservations** ✅ *delivered*
`reservasi` table with a partial unique index on `(meja) WHERE status='aktif'`.
Booking is server-validated against one shared table map; the floor plan reads
occupancy from `/api/reservasi.php` (FR-5.2–5.8).

**v1.4 — Persist orders + stock decrement** ✅ *delivered*
`api/orders.php` writes `pesanan` + `detail_pesanan` and decrements
`menu.stok` in one transaction with `FOR UPDATE` locking. Fulfils FR-13.x.

**v1.4b — Owner role, menu CRUD, daily sales graph** ✅ *delivered*
`owner` added to the role CHECK; `api/owner/menu.php` implements
create/update/delete/restore; `api/sales-daily.php` + `assets/js/sales-chart.js`
render the daily bar chart for both admin and owner (FR-11.x, FR-12.x).

**v1.4c — Drag-and-drop image upload, DB-rendered catalog** ✅ *delivered*
Owner images arrive by drop-or-pick, are downscaled to 900 px JPEG in the
browser, and stored as a data URL (`menu.gambar` is now `TEXT`). `/Menu.php`
renders from the same table, so a new menu is orderable immediately
(FR-11.5–11.5e, FR-8.5–8.10).

**v1.5 — PDF receipt** ✅ *delivered*
`api/receipt.php` emits a dependency-free PDF (base-14 Type 1 fonts, hand-built
xref). The download starts the moment an order is confirmed and the same URL
regenerates it later. FR-9.3–9.5c.

**v1.6 — Admin operations** ✅ *partially delivered*
Seat release console shipped (FR-10.1–10.3c). Per-order drill-down (FR-10.6)
is still open.

**v1.7 — Cost price and true profit**
Add `menu.harga_modal` so the owner console can report margin rather than
turnover.

**v1.7b — Best sellers + staff accounts** ✅ *delivered*
`api/best-sellers.php` ranks the top three by units sold and shares the chart's
date range (FR-12.9–12.15). `api/owner/accounts.php` lets the owner create and
delete admin/owner accounts, with a guard against self-deletion
(FR-11.11–11.19).

**v1.8 — Hardening**
CSRF tokens, login rate limiting, audit trail for stock edits and seat
releases, password reset.

### Dependency graph

```
v1.1 redesign ✅
      │
v1.2 server guards
      │
v1.3 reservasi ✅ ───────► v1.6 admin ops ✅ (drill-down open)
      │                          │
v1.4 orders ✅ ────► v1.5 PDF ✅  │
      │                          │
v1.4b owner + CRUD + graph ✅     │
      │                          │
      └──────────► v1.7 margin ◄─┘
                        │
                     v1.8 hardening
```

---

## Appendix — file map

```
index.php                    entry redirect
Dashboard.php                guest landing page (4 sections)
Login.php / Register.php     auth pages
Menu.php                     catalog + cart + simulated order
Kursi.php                    table booking
Profile.php                  profile form
Admin.php                    stock console + sales graph (admin only)
Owner.php                    menu CRUD + sales graph (owner only)
User.php                     placeholder

api/index.php                serverless front controller
api/login.php                POST auth
api/register.php             POST signup
api/logout.php               POST logout
api/profile.php              GET/POST profile
api/menu-public.php          GET catalog (landing)
api/menu-stock.php           GET availability
api/admin/menu-stock.php     GET/POST stock (admin)
api/owner/menu.php           GET/POST menu CRUD (owner)
api/orders.php               POST place an order
api/sales-daily.php          GET daily revenue (admin, owner)
api/receipt.php              GET PDF receipt for one order
api/reservasi.php            GET occupancy / POST book
api/admin/reservasi.php      GET occupied tables / POST release
api/best-sellers.php         GET top products by units sold
api/owner/accounts.php       GET/POST staff accounts

includes/auth.php            session + role guards
includes/session-boot.php    session bootstrap
includes/PdoSessionHandler.php  DB-backed sessions
includes/sales-panel.php     shared sales widget (admin + owner)
includes/ReceiptPdf.php      dependency-free PDF writer
includes/tables.php          floor plan (id + capacity) shared by page and API
includes/best-sellers-panel.php  shared best-seller widget

assets/css/style.css         design system (12 sections)
assets/js/session.js         session helpers + guards
assets/js/nav.js             navigation renderer + scroll-spy
assets/js/menu.js            cart, stock clamping, order simulation
assets/js/kursi.js           table selection
assets/js/profile.js         profile load/save
assets/js/sales-chart.js     daily revenue bar chart
assets/js/owner-menu.js      owner catalog management
assets/js/admin-reservasi.js admin table release console
assets/js/best-sellers.js    top-products panel
assets/js/owner-accounts.js  staff account management

sql/deploy.sql               full production schema + seed
sql/migrations/              001, 002, 003, 005, 006, 007, 008
vercel.json                  runtime + routing
DEPLOY.md                    deployment guide
PRD.md                       this document
router.php                   local Vercel-routing shim

NIMIE_UIUX_Figma_Import.zip  design reference (9 artboards)
```
