# NIMIE — Nina Rasa
## Dokumentasi Teknis & Panduan Presentasi

<div class="cover-meta">

**Sistem** — POS & Inventory untuk kedai bakso–mie ayam
**Stack** — PHP 8.4 · PostgreSQL 17 · nginx · Midtrans Snap
**Tanpa framework** — tanpa Composer, tanpa Node, tanpa build step
**Skala kode** — 54 berkas PHP (9.455 baris) · 14 modul JS (3.711 baris) · 4.227 baris CSS
**Basis data** — 11 tabel · 9 CHECK constraint · 15 index

</div>

<div class="cover-note">

Dokumen ini ditulis untuk empat orang yang harus memahami seluruh sistem
sebelum presentasi. Setiap bagian menyebutkan **berkas dan baris** tempat
sesuatu terjadi, supaya klaim apa pun bisa diperiksa langsung di kode.

Angka pada dokumen ini diambil dari repositori dan dari basis data yang
berjalan, bukan perkiraan.

</div>

<div class="page-break"></div>

## Daftar Isi

1. Ringkasan Sistem
2. Arsitektur
3. Basis Data
4. Backend PHP
5. Frontend JavaScript
6. Integrasi Server
7. Alur Pembayaran Midtrans
8. Keamanan
9. Deployment & Operasional
10. Keterbatasan yang Diketahui
11. Panduan Presentasi (4 Orang)
12. Glosarium

<div class="page-break"></div>

# 1. Ringkasan Sistem

## 1.1 Apa yang dibangun

NIMIE adalah sistem point-of-sale untuk satu kedai bakso dan mie ayam. Sistem
ini menangani empat alur bisnis:

| Alur | Siapa | Hasil |
|---|---|---|
| Melihat & memesan menu | Pelanggan | Pesanan + stok berkurang |
| Memesan meja | Pelanggan | Baris `reservasi` aktif |
| Membayar daring | Pelanggan | Status pesanan `dibayar` |
| Menyajikan & melaporkan | Staf | Status `selesai` + laporan |

## 1.2 Empat peran

Peran disimpan di kolom `akun.role`, dibatasi `CHECK (role IN ('pengguna','admin','owner'))`.

| Peran | Bisa apa | Halaman |
|---|---|---|
| `pengguna` | Pesan menu, pesan meja, bayar, lihat riwayat sendiri | `Menu.php`, `Kursi.php`, `PesananSaya.php` |
| `admin` | Semua di atas + stok produk, meja terisi, riwayat pesanan, tandai selesai | `Admin.php` |
| `owner` | Semua di atas + katalog menu & harga, akun staf | `Owner.php` |
| *(tamu)* | Lihat menu & denah meja saja | `Dashboard.php`, `Menu.php` |

Peran **tidak pernah** dibaca dari parameter request. Sumbernya hanya sesi
server, yang diisi `api/login.php` setelah kredensial diverifikasi
(`includes/auth.php:1-8`).

## 1.3 Yang sengaja tidak dibangun

Keputusan ini penting untuk dijawab kalau ditanya "kenapa tidak ada X?".

| Tidak ada | Alasan |
|---|---|
| Inventori bahan mentah | Butuh resep per produk, satuan berbeda (gram/ml/butir), dan konversi. Model datanya jauh lebih besar. |
| Multi-cabang | Satu lokasi. Menambah cabang berarti kolom `cabang_id` di hampir semua tabel. |
| Refund otomatis | Butuh kebijakan: siapa boleh, dan apakah stok kembali. Belum diputuskan. |
| Pengujian otomatis | Setiap pemeriksaan dilakukan manual atau lewat skrip sementara. Ini keterbatasan, bukan kebanggaan. |

Tabel `pembayaran`, `bahan`, dan `detail_bahan` **pernah** ada di rancangan awal,
lalu dihapus di migrasi 011 karena kosong. Tabel kosong bukan tempat netral — ia
terlihat seperti fitur yang ada padahal tidak.

<div class="page-break"></div>

# 2. Arsitektur

## 2.1 Lapisan

```svg
<svg viewBox="0 0 760 330" width="100%" xmlns="http://www.w3.org/2000/svg">
  <defs>
    <marker id="ar" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto">
      <path d="M0 0 L10 5 L0 10 z" fill="#454B7B"/>
    </marker>
  </defs>
  <style>
    .box { fill:#fff; stroke:#20265B; stroke-width:1.4; }
    .t { fill:#20265B; font-family:Segoe UI,Arial,sans-serif; font-size:12px; font-weight:700; }
    .s { fill:#6B7280; font-family:Consolas,monospace; font-size:9px; }
    .l { fill:#454B7B; font-family:Segoe UI,Arial,sans-serif; font-size:9px; }
    .a { stroke:#454B7B; stroke-width:1.3; fill:none; }
  </style>

  <rect class="box" x="10" y="20" width="170" height="70" rx="4"/>
  <text class="t" x="24" y="45">Browser</text>
  <text class="s" x="24" y="62">HTML + CSS + JS</text>
  <text class="s" x="24" y="76">snap.js (Midtrans)</text>

  <rect class="box" x="225" y="20" width="170" height="70" rx="4"/>
  <text class="t" x="239" y="45">nginx</text>
  <text class="s" x="239" y="62">TLS, deny rules,</text>
  <text class="s" x="239" y="76">real_ip, headers</text>

  <rect class="box" x="440" y="20" width="150" height="70" rx="4"/>
  <text class="t" x="454" y="45">PHP-FPM</text>
  <text class="s" x="454" y="62">halaman .php</text>
  <text class="s" x="454" y="76">endpoint api/</text>

  <rect class="box" x="635" y="20" width="115" height="70" rx="4" stroke-width="1.8"/>
  <text class="t" x="649" y="45">PostgreSQL</text>
  <text class="s" x="649" y="62">11 tabel</text>
  <text class="s" x="649" y="76">PDO</text>

  <path class="a" d="M180 55 L225 55" marker-end="url(#ar)"/>
  <text class="l" x="188" y="48">HTTPS</text>

  <path class="a" d="M395 55 L440 55" marker-end="url(#ar)"/>
  <text class="l" x="400" y="48">FastCGI</text>

  <path class="a" d="M590 55 L635 55" marker-end="url(#ar)"/>
  <text class="l" x="594" y="48">SQL</text>

  <rect class="box" x="225" y="150" width="170" height="60" rx="4" stroke-dasharray="4 3"/>
  <text class="t" x="239" y="173">Midtrans</text>
  <text class="s" x="239" y="190">Snap + webhook</text>

  <path class="a" d="M95 90 L300 150" marker-end="url(#ar)"/>
  <text class="l" x="120" y="122">snap.js</text>

  <path class="a" d="M395 150 L470 90" marker-end="url(#ar)"/>
  <text class="l" x="410" y="122">POST notify</text>

  <text class="s" x="10" y="250">Dua arah berbeda:</text>
  <text class="s" x="10" y="266">• browser → Midtrans: snap.js membuka lembar pembayaran</text>
  <text class="s" x="10" y="282">• Midtrans → server: notifikasi POST ke api/midtrans-webhook.php</text>
  <text class="s" x="10" y="298">Server tidak pernah memanggil balik Midtrans untuk mengubah status.</text>
</svg>
```

## 2.2 Siklus satu request

```svg
<svg viewBox="0 0 760 200" width="100%" xmlns="http://www.w3.org/2000/svg">
  <style>
    .n { fill:#fff; stroke:#20265B; stroke-width:1.2; }
    .t { fill:#20265B; font-family:Segoe UI,Arial,sans-serif; font-size:11px; font-weight:700; }
    .s { fill:#6B7280; font-family:Consolas,monospace; font-size:8.5px; }
  </style>
  <rect class="n" x="8" y="30" width="120" height="58" rx="3"/>
  <text class="t" x="20" y="52">1. nginx</text>
  <text class="s" x="20" y="68">route / deny</text>
  <text class="s" x="20" y="80">TLS, header</text>

  <rect class="n" x="158" y="30" width="130" height="58" rx="3"/>
  <text class="t" x="170" y="52">2. Halaman</text>
  <text class="s" x="170" y="68">require auth</text>
  <text class="s" x="170" y="80">render HTML</text>

  <rect class="n" x="318" y="30" width="130" height="58" rx="3"/>
  <text class="t" x="330" y="52">3. fetch()</text>
  <text class="s" x="330" y="68">JS → api/*.php</text>
  <text class="s" x="330" y="80">JSON</text>

  <rect class="n" x="478" y="30" width="130" height="58" rx="3"/>
  <text class="t" x="490" y="52">4. Endpoint</text>
  <text class="s" x="490" y="68">guard + validasi</text>
  <text class="s" x="490" y="80">query</text>

  <rect class="n" x="638" y="30" width="112" height="58" rx="3" stroke-width="1.6"/>
  <text class="t" x="650" y="52">5. PostgreSQL</text>
  <text class="s" x="650" y="68">PDO prepare</text>
  <text class="s" x="650" y="80">transaksi</text>

  <text class="s" x="8" y="130">Setiap request membuka satu koneksi PDO (singleton, lazy) lewat api/db.php.</text>
  <text class="s" x="8" y="146">Tidak ada endpoint yang membuka koneksi sendiri.</text>
  <text class="s" x="8" y="170">Semua query memakai prepared statement dengan placeholder bernama,</text>
  <text class="s" x="8" y="186">ATTR_EMULATE_PREPARES = false → escaping dilakukan server PostgreSQL.</text>
</svg>
```

## 2.3 Kenapa tanpa framework

| Konsekuensi | Penjelasan |
|---|---|
| Tidak ada autoload | Setiap berkas `require_once` apa yang dipakainya, eksplisit |
| Tidak ada ORM | SQL ditulis tangan; lebih mudah ditunjukkan ke penguji |
| Tidak ada build step | Yang ada di repositori adalah yang berjalan di server |
| Tidak ada dependency | Tidak ada `composer.lock`, tidak ada supply-chain risk |
| Lebih banyak kode manual | Router, validasi, session handler ditulis sendiri |

Ini pilihan sadar: proyek ini harus bisa dibaca dan dipertanggungjawabkan
baris per baris, bukan disembunyikan di balik framework.

<div class="page-break"></div>

# 3. Basis Data

## 3.1 Peta relasi

```svg
<svg viewBox="0 0 780 430" width="100%" xmlns="http://www.w3.org/2000/svg">
  <style>
    .tb { fill:#fff; stroke:#20265B; stroke-width:1.3; }
    .th { fill:#20265B; }
    .tt { fill:#fff; font-family:Segoe UI,Arial,sans-serif; font-size:10px; font-weight:700; }
    .f { fill:#20265B; font-family:Consolas,monospace; font-size:8.5px; }
    .fk { fill:#A55A00; font-family:Consolas,monospace; font-size:8.5px; }
    .rel { stroke:#454B7B; stroke-width:1.2; fill:none; }
    .lbl { fill:#6B7280; font-family:Segoe UI,Arial,sans-serif; font-size:8px; }
  </style>

  <rect class="tb" x="10" y="10" width="150" height="72" rx="3"/>
  <rect class="th" x="10" y="10" width="150" height="18" rx="3"/>
  <text class="tt" x="20" y="23">pelanggan</text>
  <text class="f" x="20" y="42">pelanggan_id PK</text>
  <text class="f" x="20" y="56">nama, no_hp, alamat</text>
  <text class="f" x="20" y="70">email, jenis_kelamin</text>

  <rect class="tb" x="10" y="120" width="150" height="60" rx="3"/>
  <rect class="th" x="10" y="120" width="150" height="18" rx="3"/>
  <text class="tt" x="20" y="133">akun</text>
  <text class="f" x="20" y="152">akun_id PK</text>
  <text class="f" x="20" y="166">username UQ, role</text>
  <text class="fk" x="20" y="178">pelanggan_id FK UQ</text>

  <rect class="tb" x="10" y="220" width="150" height="48" rx="3"/>
  <rect class="th" x="10" y="220" width="150" height="18" rx="3"/>
  <text class="tt" x="20" y="233">kategori_menu</text>
  <text class="f" x="20" y="252">kategori_id PK</text>
  <text class="f" x="20" y="264">nama_kategori</text>

  <rect class="tb" x="10" y="308" width="150" height="72" rx="3"/>
  <rect class="th" x="10" y="308" width="150" height="18" rx="3"/>
  <text class="tt" x="20" y="321">menu</text>
  <text class="f" x="20" y="340">menu_id PK</text>
  <text class="f" x="20" y="354">nama_menu, harga, stok</text>
  <text class="f" x="20" y="368">status GENERATED</text>

  <rect class="tb" x="310" y="10" width="160" height="72" rx="3"/>
  <rect class="th" x="310" y="10" width="160" height="18" rx="3"/>
  <text class="tt" x="320" y="23">pesanan</text>
  <text class="f" x="320" y="42">pesanan_id PK</text>
  <text class="f" x="320" y="56">status_pesanan</text>
  <text class="f" x="320" y="70">total_harga, meja</text>

  <rect class="tb" x="310" y="120" width="160" height="60" rx="3"/>
  <rect class="th" x="310" y="120" width="160" height="18" rx="3"/>
  <text class="tt" x="320" y="133">detail_pesanan</text>
  <text class="f" x="320" y="152">detail_id PK</text>
  <text class="f" x="320" y="166">jumlah, harga</text>
  <text class="f" x="320" y="178">subtotal</text>

  <rect class="tb" x="310" y="220" width="160" height="60" rx="3"/>
  <rect class="th" x="310" y="220" width="160" height="18" rx="3"/>
  <text class="tt" x="320" y="233">pembayaran</text>
  <text class="f" x="320" y="252">pembayaran_id PK</text>
  <text class="f" x="320" y="266">order_id UQ</text>
  <text class="f" x="320" y="278">status, metode</text>

  <rect class="tb" x="310" y="320" width="160" height="60" rx="3"/>
  <rect class="th" x="310" y="320" width="160" height="18" rx="3"/>
  <text class="tt" x="320" y="333">reservasi</text>
  <text class="f" x="320" y="352">reservasi_id PK</text>
  <text class="f" x="320" y="366">meja, status</text>

  <rect class="tb" x="600" y="10" width="170" height="58" rx="3"/>
  <rect class="th" x="600" y="10" width="170" height="18" rx="3"/>
  <text class="tt" x="610" y="23">php_sessions</text>
  <text class="f" x="610" y="42">id PK</text>
  <text class="f" x="610" y="56">data, last_activity</text>

  <rect class="tb" x="600" y="110" width="170" height="58" rx="3"/>
  <rect class="th" x="600" y="110" width="170" height="18" rx="3"/>
  <text class="tt" x="610" y="123">password_reset</text>
  <text class="f" x="610" y="142">token_hash UQ</text>
  <text class="f" x="610" y="156">code_hash, expires_at</text>

  <rect class="tb" x="600" y="210" width="170" height="58" rx="3"/>
  <rect class="th" x="600" y="210" width="170" height="18" rx="3"/>
  <text class="tt" x="610" y="223">reset_attempt</text>
  <text class="f" x="610" y="242">identifier_hash</text>
  <text class="f" x="610" y="256">ip, created_at</text>

  <path class="rel" d="M160 46 L235 46 L235 150 L310 150"/>
  <text class="lbl" x="166" y="40">1:1</text>

  <path class="rel" d="M85 82 L85 120"/>
  <text class="lbl" x="92" y="104">1:1</text>

  <path class="rel" d="M160 330 L235 330 L235 60 L310 60"/>
  <text class="lbl" x="166" y="324">1:N</text>

  <path class="rel" d="M390 82 L390 120"/>
  <text class="lbl" x="397" y="104">1:N</text>

  <path class="rel" d="M390 180 L390 220"/>
  <text class="lbl" x="397" y="204">1:N</text>

  <path class="rel" d="M470 150 L540 150 L540 340 L470 340"/>
  <text class="lbl" x="500" y="144">menu → detail</text>

  <path class="rel" d="M470 350 L540 350 L540 40 L600 40" stroke-dasharray="4 3"/>
  <text class="lbl" x="545" y="100">pelanggan</text>

  <path class="rel" d="M470 366 L540 366 L540 140 L600 140" stroke-dasharray="4 3"/>
  <text class="lbl" x="548" y="200">akun</text>

  <text class="lbl" x="10" y="408">Garis penuh = foreign key dengan integritas referensial. Garis putus-putus = relasi logis lewat pelanggan_id / akun_id.</text>
  <text class="lbl" x="10" y="422">meja bukan foreign key: denah didefinisikan di includes/tables.php, bukan tabel.</text>
</svg>
```

## 3.2 Rincian tabel

### pelanggan

Profil pelanggan. Dibuat saat registrasi (kosong), dilengkapi saat login pertama.

| Kolom | Tipe | Catatan |
|---|---|---|
| `pelanggan_id` | SERIAL PK | |
| `nama` | VARCHAR(255) NOT NULL | boleh `''` sampai profil dilengkapi |
| `no_hp` | VARCHAR(15) NOT NULL | |
| `alamat` | VARCHAR(255) NOT NULL | |
| `email` | VARCHAR(255) | null-able; unik lewat index parsial |
| `jenis_kelamin` | VARCHAR(20) | `laki-laki` / `perempuan` |
| `tanggal_lahir` | DATE | |

### akun

Kredensial dan peran.

| Kolom | Tipe | Catatan |
|---|---|---|
| `akun_id` | SERIAL PK | |
| `username` | VARCHAR(50) UNIQUE NOT NULL | |
| `password_hash` | TEXT NOT NULL | bcrypt, 60 karakter |
| `role` | VARCHAR(20) NOT NULL | `pengguna` / `admin` / `owner` |
| `pelanggan_id` | INTEGER UNIQUE → pelanggan | satu akun satu profil |
| `pw_version` | INTEGER NOT NULL DEFAULT 1 | dinaikkan saat password berubah |

### menu & kategori_menu

| Kolom menu | Tipe | Catatan |
|---|---|---|
| `menu_id` | SERIAL PK | |
| `nama_menu` | VARCHAR(100) | |
| `harga` | NUMERIC(10,2) | uang memakai NUMERIC, bukan float |
| `stok` | INTEGER | `CHECK (stok >= 0)` |
| `status` | — | **GENERATED ALWAYS AS** — mengikuti stok |
| `gambar` | TEXT | bisa berupa path atau data URL |

`status` adalah kolom turunan: `habis` bila `stok = 0`, selain itu `tersedia`.
Database yang menghitungnya, jadi tidak mungkin tidak sinkron dengan stok.

### pesanan

| Kolom | Tipe | Catatan |
|---|---|---|
| `pesanan_id` | SERIAL PK | |
| `tanggal_pesanan` | TIMESTAMPTZ NOT NULL | |
| `total_harga` | NUMERIC(10,2) | `CHECK (total_harga >= 0)` |
| `status_pesanan` | VARCHAR(30) | lihat 3.4 |
| `pelanggan_id` | INTEGER → pelanggan | |
| `meja` | VARCHAR(10) | bukan FK |
| `jenis_pesanan` | VARCHAR(20) | `Dine-in` / `Takeaway` |
| `catatan` | VARCHAR(500) | |
| `nama_pemesan` | VARCHAR(100) | **snapshot**, bukan relasi |

`nama_pemesan` sengaja disalin, bukan dibaca lewat join: riwayat pesanan tidak
boleh berubah ketika pelanggan mengganti nama profilnya.

### detail_pesanan

Baris pesanan. Tiga CHECK menjaganya:

| Constraint | Aturan |
|---|---|
| `cek_detail_subtotal` | `subtotal >= 0` |
| `cek_detail_aritmatika` | `subtotal = harga * jumlah` |
| *(FK)* | `pesanan_id` → pesanan, `menu_id` → menu |

`cek_detail_aritmatika` adalah yang paling penting: mustahil menyimpan baris
yang subtotalnya tidak sama dengan harga × jumlah, bahkan lewat `psql`.

### pembayaran

Satu baris per **percobaan** bayar, bukan per pesanan.

| Kolom | Tipe | Catatan |
|---|---|---|
| `pembayaran_id` | SERIAL PK | |
| `pesanan_id` | INTEGER → pesanan ON DELETE CASCADE | |
| `order_id` | VARCHAR(64) UNIQUE | id yang dikirim ke Midtrans |
| `status` | VARCHAR(30) | `pending`/`capture`/`settlement`/`expire`/… |
| `jumlah` | NUMERIC(12,2) | |
| `metode` | VARCHAR(40) | `qris`, `gopay`, `bank_transfer` |
| `snap_token` | TEXT | token Snap, tidak pernah dikirim ke client |
| `transaction_id` | VARCHAR(64) | id transaksi Midtrans |
| `raw` | JSONB | badan notifikasi asli, untuk audit |
| `stock_returned` | BOOLEAN | penjaga agar stok tidak kembali dua kali |
| `paid_at` | TIMESTAMPTZ | |

### reservasi

| Kolom | Tipe | Catatan |
|---|---|---|
| `reservasi_id` | SERIAL PK | |
| `meja` | VARCHAR(10) | |
| `pelanggan_id` | INTEGER → pelanggan | |
| `jumlah_orang` | INTEGER | |
| `tanggal` | DATE | |
| `waktu` | TIME | |
| `status` | VARCHAR(20) | `aktif` / `selesai` |

### Tiga tabel infrastruktur

| Tabel | Fungsi |
|---|---|
| `php_sessions` | Penyimpanan sesi login (`id`, `data`, `last_activity`) |
| `password_reset` | Kode OTP; `code_hash` bcrypt, `token_hash` SHA-256 |
| `reset_attempt` | Pembatas laju per identifier dan per IP |

## 3.3 Index

15 index, masing-masing punya alasan:

| Index | Tabel | Mempercepat |
|---|---|---|
| `akun_email_unique` | pelanggan | keunikan `lower(email)` — fungsional + parsial |
| `pesanan_tanggal_idx` | pesanan | laporan harian (`BETWEEN`) |
| `pesanan_status_idx` | pesanan | antrean `dibayar`, riwayat per status |
| `detail_pesanan_pesanan_idx` | detail_pesanan | cetak ulang struk |
| `pembayaran_pesanan_idx` | pembayaran | semua percobaan satu pesanan |
| `pembayaran_paid_idx` | pembayaran | **unique parsial** — satu pembayaran sukses per pesanan |
| `reservasi_meja_aktif_idx` | reservasi | **unique parsial** — satu meja aktif per nomor |
| `php_sessions_last_activity_idx` | php_sessions | pembersihan sesi kedaluwarsa |
| `password_reset_token_idx` | password_reset | verifikasi token |
| `password_reset_akun_idx` | password_reset | hitung token per akun |
| `reset_attempt_*` (3) | reset_attempt | throttle per identifier dan per IP |

**Partial unique index** adalah fitur PostgreSQL yang dipakai dua kali. Contoh:

```sql
CREATE UNIQUE INDEX pembayaran_paid_idx
    ON pembayaran (pesanan_id)
    WHERE status IN ('capture', 'settlement');
```

Artinya: boleh ada berapa pun baris `pending` untuk satu pesanan, tetapi
**hanya satu** yang boleh berstatus sukses. Constraint ini yang membuat
pembayaran ganda tidak mungkin terjadi di tingkat database, bukan hanya di kode.

## 3.4 Siklus hidup pesanan

```svg
<svg viewBox="0 0 760 250" width="100%" xmlns="http://www.w3.org/2000/svg">
  <defs>
    <marker id="a2" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto">
      <path d="M0 0 L10 5 L0 10 z" fill="#454B7B"/>
    </marker>
  </defs>
  <style>
    .st { fill:#fff; stroke:#20265B; stroke-width:1.3; }
    .t { fill:#20265B; font-family:Segoe UI,Arial,sans-serif; font-size:10.5px; font-weight:700; }
    .s { fill:#6B7280; font-family:Consolas,monospace; font-size:8.5px; }
    .a { stroke:#454B7B; stroke-width:1.3; fill:none; }
    .l { fill:#454B7B; font-family:Segoe UI,Arial,sans-serif; font-size:8px; }
    .g { fill:#fff; stroke:#D94B4B; stroke-width:1.3; }
    .ok { fill:#fff; stroke:#1E9B70; stroke-width:1.3; }
  </style>

  <rect class="st" x="10" y="60" width="150" height="52" rx="4"/>
  <text class="t" x="24" y="82">menunggu_</text>
  <text class="t" x="24" y="96">pembayaran</text>
  <text class="s" x="24" y="108">stok ditahan</text>

  <rect class="ok" x="230" y="60" width="120" height="52" rx="4"/>
  <text class="t" x="244" y="82">dibayar</text>
  <text class="s" x="244" y="98">uang diterima</text>

  <rect class="ok" x="420" y="60" width="120" height="52" rx="4"/>
  <text class="t" x="434" y="82">selesai</text>
  <text class="s" x="434" y="98">disajikan</text>

  <rect class="g" x="230" y="170" width="120" height="52" rx="4"/>
  <text class="t" x="244" y="192">gagal</text>
  <text class="s" x="244" y="208">stok kembali</text>

  <rect class="g" x="420" y="170" width="120" height="52" rx="4"/>
  <text class="t" x="434" y="192">dibatalkan</text>
  <text class="s" x="434" y="208">refund</text>

  <path class="a" d="M160 86 L230 86" marker-end="url(#a2)"/>
  <text class="l" x="166" y="80">settlement</text>

  <path class="a" d="M350 86 L420 86" marker-end="url(#a2)"/>
  <text class="l" x="358" y="80">staf</text>

  <path class="a" d="M160 100 L195 100 L195 196 L230 196" marker-end="url(#a2)"/>
  <text class="l" x="150" y="140">expire / deny</text>

  <path class="a" d="M350 86 L380 86 L380 196 L420 196" marker-end="url(#a2)"/>
  <text class="l" x="384" y="140">refund</text>

  <text class="s" x="10" y="240">Hanya dua tempat di kode yang menulis status: includes/midtrans.php:729 (webhook) dan api/admin/orders.php:156 (staf).</text>
</svg>
```

| Status | Ditulis oleh | Arti |
|---|---|---|
| `menunggu_pembayaran` | `api/orders.php:167` (INSERT) | pesanan dibuat, stok ditahan |
| `dibayar` | webhook Midtrans | uang diterima |
| `selesai` | `api/admin/orders.php` | makanan diserahkan |
| `gagal` | webhook Midtrans | semua percobaan mati, stok kembali |
| `dibatalkan` | webhook Midtrans (refund) | uang dikembalikan |

## 3.5 Transaksi & konkurensi

### Membuat pesanan

`api/orders.php` menjalankan seluruh pembuatan pesanan dalam **satu transaksi**
dengan **row lock**:

```sql
SELECT menu_id, nama_menu, harga, stok, aktif FROM menu
WHERE menu_id IN (…) FOR UPDATE
```

`FOR UPDATE` mengunci baris menu sampai transaksi selesai. Artinya dua
pelanggan yang memesan porsi terakhir pada saat bersamaan akan **antre**, bukan
sama-sama lolos.

Setelah itu:

```sql
UPDATE menu SET stok = stok - :jumlah
WHERE menu_id = :menu AND stok >= :jumlah
```

Penjagaan `stok >= :jumlah` di klausa `WHERE` membuat `rowCount()` menjadi
sinyal yang andal: kalau 0, stok berubah di antara pembacaan dan penulisan, dan
transaksi dibatalkan.

### Menerapkan notifikasi Midtrans

Webhook mengunci **dua** baris: `pembayaran` dan `pesanan`.

```sql
SELECT … FROM pembayaran WHERE order_id = :order_id FOR UPDATE;
SELECT status_pesanan FROM pesanan WHERE pesanan_id = :id FOR UPDATE;
```

Ini mencegah dua notifikasi untuk pesanan yang sama saling menimpa.

### Mengapa state dihitung ulang

Setelah meng-update satu baris `pembayaran`, kode **menghitung ulang** status
pesanan dari **semua** percobaan:

```
ada yang refund     → dibatalkan
ada yang settlement → dibayar
ada yang pending    → menunggu_pembayaran
semuanya mati       → gagal  (stok dikembalikan sekali)
```

Alasannya nyata: satu pesanan bisa punya beberapa percobaan (setiap klik "Bayar
sekarang" membuat percobaan baru). Kalau hanya baris terbaru yang dilihat, maka
percobaan **lama** yang kedaluwarsa akan membatalkan pesanan yang percobaan
**barunya** masih bisa dibayar.

## 3.6 Tipe uang

`total_harga` dan `harga` memakai `NUMERIC`, bukan `FLOAT`/`DOUBLE`.

```sql
SELECT 0.1::float8 + 0.2::float8;   -- 0.30000000000000004
SELECT 0.1::numeric + 0.2::numeric; -- 0.3
```

Untuk uang, galat pembulatan bukan hal sepele. Midtrans sendiri mengirim
`gross_amount` sebagai string desimal (`"45000.00"`), dan membandingkannya
dengan float akan gagal pada nilai tertentu.

<div class="page-break"></div>

# 4. Backend PHP

## 4.1 Peta berkas

| Berkas | Baris | Isi |
|---|---|---|
| `includes/midtrans.php` | 765 | seluruh integrasi pembayaran |
| `includes/password-reset.php` | 573 | OTP, throttle, validasi |
| `includes/mailer.php` | 470 | SMTP / HTTP / log transport |
| `includes/auth.php` | 290 | guard peran, sesi |
| `includes/ReceiptPdf.php` | 226 | generator PDF struk |
| `includes/bootstrap.php` | 154 | env, timezone, fatal handler |
| `includes/PdoSessionHandler.php` | 103 | sesi di PostgreSQL |
| `includes/session-boot.php` | 103 | start session + fallback |
| `includes/env.php` | 76 | pembaca `.env` |
| `includes/session-state.php` | 76 | state untuk JS |
| `includes/password-policy.php` | 51 | satu aturan password |
| `includes/reservation.php` | 51 | baca reservasi aktif |
| `includes/tables.php` | 24 | denah meja |

## 4.2 Koneksi database

`api/db.php:62` — satu fungsi, satu koneksi, dibuka malas.

```php
function db(): PDO
{
    static $pdo = null;
    if ($pdo !== null) return $pdo;
    …
}
```

Urutan pembacaan konfigurasi:

1. `DATABASE_URL` / `POSTGRES_URL`
2. `DB_HOST` / `DB_PORT` / `DB_NAME` / `DB_USER` / `DB_PASS`
3. default `localhost` / `postgres`

Tiga opsi PDO yang penting:

```php
PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,  // gagal = exception
PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,        // array asosiatif
PDO::ATTR_EMULATE_PREPARES   => false,                   // prepare di server
```

`ATTR_EMULATE_PREPARES = false` adalah baris yang membuat injeksi SQL **tidak
mungkin**, bukan sekadar "sudah di-escape": query dan data dikirim terpisah ke
PostgreSQL.

## 4.3 Tiga helper yang dipakai semua endpoint

`api/db.php`:

| Fungsi | Tugas |
|---|---|
| `request_input()` | membaca body JSON **atau** form POST |
| `require_json_request()` | menolak request non-JSON dengan 415 |
| `json_response($payload, $status)` | set header + encode + `exit` |

`require_json_request()` bukan sekadar validasi format — ia adalah pertahanan
CSRF. Form HTML lintas-origin tidak bisa mengirim `Content-Type:
application/json` tanpa preflight CORS. Jadi mewajibkan JSON membuat endpoint
tulis tidak bisa dijangkau halaman asing.

## 4.4 Pola endpoint

Setiap endpoint mengikuti urutan yang sama:

```php
require __DIR__ . '/db.php';
require __DIR__ . '/../includes/auth.php';

if (method !== 'POST')          → 405
require_json_request();          // untuk endpoint tulis
auth_start();
if (auth_user() === null)       → 401
require_admin() / require_owner();  // sesuai peran
$input = request_input();
// validasi → 400 dengan pesan spesifik
try {
    $pdo->beginTransaction();
    … FOR UPDATE …
    $pdo->commit();
} catch (PDOException $e) {
    $pdo->rollBack();
    error_log(…);
    json_response([…], 500);
}
json_response(['ok' => true, …]);
```

Kode status HTTP yang dipakai konsisten:

| Kode | Kapan |
|---|---|
| 200 | berhasil, termasuk penolakan yang wajar (salah password) |
| 400 | input tidak valid |
| 401 | belum login / sesi tidak sah |
| 403 | login tapi peran tidak cukup |
| 404 | data tidak ada |
| 405 | metode salah |
| 409 | konflik (username dipakai, stok berubah, meja terisi) |
| 415 | bukan JSON |
| 500 | kegagalan server |
| 503 | layanan tidak tersedia (Midtrans mati, email gagal) |

## 4.5 Lapisan auth

`includes/auth.php` menyediakan delapan guard, berpasangan untuk halaman dan
endpoint:

| Untuk halaman (redirect) | Untuk endpoint (JSON) |
|---|---|
| `require_login_page()` | — |
| `require_guest_page()` | — |
| `require_complete_profile_page()` | `auth_profile_complete()` |
| `require_admin_page()` | `require_admin()` |
| `require_owner_page()` | `require_owner()` |
| — | `require_staff()` (admin **atau** owner) |

Perbedaan halaman vs endpoint penting: halaman me-redirect ke `/Login.php`,
endpoint membalas `401 {"ok":false}`. JS yang memutuskan apa yang ditampilkan.

## 4.6 Gerbang profil

Fitur yang sering ditanyakan saat demo: **login berhasil ≠ bisa memakai
aplikasi**.

```php
function auth_profile_complete(): bool
{
    foreach (['nama','no_hp','email','jenis_kelamin','tanggal_lahir'] as $field) {
        if (trim((string) ($_SESSION[$field] ?? '')) === '') return false;
    }
    return true;
}
```

Akibatnya, akun baru — termasuk admin dan owner hasil seed — **selalu** mendarat
di `/Profile.php` dulu. Ini disengaja: struk dan pesanan butuh nama dan kontak.

## 4.7 Sesi

### Kenapa di database

`includes/PdoSessionHandler.php` menyimpan sesi di tabel `php_sessions`, bukan
file. Alasannya historis: deployment pertama memakai host serverless yang tidak
berbagi filesystem, sehingga sesi file hilang di antara request.

`start_session()` di `includes/session-boot.php` memilih penyimpanan:

1. Coba `SELECT 1 FROM php_sessions LIMIT 0`
2. Berhasil → pakai handler PDO
3. Gagal → jatuh ke sesi file (pengembangan lokal tanpa database)

### Invalidasi saat password berubah

`akun.pw_version` dinaikkan setiap password diganti. Setiap request membandingkan
salinan di sesi dengan nilai di tabel:

```php
$current = $row !== false && (int) $row['pw_version'] === $version;
```

Tanpa ini, "ganti password" hanya mengganti kunci tanpa mengganti gembok —
siapa pun yang sudah memegang sesi lama tetap masuk.

Perhatikan **fail open** saat database bermasalah:

```php
} catch (Throwable $e) {
    error_log(…);
    $current = true;   // database down tidak boleh menendang semua pengunjung
}
```

Ini keputusan sadar dengan trade-off: keamanan sedikit dikorbankan demi
ketersediaan, dan alasannya ditulis di komentar.

## 4.8 Validasi

Tiga lapis, dan penting untuk dijelaskan saat presentasi:

| Lapis | Contoh | Menangkap |
|---|---|---|
| Browser | `required`, `type="date"` | salah ketik |
| PHP | `filter_var`, `preg_match`, panjang | input jahat |
| Database | `CHECK`, `UNIQUE`, `FK` | bug di PHP, atau `psql` langsung |

Contoh yang bagus untuk ditunjukkan:

```php
if (!preg_match('/^[A-Za-z0-9._-]+$/', $username)) { … }
```

Username dibatasi karakter tertentu karena dulu username bisa berupa alamat
email, dan permintaan reset untuk alamat itu lalu cocok dengan **dua** akun.

Contoh kedua, validasi tanggal:

```php
$date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
return $date !== false && $date->format('Y-m-d') === $value;
```

Regex saja menerima `2026-02-31`; PostgreSQL lalu melempar error dan request
yang seharusnya `400` menjadi `500`.

## 4.9 Penanganan error

`includes/bootstrap.php:103` memasang shutdown handler:

```php
register_shutdown_function(function () {
    $error = error_get_last();
    if (!in_array($error['type'], [E_ERROR, E_PARSE, …])) return;
    error_log('nina: fatal … in file:line');
    if (!headers_sent()) http_response_code(500);
    echo nina_wants_json_error()
        ? json_encode(['ok' => false, 'error' => 'Kesalahan server. …'])
        : '<!DOCTYPE html>…';
});
```

Kenapa ini ada: dengan `display_errors=Off`, fatal PHP menghasilkan `500` dengan
**body kosong**. Dari browser, itu tidak bisa dibedakan dari database mati atau
deploy rusak. Handler ini mengubahnya menjadi jawaban yang bisa dibaca, dan
mencatat penyebab sebenarnya ke log.

Bedanya bisa dikenali dari header:

| Jawaban | Arti |
|---|---|
| `500` + `application/json` + `{"ok":false,…}` | error aplikasi, tertangani |
| `500` + `text/html` + kosong | PHP mati sebelum sempat menjawab |

## 4.10 Aturan password

`includes/password-policy.php` — satu sumber aturan:

| Peran | Minimal |
|---|---|
| `pengguna` | 6 karakter |
| `admin`, `owner` | 8 karakter |
| semua | maksimal 72 **byte** |

Batas 72 byte bukan preferensi: itu batas keras bcrypt. Karakter ke-73 dan
seterusnya diabaikan algoritma, sehingga dua password panjang yang berbeda akan
saling mengenali.

<div class="page-break"></div>

# 5. Frontend JavaScript

## 5.1 Prinsip

Tidak ada framework, tidak ada bundler. Setiap berkas adalah satu IIFE atau satu
skrip halaman yang mengambil elemen berdasarkan `id`.

| Pola | Contoh |
|---|---|
| Satu berkas = satu tanggung jawab | `kursi.js` hanya soal meja |
| Data dari `fetch()` JSON | semua endpoint membalas `{ok, …}` |
| DOM dibangun dengan `createElement` | bukan `innerHTML` untuk data pengguna |
| `textContent`, bukan `innerHTML` | mencegah XSS dari nama menu |
| Token request untuk mencegah race | `admin-orders.js`, `admin-history.js` |

`textContent` dipakai di mana-mana karena nama menu dan nama pelanggan berasal
dari input pengguna. Menyisipkannya lewat `innerHTML` akan menjadi celah XSS.

## 5.2 Peta modul

| Modul | Baris | Tanggung jawab |
|---|---|---|
| `menu.js` | 583 | katalog, keranjang, checkout, Snap |
| `owner-menu.js` | 443 | CRUD menu + unggah gambar |
| `admin-history.js` | 383 | riwayat pesanan, filter, detail |
| `nav.js` | 345 | sidebar sesuai peran |
| `kursi.js` | 312 | denah meja, reservasi |
| `pesanan-saya.js` | 269 | riwayat pelanggan, bayar ulang |
| `owner-accounts.js` | 223 | akun staf |
| `admin-orders.js` | 217 | antrean pesanan |
| `session.js` | 200 | identitas & state |
| `sales-chart.js` | 190 | grafik penjualan |
| `admin-reservasi.js` | 165 | meja terisi |
| `profile.js` | 148 | form profil |
| `best-sellers.js` | 141 | menu terlaris |
| `password-toggle.js` | 92 | tombol lihat password |

## 5.3 State: satu sumber kebenaran

`assets/js/session.js` menyimpan identitas di `sessionStorage` dan membacanya
ulang di setiap halaman. Tetapi state yang **menentukan** ada di server:

```php
nina_session_state_script($state);
```

`includes/session-state.php` menuliskan state ke halaman sebagai JSON saat
render. JS membacanya, bukan menebak. Konsekuensinya: meja yang dipegang
pelanggan tetap sama di tab lain, di perangkat lain, dan setelah reload —
karena sumbernya baris `reservasi`, bukan `sessionStorage`.

## 5.4 Keranjang

Keranjang disimpan di `sessionStorage` (bukan `localStorage`) supaya hilang saat
tab ditutup — pelanggan tidak menemukan pesanan lama yang membingungkan besok
pagi.

Alur checkout di `menu.js:379`:

```
klik Checkout
  → belum login?          buka modal login
  → profil belum lengkap? redirect /Profile.php
  → tanya Dine-in/Takeaway
      Dine-in tanpa meja → redirect /Kursi.php?need_seat=1
  → POST /api/orders.php
  → respons berisi token Snap
  → window.snap.pay(token, {onSuccess, onPending, onError, onClose})
  → semua hasil redirect ke /PesananSaya.php?<status>=<id>
```

Perhatikan: **setiap** hasil — termasuk `onClose` — mengarah ke halaman riwayat.
Pelanggan yang menutup popup tidak terjebak; pesanannya tetap ada dan bisa
dibayar lagi.

## 5.5 Polling setelah bayar

`pesanan-saya.js` melakukan polling selama ada pesanan `menunggu_pembayaran`:

| Parameter | Nilai |
|---|---|
| Interval | 5 detik |
| Batas | 72 kali (~6 menit) |
| Berhenti | saat tidak ada pesanan pending |
| Pause | saat tab `document.hidden` |

Ini perlu karena QRIS dibayar **di luar** browser: pelanggan pindah ke aplikasi
bank, memindai, lalu kembali. Notifikasi Midtrans tiba jauh setelah halaman
selesai dimuat.

## 5.6 Mencegah race

Dua panel admin memakai pola token:

```js
var token = ++loadToken;
fetch(…).then(function (data) {
    if (token !== loadToken) return;   // jawaban lama, abaikan
    render(data);
});
```

Tanpa ini, refresh 30 detik yang sedang berjalan bisa menimpa hasil klik
"Selesai" yang lebih baru, sehingga pesanan yang baru diselesaikan muncul lagi.

## 5.7 Snap

```php
$midtrans = nina_midtrans_public_config();
```

```html
<script src="https://app.sandbox.midtrans.com/snap/snap.js"
        data-client-key="…"></script>
```

Hanya **Client Key** yang masuk ke halaman. **Server Key** tidak pernah
dikirim ke browser — ia hanya dipakai `includes/midtrans.php` untuk memanggil
API dan memverifikasi tanda tangan.

Bila Snap gagal dimuat (diblokir CSP, jaringan), kode jatuh ke `redirect_url`
yang juga dikembalikan server.

<div class="page-break"></div>

# 6. Integrasi Server

## 6.1 nginx + PHP-FPM

`deploy/nginx.conf` melakukan enam hal yang tidak bisa dilakukan PHP:

| Aturan | Tujuan |
|---|---|
| `return 301 https://…` di blok :80 | tidak ada trafik HTTP polos |
| `location ~ ^/(sql\|includes\|tools\|pbl)(/\|$)` → 404 | folder internal tidak bisa diakses |
| `location ~ /\.(?!well-known)` → 404 | `.env`, `.git` |
| `\.(md\|txt\|pdf\|docx\|zip\|sql\|log\|json\|…)$` → 404 | dokumen tidak bisa diunduh |
| `client_max_body_size 4m` | unggah gambar menu (base64) |
| `set_real_ip_from …` + `real_ip_header CF-Connecting-IP` | `REMOTE_ADDR` = IP pengunjung |

**Urutan blok `location` penting.** nginx mencocokkan regex dari atas ke bawah,
jadi aturan tolak harus berada **sebelum** `location ~ \.php$`. Kalau
dibalik, `/includes/env.php` akan sampai ke FastCGI dan dieksekusi.

`fastcgi_param HTTPS on;` memberi tahu PHP bahwa request datang lewat TLS,
sehingga cookie sesi ditandai `secure`.

## 6.2 Variabel lingkungan

`includes/env.php` membaca `.env` di root repositori. Aturan yang perlu
diketahui saat demo:

| Ditulis | Dibaca sebagai |
|---|---|
| `KEY=value` | `value` |
| `KEY="value"` | `value` (kutip dilepas) |
| `KEY=abc#def` | `abc#def` (`#` hanya komentar di awal baris) |
| `KEY=value   ` | `value` (spasi di akhir dipangkas) |

**Variabel lingkungan asli menang** atas isi `.env` — tetapi hanya bila
bernilai. Variabel kosong dianggap tidak ada, karena dulu `SMTP_USER=` di shell
menutupi alamat yang benar di `.env`.

## 6.3 Cloudflare dan IP asli

Di belakang Cloudflare, `REMOTE_ADDR` adalah IP edge, sama untuk semua
pengunjung. Dua akibat:

1. Pembatas laju reset password per-IP menjadi global
2. Log akses tidak berguna untuk investigasi

Solusi berlapis:

| Lapis | Mekanisme |
|---|---|
| Utama | `set_real_ip_from` + `real_ip_header CF-Connecting-IP` di nginx |
| Cadangan | `TRUSTED_PROXIES` di `.env`, dibaca `nina_request_ip()` |

Cadangan hanya mempercayai header bila peer langsung ada di daftar. Daftar
kosong berarti tidak ada header yang dipercaya — jadi tidak bisa dipalsukan.

## 6.4 Email

`includes/mailer.php` mendukung tiga transport, dipilih otomatis:

| Dikonfigurasi | Transport | Untuk |
|---|---|---|
| `SMTP_HOST` | SMTP langsung | produksi, tanpa domain sendiri |
| `MAIL_API_KEY` | HTTP API | bila punya domain + akun provider |
| tidak ada | file log | pengembangan lokal |

SMTP ditulis manual (tanpa library) karena hanya butuh satu hal: mengirim satu
email teks. STARTTLS di port 587 dan TLS implisit di 465 sama-sama didukung.

## 6.5 Midtrans — dua arah yang tidak bertemu

Ini bagian yang paling sering salah dipahami saat presentasi.

```svg
<svg viewBox="0 0 760 300" width="100%" xmlns="http://www.w3.org/2000/svg">
  <defs>
    <marker id="a3" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto">
      <path d="M0 0 L10 5 L0 10 z" fill="#454B7B"/>
    </marker>
  </defs>
  <style>
    .p { fill:#fff; stroke:#20265B; stroke-width:1.3; }
    .t { fill:#20265B; font-family:Segoe UI,Arial,sans-serif; font-size:10.5px; font-weight:700; }
    .s { fill:#6B7280; font-family:Consolas,monospace; font-size:8.5px; }
    .a { stroke:#454B7B; stroke-width:1.3; fill:none; }
    .l { fill:#454B7B; font-family:Segoe UI,Arial,sans-serif; font-size:8px; }
    .x { fill:#D94B4B; font-family:Segoe UI,Arial,sans-serif; font-size:8px; }
  </style>

  <rect class="p" x="10" y="30" width="140" height="50" rx="3"/>
  <text class="t" x="22" y="52">Browser</text>
  <text class="s" x="22" y="68">snap.js</text>

  <rect class="p" x="10" y="150" width="140" height="50" rx="3"/>
  <text class="t" x="22" y="172">Server PHP</text>
  <text class="s" x="22" y="188">api/*.php</text>

  <rect class="p" x="330" y="90" width="150" height="60" rx="3" stroke-dasharray="4 3"/>
  <text class="t" x="342" y="112">Midtrans</text>
  <text class="s" x="342" y="128">Snap + notifikasi</text>

  <rect class="p" x="580" y="150" width="160" height="50" rx="3"/>
  <text class="t" x="592" y="172">PostgreSQL</text>
  <text class="s" x="592" y="188">pembayaran</text>

  <path class="a" d="M150 45 L330 100" marker-end="url(#a3)"/>
  <text class="l" x="180" y="62">1. snap.js buka lembar bayar</text>

  <path class="a" d="M150 175 L330 135" marker-end="url(#a3)"/>
  <text class="l" x="160" y="165">2. POST /snap (Server Key)</text>

  <path class="a" d="M405 150 L405 210 L150 210" marker-end="url(#a3)"/>
  <text class="l" x="200" y="226">3. token Snap → browser</text>

  <path class="a" d="M480 120 L580 165" marker-end="url(#a3)"/>
  <text class="l" x="490" y="140">4. notifikasi POST</text>

  <text class="x" x="10" y="270">Yang TIDAK terjadi: server tidak pernah bertanya ke Midtrans untuk mengubah status.</text>
  <text class="x" x="10" y="286">Status hanya berubah dari notifikasi bertanda tangan yang masuk.</text>
</svg>
```

### Verifikasi tanda tangan

Midtrans mengirim `signature_key` di setiap notifikasi:

```
SHA512(order_id + status_code + gross_amount + SignatureSecretKey)
```

`nina_midtrans_signature_valid()` menghitung ulang nilai itu dan membandingkan
dengan `hash_equals()` — perbandingan waktu-konstan, supaya jawaban tidak bisa
ditebak dari lamanya respons.

Bila gagal: `401`, dan tidak ada satu pun field yang dibaca.

### Kenapa ada dua kunci untuk verifikasi

Dashboard Midtrans saat ini memisahkan:

| Kunci | Dipakai untuk |
|---|---|
| **Signature Secret Key** | menandatangani notifikasi |
| **Server Key** | otorisasi API (Snap, status) |

Pada akun lama keduanya sama. Kode menerima tanda tangan yang cocok dengan
**salah satu** kunci yang dikonfigurasi:

```php
foreach (nina_midtrans_signature_secrets() as $secret) {
    if (hash_equals(hash('sha512', …), $given)) return true;
}
```

Ini tidak melemahkan apa pun: setiap kandidat adalah rahasia, dan penyerang yang
tidak tahu satu pun tidak bisa menghasilkan hash apa pun.

### Respons webhook

| Kode | Kapan | Efek |
|---|---|---|
| 200 | diterapkan, atau ditolak permanen | Midtrans berhenti mengirim ulang |
| 401 | tanda tangan salah | ditolak, tidak ada yang ditulis |
| 500 | gagal menyimpan | Midtrans mengirim ulang — ini yang diinginkan |

Kode `200` untuk "order tidak dikenal" disengaja: order itu tidak akan pernah
menjadi dikenal, jadi mengirim ulang tidak ada gunanya.

<div class="page-break"></div>

# 7. Alur Pembayaran Midtrans

## 7.1 Dari checkout sampai selesai

| # | Langkah | Berkas |
|---|---|---|
| 1 | Pelanggan klik Checkout | `menu.js:379` |
| 2 | Validasi login + profil + meja | `menu.js`, `session.js` |
| 3 | `POST /api/orders.php` | — |
| 4 | Kunci baris menu `FOR UPDATE` | `api/orders.php:110` |
| 5 | Cek stok, hitung total dari DB | `api/orders.php:120-145` |
| 6 | INSERT pesanan `menunggu_pembayaran` | `api/orders.php:160` |
| 7 | INSERT detail, kurangi stok | `api/orders.php:180-200` |
| 8 | COMMIT | `api/orders.php:205` |
| 9 | INSERT `pembayaran` + panggil Snap | `includes/midtrans.php:300` |
| 10 | Kembalikan token ke browser | `api/orders.php:233` |
| 11 | `snap.pay(token)` | `menu.js` |
| 12 | Pelanggan bayar | Midtrans |
| 13 | Midtrans POST notifikasi | `api/midtrans-webhook.php` |
| 14 | Verifikasi tanda tangan | `midtrans.php:209` |
| 15 | Kunci baris, hitung ulang status | `midtrans.php:636` |
| 16 | Status → `dibayar` | `midtrans.php:729` |
| 17 | Staf klik Selesai | `api/admin/orders.php:156` |
| 18 | Status → `selesai` | — |

**Langkah 8 dan 9 sengaja dipisah.** Panggilan ke Snap terjadi **setelah**
transaksi database selesai. Alasannya: gateway yang lambat tidak boleh menahan
lock baris menu. Kalau Snap gagal, pesanan tetap tersimpan dan bisa dibayar
dari halaman riwayat.

## 7.2 Kenapa `order_id` unik per percobaan

```php
function nina_midtrans_order_id(int $pesananId): string
{
    return sprintf('NR-%d-%s', $pesananId, strtoupper(bin2hex(random_bytes(4))));
}
```

Midtrans menolak `order_id` yang dipakai ulang. Karena itu setiap klik "Bayar
sekarang" membuat **percobaan baru** dengan id baru. Satu pesanan bisa punya
beberapa baris `pembayaran`; `pembayaran_paid_idx` yang menjamin hanya satu yang
sukses.

## 7.3 Sandbox vs produksi

| | Sandbox | Produksi |
|---|---|---|
| `MIDTRANS_IS_PRODUCTION` | `false` | `true` |
| Uang | palsu | nyata |
| Membayar QRIS | lewat **simulator** | aplikasi bank pelanggan |
| Aplikasi bank asli | **tidak bisa** | ya |

Untuk demo, QRIS dibayar lewat
`simulator.sandbox.midtrans.com/v2/qris/index` dengan URL gambar QR. Snap
menampilkan QR tetapi tidak pernah menunjukkan URL-nya, sehingga
`tools/qris-url.php` mengambilnya dari API status.

<div class="page-break"></div>

# 8. Keamanan

## 8.1 Ringkasan pertahanan

| Ancaman | Pertahanan | Lokasi |
|---|---|---|
| Injeksi SQL | prepared statement, emulate=false | `api/db.php:90` |
| XSS | `textContent`, bukan `innerHTML` | semua JS |
| CSRF | wajib `application/json` + cookie `SameSite=Lax` | `api/db.php:129` |
| Escalation peran | peran dari sesi saja | `includes/auth.php` |
| Password bocor | bcrypt via `pgcrypto`, tidak pernah di PHP | `sql/deploy.sql:13` |
| Sesi dicuri setelah ganti password | `pw_version` | `includes/auth.php:52` |
| Reset password disalahgunakan | OTP + throttle + hash | `includes/password-reset.php` |
| Notifikasi Midtrans palsu | SHA-512 + `hash_equals` | `midtrans.php:209` |
| Pembayaran ganda | unique index parsial | `sql/deploy.sql` |
| Akses berkas internal | nginx deny rules | `deploy/nginx.conf` |
| Clickjacking | `X-Frame-Options: SAMEORIGIN` | nginx |
| Downgrade HTTPS | HSTS + redirect 301 | nginx |

## 8.2 Password

Password **tidak pernah** menjadi parameter pembanding di PHP. Hash dan
verifikasi keduanya terjadi di database:

```sql
SELECT akun_id FROM akun
WHERE username = :username
  AND crypt(:password, password_hash) = password_hash;
```

`pgcrypto` membuat bcrypt dengan salt per baris, sehingga dua pengguna dengan
password sama menghasilkan hash berbeda.

## 8.3 Token reset

| Nilai | Disimpan sebagai | Ada di |
|---|---|---|
| Kode 6 digit | bcrypt (`code_hash`) | email pelanggan |
| Challenge | SHA-256 (`token_hash`) | badan request |

Kode asli hanya ada di email. Bila isi database bocor, pencuri tidak bisa
memakainya untuk masuk.

Throttle: 3 permintaan per identifier per jam, 10 per IP, jeda 60 detik. Kunci
throttle adalah **hash dari yang diketik**, bukan `akun_id`, supaya jawaban
untuk alamat yang tidak terdaftar sama persis dengan yang terdaftar.

## 8.4 Yang belum ditangani

| Celah | Dampak | Catatan |
|---|---|---|
| Tidak ada verifikasi email | alamat salah ketik tidak pernah menerima reset | dilaporkan, tidak disembunyikan |
| Tidak ada 2FA | akun staf hanya dilindungi password | di luar cakupan |
| Tidak ada idempotency key | form terkirim dua kali = dua pesanan | stok berkurang dua kali |
| Tidak ada rekonsiliasi | notifikasi hilang = pesanan tertahan `menunggu_pembayaran` | lihat 10.2 |

<div class="page-break"></div>

# 9. Deployment & Operasional

## 9.1 Prasyarat

| Komponen | Versi | Wajib |
|---|---|---|
| PHP | 8.1+ (diuji 8.4) | `pdo_pgsql`, `mbstring`, `curl`, `openssl` |
| PostgreSQL | 13+ (diuji 17) | ekstensi `pgcrypto` |
| nginx | 1.18+ | modul `realip` |

`mbstring` adalah yang paling sering hilang. Tanpanya, `mb_strlen()` di
`api/register.php:45` mematikan setiap request tulis dengan `500` berbadan
kosong.

## 9.2 Satu direktori, dan itu adalah checkout git

Ini penyebab bug deployment yang nyata di proyek ini:

| Gejala | Sebab |
|---|---|
| `git pull` bilang "Already up to date" tetapi situs masih kode lama | ada dua salinan; yang di-pull bukan yang disajikan |
| `Permission denied` saat dijalankan sebagai `www-data` | checkout ada di bawah `/home/<user>`, mode `750` |

Aturan: direktori yang dilayani nginx **adalah** checkout git itu sendiri.
Perbarui dengan:

```bash
sudo -u www-data git -C /var/www/nina-rasa pull
sudo -u www-data git -C /var/www/nina-rasa log --oneline -1
```

Perintah kedua menjawab "apakah situs sudah versi terbaru?" — tidak ada cara
lain yang bisa dipercaya.

## 9.3 Preflight

`Preflight.php` memeriksa 16 hal dalam satu laporan:

```
OK   PHP 8.4.x
OK   extension: pdo_pgsql
OK   extension: mbstring
OK   extension: curl
OK   extension: openssl
OK   APP_URL
WARN APP_ENV                    not production
OK   mail transport             smtp
OK   midtrans keys              sandbox
OK   midtrans environment       sandbox keys against the sandbox endpoint
OK   midtrans notification URL
OK   midtrans snap reachable
OK   database connection        connected to ninarasa as nina_app
OK   database read              11 menu row(s)
OK   database write             INSERT + sequence + rollback succeeded
OK   schema                     11 table(s) present
OK   session store              php_sessions reachable
```

Uji tulis berjalan di dalam transaksi yang di-rollback, jadi tidak meninggalkan
baris. CLI keluar dengan kode non-nol bila ada `FAIL`.

## 9.4 Alat bantu

| Alat | Fungsi |
|---|---|
| `tools/webhook-test.php` | mengirim notifikasi bertanda tangan; `--order=N` untuk pesanan nyata, `--bad-signature` untuk membuktikan penolakan |
| `tools/qris-url.php` | mencetak URL gambar QRIS untuk simulator |
| `tools/cleanup-orders.php` | hapus pesanan uji + kembalikan stok; **dry run** kecuali `--apply` |
| `tools/mail-test.php` | mencetak percakapan SMTP |
| `Preflight.php` | pemeriksaan menyeluruh |

<div class="page-break"></div>

# 10. Keterbatasan yang Diketahui

Bagian ini disengaja. Sistem yang mengaku tanpa kelemahan biasanya hanya belum
diperiksa.

## 10.1 Daftar

| # | Keterbatasan | Dampak |
|---|---|---|
| 1 | Tanpa pengujian otomatis | setiap pemeriksaan manual |
| 2 | Tanpa verifikasi email | alamat salah ketik tidak bisa reset |
| 3 | Tanpa idempotency key | submit ganda = pesanan ganda |
| 4 | `total_harga` tidak dicocokkan dengan baris | invariant butuh trigger |
| 5 | `meja` bukan foreign key | denah di kode, bukan tabel |
| 6 | Reservasi tidak kedaluwarsa sendiri | staf harus merilis meja |
| 7 | Tanpa refund otomatis | butuh kebijakan manual |
| 8 | Bcrypt cost 6 | bawaan `gen_salt('bf')`; naik ke 12 = login 60× lebih lambat |
| 9 | Tanpa rekonsiliasi notifikasi | lihat 10.2 |

## 10.2 Celah yang paling penting: notifikasi hilang

Bila Midtrans mengirim notifikasi saat server mati, pesanan tetap
`menunggu_pembayaran` selamanya — padahal pelanggan sudah membayar.

Midtrans mengirim ulang beberapa kali, tetapi tidak selamanya.

Penutupnya sudah tersedia tetapi belum dipasang: `nina_midtrans_transaction_status()`
di `includes/midtrans.php:493` dapat menanyakan status sebenarnya ke Midtrans.
Yang belum ada adalah skrip yang memanggilnya berkala untuk pesanan yang
menggantung lebih dari ~10 menit.

<div class="page-break"></div>

# 11. Panduan Presentasi (4 Orang)

## 11.1 Pembagian

Saran pembagian agar setiap orang punya bagian yang bisa dipertanggungjawabkan
sendiri, tanpa tumpang tindih.

| Orang | Bagian | Berkas kunci |
|---|---|---|
| **A** | Latar belakang, masalah, alur bisnis, demo | — |
| **B** | Basis data: skema, constraint, transaksi | `sql/deploy.sql` |
| **C** | Backend PHP: endpoint, auth, sesi, keamanan | `api/`, `includes/` |
| **D** | Frontend JS + integrasi server + Midtrans | `assets/js/`, `deploy/` |

Setiap orang harus bisa menjawab **satu** pertanyaan lanjutan dari bagiannya.
Contoh: B harus bisa menjelaskan partial unique index; C harus bisa menjelaskan
`ATTR_EMULATE_PREPARES`; D harus bisa menjelaskan kenapa Server Key tidak
pernah sampai ke browser.

## 11.2 Urutan demo (10 menit)

| Menit | Aksi | Yang dibuktikan |
|---|---|---|
| 0:00 | Buka `Dashboard.php` sebagai tamu | halaman publik, tanpa login |
| 0:30 | `Menu.php` — lihat katalog | data dari `api/menu-public.php` |
| 1:00 | Register akun baru | `POST /api/register.php` |
| 1:30 | Login → dipaksa ke `/Profile.php` | gerbang profil |
| 2:30 | Lengkapi profil → `Menu.php` | state sesi |
| 3:00 | Pilih meja di `Kursi.php` | baris `reservasi` |
| 3:30 | Tambah menu, Checkout | transaksi + stok turun |
| 4:00 | Snap terbuka, pilih QRIS | token Snap |
| 4:30 | Bayar lewat simulator | notifikasi Midtrans |
| 5:00 | `/PesananSaya.php` berubah **Dibayar** | webhook + verifikasi tanda tangan |
| 5:30 | Login sebagai admin → `Admin.php` | peran |
| 6:00 | Klik **Selesai** pada pesanan | transisi `dibayar` → `selesai` |
| 6:30 | Buka **Riwayat pesanan**, filter `gagal` | query + index |
| 7:00 | Coba buka `/Admin.php` sebagai pelanggan | `403` / redirect |
| 7:30 | `psql` — tunjukkan `detail_pesanan` menolak subtotal salah | CHECK constraint |
| 8:30 | `Preflight.php` | seluruh sistem hijau |

## 11.3 Pertanyaan yang hampir pasti ditanya

**"Kenapa tidak pakai framework?"**
Karena proyek ini harus bisa dipertanggungjawabkan baris per baris. Tanpa
framework, setiap keputusan terlihat: router, validasi, session handler ditulis
sendiri. Trade-off-nya lebih banyak kode manual.

**"Kenapa session di database, bukan file?"**
Deployment pertama memakai host serverless yang tidak berbagi filesystem.
Sekarang tidak lagi wajib, tetapi handler PDO tetap dipakai dan tetap benar.

**"Bagaimana mencegah dua orang memesan porsi terakhir?"**
`SELECT … FOR UPDATE` mengunci baris menu selama transaksi, dan `UPDATE … WHERE
stok >= :jumlah` memastikan stok tidak pernah negatif. `rowCount() = 0` berarti
stok berubah di tengah jalan, dan transaksi dibatalkan.

**"Bagaimana memastikan notifikasi Midtrans asli?"**
SHA-512 atas `order_id + status_code + gross_amount + secret`, dibandingkan
dengan `hash_equals()`. Tanpa secret, tanda tangan tidak bisa dipalsukan.

**"Kenapa ada dua kunci Midtrans?"**
Dashboard memisahkan Signature Secret Key (menandatangani notifikasi) dari
Server Key (otorisasi API). Kode menerima tanda tangan dari salah satunya.

**"Apa yang terjadi kalau server mati saat pembayaran?"**
Notifikasi hilang, pesanan tertahan `menunggu_pembayaran`. Ini keterbatasan yang
diketahui; penutupnya (rekonsiliasi) sudah tersedia fungsinya tetapi belum
dipasang sebagai cron.

**"Kalau QRIS tidak bisa dibayar aplikasi asli, bagaimana demo-nya?"**
Sandbox memakai simulator. Di produksi pelanggan memindai dengan aplikasi
banknya sendiri; tidak ada yang berubah di kode selain
`MIDTRANS_IS_PRODUCTION=true`.

**"Kenapa `meja` tidak punya tabel sendiri?"**
Denahnya statis dan didefinisikan di `includes/tables.php`. Menambah tabel
`meja` berarti migrasi data untuk sesuatu yang tidak berubah. Trade-off-nya:
tidak ada integritas referensial dari database untuk kolom itu.

## 11.4 Angka yang bisa dikutip

| Angka | Nilai |
|---|---|
| Berkas PHP | 54 |
| Baris PHP | 9.455 |
| Modul JS | 14 |
| Baris JS | 3.711 |
| Baris CSS | 4.227 |
| Tabel | 11 |
| CHECK constraint | 9 |
| Index | 15 |
| Endpoint API | 23 |
| Halaman | 13 |
| Migrasi | 15 |

<div class="page-break"></div>

# 12. Glosarium

| Istilah | Arti di proyek ini |
|---|---|
| **PDO** | Lapisan akses database PHP; dipakai dengan prepared statement |
| **prepared statement** | Query dan data dikirim terpisah, sehingga injeksi SQL tidak mungkin |
| **`FOR UPDATE`** | Kunci baris sampai transaksi selesai; membuat request lain antre |
| **transaksi** | Sekumpulan query yang berhasil semua atau batal semua |
| **partial index** | Index yang hanya berlaku untuk baris yang memenuhi syarat `WHERE` |
| **generated column** | Kolom yang nilainya dihitung database, tidak bisa ditulis langsung |
| **TIMESTAMPTZ** | Timestamp dengan zona waktu; menyimpan titik waktu absolut |
| **bcrypt** | Algoritma hash password yang lambat dengan sengaja |
| **Snap** | Halaman pembayaran Midtrans yang bisa disematkan |
| **webhook** | HTTP POST dari layanan luar ke server kita saat ada kejadian |
| **signature_key** | Tanda tangan pada notifikasi Midtrans, dibuktikan dengan SHA-512 |
| **idempoten** | Dijalankan berkali-kali, hasilnya sama dengan sekali |
| **FPM** | FastCGI Process Manager; proses PHP yang melayani nginx |
| **guard** | Fungsi yang menghentikan request bila syarat akses tidak terpenuhi |
| **dry run** | Menjalankan alat tanpa mengubah data, hanya melaporkan rencananya |

<div class="page-break"></div>

## Penutup

<div class="closing">

Tiga kalimat yang merangkum sistem ini:

**Satu.** Sebelas tabel: delapan untuk data bisnis, tiga untuk infrastruktur.
Pembayaran daring ada; inventori bahan mentah dan multi-cabang sengaja tidak.

**Dua.** Kebenaran data dijaga database, bukan hanya PHP — foreign key, sembilan
CHECK constraint, keunikan parsial, dan kolom turunan membuat keadaan tidak
valid tidak bisa diwakili, bahkan lewat `psql` langsung.

**Tiga.** Pesanan berjalan dalam satu transaksi dengan row lock, sehingga stok
dan pesanan tidak pernah berselisih — termasuk saat dua pelanggan memesan porsi
terakhir pada saat yang sama.

</div>
