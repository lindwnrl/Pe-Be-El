# Nina Rasa — OOP Java (4 Modul)

Versi Java dari proyek Nina Rasa, ditulis murni dengan **JDK** (tanpa framework,
tanpa database, tanpa jaringan). Gaya kode mengikuti `Jobsheet10`: kelas
abstrak, subclass dengan `@Override`, interface, `protected` field, dan program
`Main` yang mencetak hasil dengan `System.out.println`.

Isinya empat modul yang sama seperti aplikasi PHP-nya:

| Modul | Paket | Isi |
|---|---|---|
| Login | `ninarasa.login` | akun, peran, password, profil |
| Reservasi kursi | `ninarasa.reservasi` | meja, reservasi aktif, pindah meja |
| Pemesanan | `ninarasa.pemesanan` | menu, keranjang barang, stok, status pesanan |
| Pembayaran | `ninarasa.pembayaran` | percobaan bayar, gateway Midtrans, webhook |

## Menjalankan

Butuh **JDK 17+** (diuji dengan JDK 27).

```powershell
# Windows / PowerShell
.\run.ps1          # demo empat modul
.\run.ps1 -Test    # 83 pemeriksaan, keluar kode 1 bila gagal
```

```bash
# Linux / macOS / Git Bash
./run.sh           # demo
./run.sh test      # uji
```

Hasil kompilasi masuk ke `out/` (diabaikan git).

### VS Code

1. Install **Extension Pack for Java** (Microsoft).
2. `File → Open Folder…` lalu pilih folder **`java-ninarasa`** — bukan folder induk
   `Pe Be El`, dan bukan file `Main.java` saja.
3. Tunggu sampai status bar Java siap, buka `src/ninarasa/Main.java`, lalu tekan
   tombol **▷ Run** di atas `main`.
4. Jika masih muncul `Unresolved compilation problems`, jalankan
   `Ctrl+Shift+P` → **Java: Clean Java Language Server Workspace** →
   **Restart and delete**, lalu ulangi.

Folder `.vscode/settings.json` sudah menandai `src` dan `test` sebagai source
root, sehingga tombol Run dapat mengompilasi seluruh paket. Butuh JDK 17+ yang
sudah dipilih di VS Code; cek indikator versi Java di kanan bawah.

## Struktur

```
java-ninarasa/
├─ src/ninarasa/
│  ├─ Main.java                       demo berurutan untuk keempat modul
│  ├─ login/
│  │  ├─ Akun.java                    kelas abstrak: peran + verifikasi password
│  │  ├─ Pelanggan.java               pengguna — password minimal 6
│  │  ├─ Admin.java                   admin — password minimal 8
│  │  ├─ Owner.java                   owner — pembuat akun staf
│  │  ├─ Profil.java                  nama, no_hp, email, jenis_kelamin, tanggal_lahir
│  │  ├─ Password.java                hash SHA-256 + salt
│  │  └─ LayananLogin.java            daftar, login, buat staf, lengkapi profil
│  ├─ reservasi/
│  │  ├─ Meja.java                    kelas abstrak: id + kapasitas
│  │  ├─ MejaReguler.java             subclass: minimal 1 orang
│  │  ├─ MejaVIP.java                 subclass: minimal 4 orang
│  │  ├─ KatalogMeja.java             interface katalog meja
│  │  ├─ DenahMeja.java               MO1..MO9 reguler, MO10 VIP
│  │  ├─ PemeriksaMeja.java           interface sempit untuk modul pemesanan
│  │  ├─ Reservasi.java               satu baris reservasi
│  │  ├─ StatusReservasi.java         AKTIF / SELESAI
│  │  └─ LayananReservasi.java        pesan, pindah, lepas
│  ├─ pemesanan/
│  │  ├─ Menu.java                    harga + stok
│  │  ├─ ItemPesanan.java             menu × jumlah
│  │  ├─ KatalogMenu.java             katalog menu (SRP)
│  │  ├─ JenisPesanan.java            enum + factory Dine-in/Takeaway
│  │  ├─ StatusPesanan.java           mesin status pesanan
│  │  ├─ Pesanan.java                 kelas abstrak: data + total
│  │  ├─ PesananDineIn.java           subclass: wajib meja
│  │  ├─ PesananTakeaway.java         subclass: tanpa meja
│  │  └─ LayananPemesanan.java        buat pesanan, potong stok, selesaikan
│  ├─ pembayaran/
│  │  ├─ Pembayaran.java              kelas abstrak percobaan bayar
│  │  ├─ PembayaranQris.java          subclass: qris
│  │  ├─ PembayaranGopay.java         subclass: gopay
│  │  ├─ StatusPembayaran.java        mapping status Midtrans
│  │  ├─ GatewayPembayaran.java       interface ke Midtrans
│  │  ├─ MidtransSimulasi.java        implementasi tiruan gateway
│  │  ├─ NotifikasiPembayaran.java    data webhook
│  │  ├─ TransaksiSnap.java           token + redirect_url
│  │  └─ LayananPembayaran.java       mulai bayar, terima notifikasi
│  └─ util/Rupiah.java                format "Rp 45.000"
└─ test/ninarasa/UjiNinaRasa.java     83 pemeriksaan tanpa JUnit
```

## OOP yang dipakai

| Konsep | Di mana |
|---|---|
| **Abstraksi** | `Akun` (`peran()`, `minimalPanjangPassword()`), `Pembayaran` (`getMetode()`), `Meja` (`kategori()`, `minimalOrang()`), `Pesanan` (subclass Dine-in/Takeaway) |
| **Pewarisan** | `Pelanggan`/`Admin`/`Owner` extends `Akun`; `PembayaranQris`/`PembayaranGopay` extends `Pembayaran`; `MejaReguler`/`MejaVIP` extends `Meja`; `PesananDineIn`/`PesananTakeaway` extends `Pesanan` |
| **Polimorfisme** | `Akun masuk = layanan.login(...)`; `Meja meja = denah.cari(...)`; `Pesanan pesanan = jenis.buat(...)`; `getMetode()`, `kategori()`, `minimalOrang()` memilih override subclass |
| **Interface** | `GatewayPembayaran` → `MidtransSimulasi`; `KatalogMeja` → `DenahMeja`; `PemeriksaMeja` → `LayananReservasi`; layanan bergantung pada antarmuka |
| **Enkapsulasi** | field `private`/`protected`; perubahan status hanya lewat method yang memeriksa aturan |
| **Exception berjenjang** | `LoginException` → `AksesDitolakException`, `UsernameTerpakaiException`, `PasswordLemahException`; `PemesananException` → `StokTidakCukupException`; `PembayaranException` → `GatewayException`, `NotifikasiTidakSahException` |

## Aturan yang dicerminkan dari aplikasi PHP

**Login**
- Username 3–50 karakter, hanya `A-Z a-z 0-9 . _ -`.
- Password pelanggan minimal 6, staf minimal 8, maksimal 72 byte.
- Owner pertama dibuat di luar alur (di PHP: INSERT SQL).
- Hanya owner yang bisa membuat akun staf (admin/owner).
- Login bisa memakai username atau email.
- Profil wajib lengkap (5 kolom) sebelum bisa memesan.

**Reservasi kursi**
- Satu meja hanya punya satu reservasi AKTIF; satu pelanggan hanya memegang satu meja.
- Pindah meja melepas meja lama.
- Booking ulang meja yang sama memperbarui baris yang sama.
- Meja VIP (MO10) minimal 4 orang; meja reguler minimal 1 orang.
- Jumlah orang tidak boleh melebihi kapasitas meja.
- Takeaway melepas meja yang dipegang (setelah pesanan berhasil dibuat).

**Pemesanan**
- Dine-in wajib punya reservasi aktif; meja diambil dari reservasi, bukan dari input.
- Takeaway tidak membawa meja.
- Stok divalidasi semua dulu, baru dikurangi; kalau satu kurang, tidak ada yang berubah.
- Status `MENUNGGU_PEMBAYARAN` → `DIBAYAR` → `SELESAI`; bisa `GAGAL`/`DIBATALKAN`.
- Hanya admin yang bisa menyelesaikan pesanan; owner ditolak (sama dengan API PHP).

**Pembayaran**
- Satu pesanan bisa punya beberapa percobaan; tiap percobaan punya `order_id` unik.
- Tanda tangan notifikasi: `SHA-512(order_id + status_code + gross_amount + secret)`, dibandingkan waktu-konstan.
- Notifikasi ganda idempoten.
- Status pesanan dihitung ulang dari **semua** percobaan; percobaan lama expire tidak membatalkan pesanan yang percobaan barunya masih pending.
- Semua percobaan mati → `GAGAL` dan stok dikembalikan **sekali** saja.
- Refund → `DIBATALKAN`.
- Gateway mati → `PembayaranException`, pesanan tetap menunggu.

## Catatan perbedaan dengan PHP

- Tidak memakai PostgreSQL; semua data hidup di memori (`Map`, `List`).
- Reservasi Java masih satu reservasi aktif per meja; aplikasi PHP sudah memakai ketersediaan per tanggal.
- Meja VIP (MO10) adalah tambahan versi Java untuk demonstrasi pewarisan; PHP belum punya kategori VIP.
- Password memakai SHA-256 + salt (Java murni), bukan bcrypt pgcrypto.
- Midtrans adalah simulasi (`MidtransSimulasi`), bukan HTTP sungguhan; tidak ada token asli.
- Tidak ada sesi/HTTP; "login" mengembalikan objek `Akun`.
- Kode dibuat terpisah di `java-ninarasa/` supaya tidak mengganggu aplikasi PHP di root repositori.
