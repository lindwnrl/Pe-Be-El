<h1 align = "center">Pe Be El</h1>

## Minggu-October-25
Update tentang interface dari Profile , Dashboard dan sebagian dari Menu sesuai arahan Yudhistira Andhika
namun belum di integrasi dengan Javascript.

## Senin-October-26
Update javascript di page menu dan profile.Dimana di bagian menu sudah ada fitur sorting-by-category dan di bagian profile ada perubahan photo-profile.

## Rabu-October-28
Add javascript ke menu dan sedikit penambahan interface untuk menu.Juga terdapat perubahan design untuk kursi disertai javascript-nya

## Kamis-October-29
Add Session untuk seluruh fitur

## Selasa-November-3
Pergantian dari static .html menjadi .php.Juga penambahan autentikasi login dan register

## Senin-November-9
Re-design tampilan dan perombakan landing page

## Kamis-November-12
Penambahan feature add admin dan owner di laman owner dan sedikit polishing untuk final

## Selasa-November-25
Sesi login, role, dan meja sekarang dipegang server: setiap halaman mencetak status dari `$_SESSION`
(`includes/session-state.php`), guard halaman berjalan di PHP, dan papan meja membaca baris `reservasi`
milik akun. Tab baru atau reload tidak lagi dianggap tamu, dan meja yang sudah dipesan tidak lagi hilang
setelah refresh. Pesan flash dipindah ke session PHP.

## Selasa-November-25 (lanjutan)
Lupa password: `ForgotPassword.php` menerima email atau username, lalu mengirim tautan sekali pakai
(berlaku 1 jam) ke `ResetPassword.php`. Yang disimpan hanya SHA-256 token, permintaan selalu dijawab
sama agar tidak bisa dipakai menebak akun mana yang terdaftar, dan tautan dibangun dari `APP_URL`
bukan dari header Host. Pengiriman email lewat penyedia HTTPS bila `MAIL_API_KEY` diisi; tanpa itu
pesan ditulis ke file log (dan transport log menolak jalan saat `APP_ENV=production`).
Semua field password kini punya tombol mata (`assets/js/password-toggle.js`).

## Kamis-November-26
Mengatur ulang password sekarang juga mengakhiri semua sesi lain: `akun.pw_version` naik saat reset,
dan setiap request membandingkannya dengan salinan di sesi (`includes/auth.php`). Sesi yang gugur
mendapat satu pesan penjelasan, bukan diam-diam jadi tamu.
Perbaikan lain pada alur lupa password: username hanya boleh huruf/angka/`.`/`_`/`-` sehingga tidak
bisa menyerupai email; satu email hanya untuk satu akun (indeks unik); akun staf wajib punya email;
panjang password mengikuti role (6 pengguna, 8 staf) dan maksimal 72 byte (batas bcrypt);
token kedaluwarsa dipangkas; kegagalan infrastruktur dilaporkan 503 alih-alih "terkirim";
`APP_ENV` dibandingkan tanpa peduli huruf besar/kecil; endpoint tulis menolak body non-JSON.
Migrasi: `sql/migrations/010_pw_version_and_email_unique.sql`.

## Kamis-November-26 (lanjutan)
Pengiriman email kini bisa lewat SMTP sungguhan (Gmail/Outlook/mail hosting), jadi tautan reset
benar-benar sampai ke kotak masuk tanpa perlu domain sendiri. Pengaturan dibaca dari `.env`
(`includes/env.php`); variabel environment asli selalu menang. Cek dulu dengan
`php tools/mail-test.php email@anda.com` — alat itu mencetak jawaban server apa adanya.
Kalau pengiriman gagal, endpoint menjawab 503 dan token ditarik kembali supaya bisa dicoba lagi.

Database dirapikan: tabel `pembayaran`, `bahan`, dan `detail_bahan` dihapus karena tidak pernah
dipakai (pembayaran diselesaikan di kasir, inventori bahan baku di luar lingkup v1.0). Tabel kosong
bukan tempat netral — ia terlihat seperti fitur yang ada. Skema sekarang 9 tabel.
Migrasi: `sql/migrations/011_drop_unused_tables.sql`.

## Senin-November-30
Empat celah integritas yang sebelumnya hanya dijaga PHP sekarang dijaga database:
`detail_pesanan.jumlah > 0`, `harga/subtotal >= 0`, `subtotal = harga × jumlah`, dan
`pesanan.total_harga >= 0`. `menu.status` berhenti menjadi kolom yang ditulis tangan dan
menjadi `GENERATED ALWAYS AS ... STORED` dari `stok`/`aktif`, sehingga tidak bisa lagi
menyimpang dari stok yang dijelaskannya.
Zona waktu dibereskan: semua kolom waktu menjadi `TIMESTAMPTZ`, zona sesi dikunci ke
`Asia/Jakarta` di `api/db.php`, dan zona PHP di `includes/bootstrap.php` — struk kini
mencetak jam yang benar tanpa bergantung pada setelan server.
Migrasi: `012_constraints_and_generated_status.sql`, `013_timestamptz.sql`.

## Selasa-Desember-1
Lupa password diganti dari tautan menjadi **kode 6 digit**. Alasannya tiga cacat yang tidak bisa
diperbaiki tanpa mengubah bentuk: token berada di URL sehingga masuk log akses, pemindai email
bisa menghabiskan tautan sekali pakai sebelum manusia mengkliknya, dan pengiriman yang gagal
menghapus tautan yang sebenarnya sudah dipegang pengguna.
Sekarang: kode dikirim lebih dulu, baris database ditulis hanya setelah transport menerimanya;
kode disimpan sebagai bcrypt dan dibatasi 5 percobaan; permintaan dibatasi per-identifier dan
per-IP sehingga pesan "coba lagi dalam N detik" bisa jujur tanpa membocorkan apakah akun ada;
tidak ada padding waktu karena kedua jalur kini sama-sama satu insert + satu kirim email.
`ResetPassword.php` tinggal stub yang mengarahkan tautan lama ke formulir kode.
Migrasi: `014_password_otp.sql`.

## Selasa-Desember-8
Sebelum checkout, pelanggan memilih **Makan di tempat** atau **Bawa pulang**:
- Makan di tempat -> langsung ke `Kursi.php` (kecuali sudah memegang meja), karena pesanan butuh nomor meja.
- Bawa pulang -> langsung ke formulir konfirmasi tanpa meja sama sekali.
Pilihan itu tersimpan selama sesi dan tampil sebagai teks tetap pada **Jenis Pesanan** — bukan dropdown,
sehingga tidak bisa berubah menjadi tipe yang bertentangan dengan meja yang menempel pada pesanan.
Server juga ikut menjaga: `api/orders.php` mewajibkan reservasi aktif untuk Dine-in, dan menyimpan
`meja = NULL` untuk Takeaway meski pelanggan kebetulan punya meja.

## Rabu-Desember-3
Tiga penyesuaian alur:
- Setelah reservasi meja berhasil, halaman langsung kembali ke menu (banner meja di menu menjadi konfirmasinya).
- Tanggal lahir di profil tidak boleh melewati hari ini, dan harus tanggal yang benar-benar ada di kalender
  (`2026-02-31` sebelumnya lolos regex lalu ditolak database sebagai error 500).
- Rentang laporan penjualan: tanggal akhir tidak boleh lebih awal dari tanggal awal — pemilih tanggal
  saling membatasi, kedua panel menolak query, dan endpoint membalas 400 dengan pesan yang jelas.

Form login sekarang menerima **email atau username**, sama seperti formulir lupa password. Sebelumnya
pemulihan menerima alamat email tetapi login hanya menerima username, sehingga pengguna yang baru
memulihkan akun dengan emailnya langsung ditolak saat masuk — persis kasus yang terjadi.