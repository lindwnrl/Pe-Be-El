# Analisis OOP per Modul — Java Nina Rasa

Dokumen ini membagi analisis OOP proyek `java-ninarasa` menjadi **empat modul**: login, reservasi, pemesanan, dan pembayaran. Setiap modul dibahas dengan urutan konsep yang sama:

1. Gambaran dan kelas
2. Enkapsulasi
3. Pewarisan
4. Abstract class
5. Interface
6. Polimorfisme
7. Komposisi
8. SOLID
9. Exception
10. Ringkasan

Tujuannya agar setiap anggota tim dapat membaca bagian modulnya sendiri tanpa kehilangan konteks konsep OOP yang dipakai proyek secara keseluruhan.

## Matriks konsep antar-modul

| Konsep | Login | Reservasi | Pemesanan | Pembayaran |
|---|---|---|---|---|
| Enkapsulasi | Ya | Ya | Ya | Ya |
| Pewarisan domain | `Akun` → 3 subclass | Tidak ada | Tidak ada | `Pembayaran` → 2 subclass |
| Pewarisan exception | Ya | Ya | Ya | Ya |
| Abstract class | `Akun` | Tidak ada | Tidak ada | `Pembayaran` |
| Interface | Tidak ada | Tidak ada | Tidak ada | `GatewayPembayaran` |
| Polimorfisme | Ya | Minimal (enum) | Ya (enum + exception) | Ya (kuat) |
| Komposisi | `Akun` → `Profil` | `Reservasi` → `Meja`/`Pelanggan` | `Pesanan` → `ItemPesanan` | `Pembayaran` → `Pesanan` |
| SOLID | Sebagian | Sebagian | Sebagian | Paling lengkap |
| Exception domain | 4 kelas | 1 kelas | 2 kelas | 3 kelas |

Tidak setiap modul memakai semua konsep. Kolom “Tidak ada” tetap dibahas beserta alasannya, karena keputusan **tidak memakai** abstraksi juga bagian dari desain OOP.

# Modul 1 — Login

Paket: `ninarasa.login`

Kelas: `Akun`, `Pelanggan`, `Admin`, `Owner`, `Profil`, `Password`, `LayananLogin`, serta empat exception.

## 1.1 Gambaran dan kelas

Modul login menangani pendaftaran, autentikasi, pembuatan akun staf, dan profil. `LayananLogin` menjadi pintu masuk modul; ia menyimpan semua akun di `Map<String, Akun>` dan memberi nomor id berurutan.

```text
Akun (abstract)
├── Pelanggan   peran "pengguna", password minimal 6
├── Admin       peran "admin",    password minimal 8
└── Owner       peran "owner",    password minimal 8

Profil      data nama, no_hp, email, jenis_kelamin, tanggal_lahir
Password    utilitas hash SHA-256 + salt
LayananLogin  registry akun + aturan pendaftaran/login
```

## 1.2 Enkapsulasi

`Akun` menyimpan state di field `protected` agar subclass dapat membacanya, tetapi tidak membuka setter untuk `passwordHash`:

```java
protected int id;
protected String username;
protected String passwordHash;
protected Profil profil;
```

Password asli tidak disimpan. Constructor memanggil `Password.hash(password)`, dan verifikasi hanya lewat:

```java
public boolean cocokPassword(String password) {
    return Password.cocok(password, passwordHash);
}
```

`Profil` membungkus lima field dan hanya mengubahnya lewat `ubah()`; `setEmail()` disediakan khusus karena alur pembuatan staf mengisi email setelah akun dibuat.

`LayananLogin` menyimpan `Map<String, Akun>` sebagai `private final`. Pemanggil tidak bisa menghapus akun langsung dari map; operasi harus lewat method layanan.

`Password` adalah kelas `final` dengan constructor `private`; objeknya tidak pernah dibuat, hanya method statis yang dipakai.

## 1.3 Pewarisan

`Akun` adalah induk dari tiga peran:

```java
public abstract class Akun { ... }

public class Pelanggan extends Akun {
    @Override public String peran() { return "pengguna"; }
    @Override public int minimalPanjangPassword() { return 6; }
}
```

`Admin` dan `Owner` sama, tetapi `peran()` berbeda dan `minimalPanjangPassword()` bernilai 8. Yang diwarisi: `id`, `username`, `passwordHash`, `profil`, `cocokPassword()`, `profilLengkap()`, dan getter.

Exception juga memakai pewarisan:

```text
LoginException
├── AksesDitolakException
├── PasswordLemahException
└── UsernameTerpakaiException
```

Dengan begitu, `catch (LoginException e)` menangkap semua kesalahan login, sedangkan `catch (PasswordLemahException e)` hanya menangkap aturan password.

## 1.4 Abstract class

`Akun` abstract karena “akun tanpa peran” tidak punya arti. Constructor-nya tetap dipakai subclass lewat `super(...)`.

Dua method abstract mewakili hal yang bergantung pada peran:

```java
public abstract String peran();
public abstract int minimalPanjangPassword();
```

Sisanya konkret: hashing password, cek profil lengkap, dan getter. Ini pola template sederhana: induk mengatur state dan perilaku umum, subclass mengisi bagian yang bervariasi.

`Akun` tidak dibuat sebagai interface karena ia menyimpan state (`id`, `username`, `passwordHash`, `profil`) dan punya constructor. Interface tidak bisa menyimpan state instance.

## 1.5 Interface

Modul login **tidak memiliki interface domain**. Itu keputusan yang wajar: tidak ada beberapa implementasi alternatif untuk autentikasi, penyimpanan akun, atau hashing yang dibutuhkan saat ini.

Kontrak modul login dinyatakan oleh abstract class `Akun` dan method publik `LayananLogin`. Jika nanti akun disimpan di database dan di memori sekaligus, interface seperti `PenyimpananAkun` baru masuk akal. Membuat interface sekarang hanya menambah lapisan tanpa variasi implementasi.

## 1.6 Polimorfisme

`LayananLogin.login()` mengembalikan `Akun`, bukan tipe konkret:

```java
Akun masuk = layananLogin.login("budi", "rahasia123");
System.out.println(masuk.getUsername() + " (" + masuk.peran() + ")");
```

Objek sebenarnya bisa `Pelanggan`, `Admin`, atau `Owner`. Pemanggilan `peran()` memilih override subclass saat runtime.

Map `Map<String, Akun>` menyimpan ketiga jenis akun dalam satu koleksi. `cariAkun()` mengembalikan `Akun`, dan pemanggil hanya memakai kontrak induk.

`instanceof` dipakai untuk otorisasi, bukan untuk variasi perilaku:

```java
if (!(pelaku instanceof Owner)) {
    throw new AksesDitolakException("Hanya owner yang dapat membuat akun staf.");
}
```

## 1.7 Komposisi

`Akun` memiliki `Profil`:

```java
protected Profil profil;

protected Akun(int id, String username, String password) {
    ...
    this.profil = new Profil();
}
```

`Profil` bukan subclass `Akun`; hubungannya “has-a”. `LayananLogin` memiliki `Map<String, Akun>` dan counter `nomorAkun`, juga komposisi.

## 1.8 SOLID

**SRP.** Tanggung jawab terpisah: `Password` hanya hashing, `Profil` hanya data profil, `LayananLogin` hanya alur akun. `LayananLogin` masih memuat validasi username/password/email; untuk proyek ini masih wajar, tetapi bisa dipecah menjadi `ValidasiAkun` bila aturan bertambah.

**OCP.** Menambah peran baru bisa dilakukan dengan subclass `Akun` baru. Namun `buatStaf()` masih memakai `if ("admin".equals(peran))`; menambah peran baru mengharuskan method itu diubah. Ini titik yang belum sepenuhnya terbuka untuk ekstensi.

**LSP.** `Pelanggan`, `Admin`, dan `Owner` dapat dipakai sebagai `Akun` tanpa merusak kontrak. Subclass tidak memperketat precondition atau mengubah arti `cocokPassword()`.

**ISP.** Tidak ada interface, jadi ISP belum relevan. Tidak ada “god interface” yang memaksa implementasi method kosong.

**DIP.** `LayananLogin` bergantung pada `Map` dan kelas konkret `Password`; belum ada abstraksi penyimpanan. Untuk aplikasi in-memory ini masih dapat diterima, tetapi interface `PenyimpananAkun` akan memperkuat DIP jika data pindah ke database.

## 1.9 Exception

| Exception | Induk | Kapan muncul |
|---|---|---|
| `LoginException` | `Exception` | Owner pertama sudah ada, kredensial salah, username tidak valid, email tidak valid/sudah dipakai, profil tidak lengkap, tanggal lahir salah |
| `AksesDitolakException` | `LoginException` | Bukan `Owner` yang mencoba membuat akun staf |
| `PasswordLemahException` | `LoginException` | Password kosong, kurang dari minimal, atau lebih dari 72 byte |
| `UsernameTerpakaiException` | `LoginException` | Username sudah ada |

Contoh:

```java
public Pelanggan daftar(String username, String password) throws LoginException {
    username = rapikan(username);
    validasiUsername(username);       // LoginException
    validasiPassword(password, 6);    // PasswordLemahException
    pastikanUsernameBaru(username);   // UsernameTerpakaiException
    ...
}
```

`AksesDitolakException` dipisahkan agar pemanggil bisa membedakan “tidak punya izin” dari “password salah”. `Password.hash()` dapat melempar `IllegalStateException` bila SHA-256 tidak tersedia; itu kesalahan runtime, bukan aturan bisnis.

## 1.10 Ringkasan modul login

| Konsep | Bukti |
|---|---|
| Enkapsulasi | field `Akun`, `Profil.ubah()`, `Password` final |
| Pewarisan | `Akun` → `Pelanggan`/`Admin`/`Owner`; exception berjenjang |
| Abstract class | `Akun.peran()`, `Akun.minimalPanjangPassword()` |
| Interface | tidak ada; kontrak lewat abstract class |
| Polimorfisme | `Akun masuk = login(...)`, `peran()` |
| Komposisi | `Akun` memiliki `Profil`; layanan memiliki map akun |
| SOLID | SRP/OCP/LSP baik; DIP belum penuh; ISP tidak relevan |
| Exception | 4 kelas, checked, pesan berbahasa pengguna |

# Modul 2 — Reservasi Kursi

Paket: `ninarasa.reservasi`

Kelas: `Meja`, `DenahMeja`, `Reservasi`, `StatusReservasi`, `LayananReservasi`, `ReservasiException`.

## 2.1 Gambaran dan kelas

Modul ini mengatur meja dan reservasi aktif. `DenahMeja` menyimpan katalog meja; `LayananReservasi` menyimpan semua baris reservasi dan menegakkan aturan:

- satu meja hanya punya satu reservasi aktif;
- satu pelanggan hanya memegang satu meja;
- pindah meja melepas meja lama;
- booking ulang meja yang sama memperbarui baris yang sama;
- jumlah orang tidak boleh melebihi kapasitas.

```text
DenahMeja ──memiliki──> Meja
LayananReservasi ──memiliki──> DenahMeja
Reservasi ──memiliki──> Meja, Pelanggan
StatusReservasi: AKTIF, SELESAI
```

## 2.2 Enkapsulasi

`Meja` menyimpan `id` dan `kapasitas` sebagai `private final`; tidak ada setter. `DenahMeja` menyimpan `Map<String, Meja>` private dan hanya membuka `cari()` serta `semuaMeja()`.

`Reservasi` menjaga statusnya:

```java
public void lepas() {
    if (status == StatusReservasi.AKTIF) {
        status = StatusReservasi.SELESAI;
        dirilisPada = Instant.now();
    }
}
```

Pemanggil tidak bisa menulis `reservasi.status = SELESAI` secara langsung. Perubahan rincian juga lewat `ubah()`, bukan setter per field.

`LayananReservasi` menyembunyikan `Map<Integer, Reservasi>` dan counter id. Semua operasi lewat method `pesan()`, `lepas()`, `aktifUntuk()`, dan `aktifUntukMeja()`.

## 2.3 Pewarisan

Modul ini **tidak memiliki pewarisan domain**. `Reservasi` bukan subclass `Meja`, dan `LayananReservasi` bukan subclass `DenahMeja`; hubungannya komposisi.

Pewarisan hanya ada pada exception:

```java
public class ReservasiException extends Exception { ... }
```

Tidak ada subclass `ReservasiException` karena semua kegagalan masih bisa dijelaskan oleh satu tipe. Jika nanti perlu menangani “meja bentrok” secara khusus, subclass seperti `MejaTerpakaiException` dapat ditambahkan tanpa mengubah pemanggil yang sudah menangkap tipe induk.

## 2.4 Abstract class

Tidak ada abstract class di modul ini. `Meja`, `Reservasi`, dan `LayananReservasi` semuanya konkret karena tidak ada variasi perilaku yang perlu diisi subclass.

Membuat `AbstractMeja` atau `AbstractReservasi` hanya akan menambah lapisan tanpa perbedaan implementasi. Abstract class dipakai ketika ada state/perilaku bersama yang ingin diwarisi, bukan sebagai formalitas.

## 2.5 Interface

Tidak ada interface di modul reservasi. `LayananReservasi` adalah satu-satunya implementasi aturan reservasi; tidak ada alternatif penyimpanan atau algoritma yang perlu dikontrakkan.

Jika nanti reservasi disimpan ke database dan di memori, interface `PenyimpananReservasi` dapat ditambahkan. Sekarang, menambah interface hanya memindahkan kompleksitas tanpa manfaat.

## 2.6 Polimorfisme

Polimorfisme domain minimal karena tidak ada subclass. Yang tetap ada:

- `StatusReservasi` adalah enum; `aktif()` membandingkan status, bukan string.
- Exception dapat ditangkap sebagai `ReservasiException`.
- Method `pesan()` menerima `Pelanggan` (tipe induk akun), sehingga pelanggan dari modul login dapat dipakai tanpa modul reservasi tahu detail subclass.

Tidak ada `instanceof` di modul ini; aturan “hanya pelanggan” ditegakkan oleh tipe parameter `Pelanggan`, bukan percabangan runtime.

## 2.7 Komposisi

`LayananReservasi` memiliki `DenahMeja`:

```java
private final DenahMeja denah;

public LayananReservasi(DenahMeja denah) {
    this.denah = denah;
}
```

`Reservasi` memiliki `Meja` dan `Pelanggan`:

```java
private final Meja meja;
private final Pelanggan pelanggan;
```

Ini komposisi/agregasi yang tepat. `Reservasi` tidak mewarisi `Meja`; ia menunjuk meja yang dipesan. `LayananReservasi` tidak mewarisi `DenahMeja`; ia memakai denah untuk mencari meja.

## 2.8 SOLID

**SRP.** `Meja` hanya data meja; `DenahMeja` hanya katalog; `Reservasi` hanya satu baris reservasi; `LayananReservasi` mengatur alur. Pemisahan ini baik.

**OCP.** Aturan baru (misalnya reservasi per tanggal atau per jam) menuntut perubahan `LayananReservasi`, karena semua aturan berada di satu kelas. Untuk kebutuhan saat ini masih sederhana; jika aturan terus bertambah, kebijakan dapat dipecah menjadi kelas strategi.

**LSP.** Hanya exception yang memiliki subclass; substitusi tipe induk tetap aman.

**ISP.** Tidak ada interface, jadi tidak ada pemaksaan method yang tidak dipakai.

**DIP.** `LayananReservasi` bergantung pada kelas konkret `DenahMeja`, bukan interface. Ini trade-off yang wajar untuk katalog statis; interface `KatalogMeja` baru berguna jika denah bisa berasal dari database atau konfigurasi lain.

## 2.9 Exception

| Exception | Induk | Kapan muncul |
|---|---|---|
| `ReservasiException` | `Exception` | Login belum dilakukan, meja tidak dikenal, nama kosong, jumlah orang < 1, melebihi kapasitas, meja dipakai orang lain, tanggal tidak valid, waktu tidak valid |

Contoh:

```java
if (jumlahOrang > meja.getKapasitas()) {
    throw new ReservasiException("Jumlah orang melebihi kapasitas meja "
            + meja.getId() + " (" + meja.getKapasitas() + " kursi).");
}

if (pemegang != null && pemegang != milikSendiri) {
    throw new ReservasiException("Meja " + mejaId
            + " sedang dipakai. Silakan pilih meja lain.");
}
```

Perhatikan urutan pengecekan: konflik meja diperiksa **sebelum** melepas reservasi lama pelanggan. Jika tidak, percobaan yang gagal bisa ikut melepas meja yang sedang dipegang. Ini contoh aturan bisnis yang penting dan tidak boleh disederhanakan.

## 2.10 Ringkasan modul reservasi

| Konsep | Bukti |
|---|---|
| Enkapsulasi | field final `Meja`, `Reservasi.lepas()`, map private |
| Pewarisan | hanya `ReservasiException extends Exception` |
| Abstract class | tidak ada; tidak ada variasi subclass |
| Interface | tidak ada; satu implementasi aturan |
| Polimorfisme | enum status dan parameter `Pelanggan` |
| Komposisi | `Reservasi` memiliki `Meja`/`Pelanggan`; layanan memiliki denah |
| SOLID | SRP baik; OCP/DIP terbatas; ISP tidak relevan |
| Exception | `ReservasiException`, satu tipe untuk semua aturan |

# Modul 3 — Pemesanan

Paket: `ninarasa.pemesanan`

Kelas: `Menu`, `ItemPesanan`, `JenisPesanan`, `StatusPesanan`, `Pesanan`, `LayananPemesanan`, dua exception.

## 3.1 Gambaran dan kelas

Modul ini mengubah pilihan menu menjadi pesanan, memotong stok, dan mengubah status pesanan.

```text
Menu              id, nama, harga BigDecimal, stok
ItemPesanan       Menu + jumlah, subtotal()
Pesanan           pelanggan, jenis, meja, catatan, List<ItemPesanan>, status
LayananPemesanan  katalog menu, pembuatan pesanan, stok, penyelesaian
JenisPesanan      DINE_IN, TAKEAWAY
StatusPesanan     state machine pesanan
```

## 3.2 Enkapsulasi

`Menu` tidak membuka setter stok; perubahan hanya lewat:

```java
public void kurangiStok(int jumlah) { this.stok -= jumlah; }
public void tambahStok(int jumlah)   { this.stok += jumlah; }
public boolean tersedia()            { return stok > 0; }
```

Constructor `Menu` menolak id negatif, nama kosong, harga negatif, dan stok negatif. `ItemPesanan` menolak menu null dan jumlah < 1. `Pesanan` menolak daftar item kosong, Dine-in tanpa meja, dan Takeaway dengan meja.

`Pesanan` menyalin daftar item:

```java
this.items = List.copyOf(items);
```

Pemanggil tidak bisa menambah item setelah pesanan dibuat. Status pesanan hanya berubah lewat `ubahStatus()`, yang memeriksa transisi.

## 3.3 Pewarisan

Tidak ada pewarisan domain di modul ini. `Menu`, `ItemPesanan`, `Pesanan`, dan `LayananPemesanan` semuanya konkret dan tidak saling mewarisi; hubungannya komposisi.

Pewarisan exception:

```text
PemesananException
└── StokTidakCukupException
```

`StokTidakCukupException` adalah kasus khusus yang layak ditangkap terpisah. Exception lain (profil belum lengkap, meja belum dipilih, menu tidak tersedia, transisi status salah) tetap `PemesananException`.

## 3.4 Abstract class

Tidak ada abstract class. Tidak ada state/perilaku bersama yang perlu diwarisi antarobjek pesanan. `Pesanan` dan `ItemPesanan` memiliki peran yang jelas berbeda; memaksakan abstract class hanya akan mengaburkan model.

## 3.5 Interface

Tidak ada interface di modul pemesanan. Modul ini bergantung pada `LayananReservasi` konkret untuk mengecek meja aktif. Jika ingin memperkuat DIP, interface `PemeriksaMeja` atau `PenyimpananPesanan` dapat ditambahkan, tetapi untuk aplikasi in-memory saat ini belum perlu.

## 3.6 Polimorfisme

Polimorfisme paling terasa lewat enum:

```java
public boolean bolehBerubahKe(StatusPesanan tujuan) {
    return switch (this) {
        case MENUNGGU_PEMBAYARAN -> tujuan == DIBAYAR || tujuan == GAGAL || tujuan == DIBATALKAN;
        case DIBAYAR -> tujuan == SELESAI || tujuan == DIBATALKAN;
        case SELESAI, GAGAL, DIBATALKAN -> false;
    };
}
```

`Pesanan.ubahStatus()` tidak perlu menulis aturan transisi sendiri; ia bertanya kepada status saat ini. Ini “tell, don’t ask”: objek status yang tahu aturannya.

`instanceof` dipakai untuk otorisasi penyelesaian:

```java
if (!(pelaku instanceof Admin)) {
    throw new PemesananException("Hanya admin yang dapat menyelesaikan pesanan.");
}
```

`Menu` juga punya constructor overloading (`long` dan `BigDecimal`), tetapi itu overloading, bukan polimorfisme runtime.

## 3.7 Komposisi

`Pesanan` memiliki `List<ItemPesanan>`; `ItemPesanan` memiliki `Menu`; `LayananPemesanan` memiliki map menu dan map pesanan.

```java
public BigDecimal total() {
    BigDecimal total = BigDecimal.ZERO;
    for (ItemPesanan item : items) {
        total = total.add(item.subtotal());
    }
    return total;
}
```

Total selalu dihitung dari baris, bukan disimpan sebagai angka terpisah yang bisa menyimpang. `ItemPesanan.subtotal()` memakai harga `Menu` saat ini. Ini agregasi yang disengaja: menu adalah entitas bersama.

`LayananPemesanan` juga bergantung pada `LayananReservasi` untuk mengambil meja aktif. Hubungan ini komposisi layanan, bukan warisan.

## 3.8 SOLID

**SRP.** `Menu`, `ItemPesanan`, `Pesanan`, dan `StatusPesanan` punya tanggung jawab sempit. `LayananPemesanan` lebih lebar: katalog menu, pembuatan pesanan, pengembalian stok, dan penyelesaian pesanan. Untuk proyek ini masih terbaca, tetapi katalog bisa dipisah menjadi `KatalogMenu` jika berkembang.

**OCP.** Menambah status baru mengharuskan perubahan `StatusPesanan` dan `switch` di `bolehBerubahKe()`. Menambah jenis pesanan mengharuskan perubahan `JenisPesanan` dan validasi `Pesanan`. Ini belum sepenuhnya tertutup untuk modifikasi, tetapi state machine tetap terpusat dan mudah diaudit.

**LSP.** `StokTidakCukupException` dapat ditangkap sebagai `PemesananException`; subclass tidak mengubah kontrak.

**ISP.** Tidak ada interface; tidak ada pemaksaan method.

**DIP.** `LayananPemesanan` bergantung pada `LayananReservasi` konkret. Ini titik yang bisa diperbaiki dengan interface bila modul reservasi punya beberapa implementasi.

## 3.9 Exception

| Exception | Induk | Kapan muncul |
|---|---|---|
| `PemesananException` | `Exception` | Login belum, profil belum lengkap, jenis pesanan tidak dikenal, item kosong/tidak valid, meja belum dipilih, menu tidak tersedia, pesanan tidak ditemukan, bukan admin yang menyelesaikan, transisi status tidak sah |
| `StokTidakCukupException` | `PemesananException` | Jumlah yang diminta melebihi stok menu |
| `IllegalArgumentException` | `RuntimeException` | Constructor `Menu`, `ItemPesanan`, `Pesanan` menerima argumen yang melanggar invariant |

Contoh pembedaan stok:

```java
if (!menu.tersedia()) {
    throw new PemesananException(menu.getNama() + " sedang tidak tersedia.");
}
if (menu.getStok() < jumlah) {
    throw new StokTidakCukupException("Stok " + menu.getNama() + " tidak mencukupi.");
}
```

Validasi stok dilakukan untuk **semua** item terlebih dahulu, baru stok dikurangi. Jika satu item kurang, tidak ada stok yang terlanjur berkurang. Ini konsistensi yang dijaga oleh urutan kode, bukan oleh transaksi database.

## 3.10 Ringkasan modul pemesanan

| Konsep | Bukti |
|---|---|
| Enkapsulasi | stok lewat method, `Pesanan.ubahStatus()`, `List.copyOf` |
| Pewarisan | `PemesananException` → `StokTidakCukupException` |
| Abstract class | tidak ada; model sudah konkret dan berbeda peran |
| Interface | tidak ada; dependensi masih konkret |
| Polimorfisme | enum state machine, exception subclass, `instanceof Admin` |
| Komposisi | `Pesanan` → `ItemPesanan` → `Menu`; layanan memiliki map |
| SOLID | SRP sebagian; OCP/DIP terbatas |
| Exception | 2 exception domain + `IllegalArgumentException` |

# Modul 4 — Pembayaran

Paket: `ninarasa.pembayaran`

Kelas: `GatewayPembayaran` (interface), `MidtransSimulasi`, `Pembayaran` (abstract), `PembayaranQris`, `PembayaranGopay`, `StatusPembayaran`, `TransaksiSnap`, `NotifikasiPembayaran`, `LayananPembayaran`, tiga exception.

## 4.1 Gambaran dan kelas

Modul ini membuat percobaan pembayaran, memverifikasi notifikasi Midtrans, dan memindahkan status pesanan.

```text
GatewayPembayaran (interface)
└── MidtransSimulasi (simulasi tanpa jaringan)

Pembayaran (abstract)
├── PembayaranQris   getMetode() = "qris"
└── PembayaranGopay  getMetode() = "gopay"

StatusPembayaran   PENDING, CAPTURE, SETTLEMENT, DENY, ...
TransaksiSnap      token + redirectUrl
NotifikasiPembayaran  data webhook
LayananPembayaran  orkestrasi + verifikasi tanda tangan
```

## 4.2 Enkapsulasi

`Pembayaran` menyimpan status di field `protected`, tetapi perubahan hanya lewat `terapkanStatus()`:

```java
protected void terapkanStatus(StatusPembayaran baru, String transaksiId) {
    this.status = baru;
    ...
    if (baru.terbayar() && this.paidAt == null) {
        this.paidAt = Instant.now();
    }
}
```

`LayananPembayaran` berada di paket yang sama, sehingga dapat memanggil method `protected` ini; kelas luar tidak bisa mengganti status sembarangan.

`NotifikasiPembayaran` dan `TransaksiSnap` adalah DTO dengan field `final` dan getter saja. `grossAmount` disimpan sebagai `String` karena tanda tangan dihitung dari teks asli Midtrans, bukan dari angka yang sudah dibulatkan.

`signatureSecret` disimpan `private final` di layanan dan tidak pernah dikirim ke objek lain. `LayananPembayaran` juga menyembunyikan map `byOrderId` dan daftar percobaan.

## 4.3 Pewarisan

Pewarisan domain:

```java
public abstract class Pembayaran { ... }

public class PembayaranQris extends Pembayaran {
    @Override public String getMetode() { return "qris"; }
}

public class PembayaranGopay extends Pembayaran {
    @Override public String getMetode() { return "gopay"; }
}
```

Kedua subclass berbagi state dan method: `orderId`, `jumlah`, `status`, `token`, `redirectUrl`, `paidAt`, `catatTransaksi()`, `terapkanStatus()`, `terbayar()`, `mati()`. Perbedaannya hanya nama metode.

Pewarisan exception:

```text
PembayaranException
├── GatewayException
└── NotifikasiTidakSahException
```

`GatewayException` menandakan masalah di sisi penyedia pembayaran; `NotifikasiTidakSahException` menandakan masalah keamanan/verifikasi. Keduanya dapat ditangkap sebagai `PembayaranException`.

## 4.4 Abstract class

`Pembayaran` abstract karena tidak ada “pembayaran umum” yang bisa dibuat langsung; harus jelas metode pembayarannya. Induk menyimpan seluruh mekanisme bersama dan mendefinisikan satu method abstract:

```java
public abstract String getMetode();
```

Ini contoh abstraksi yang tepat: state dan perilaku umum berada di induk, variasi kecil di subclass. Berbeda dengan `GatewayPembayaran` yang tidak punya state, `Pembayaran` punya banyak state yang layak diwarisi.

## 4.5 Interface

`GatewayPembayaran` adalah interface inti:

```java
public interface GatewayPembayaran {
    TransaksiSnap buatTransaksi(String orderId, BigDecimal jumlah, String deskripsi)
            throws GatewayException;
}
```

`MidtransSimulasi implements GatewayPembayaran` dan bisa disetel gagal untuk pengujian. `LayananPembayaran` hanya tahu interface ini, bukan kelas konkretnya:

```java
public LayananPembayaran(GatewayPembayaran gateway,
                         LayananPemesanan layananPemesanan,
                         String signatureSecret) {
    this.gateway = gateway;
    ...
}
```

Interface ini sempit (satu method), sehingga memenuhi interface segregation: implementasi tidak dipaksa menulis `refund`, `cekStatus`, atau method lain yang tidak dipakai.

Interface lain ada di kode uji:

```java
@FunctionalInterface
interface Aksi {
    void jalankan() throws Exception;
}
```

Ini memungkinkan `harusGagal()` menerima lambda untuk skenario yang harus melempar exception.

## 4.6 Polimorfisme

Ada tiga bentuk:

**Gateway.** `LayananPembayaran` memanggil `gateway.buatTransaksi(...)`; implementasinya bisa `MidtransSimulasi` atau gateway lain tanpa mengubah layanan.

**Pembayaran.** Variabel bertipe `Pembayaran` bisa berisi `PembayaranQris` atau `PembayaranGopay`; `getMetode()` memilih override yang tepat.

**Exception.** `GatewayException` dan `NotifikasiTidakSahException` dapat ditangkap sebagai `PembayaranException`, atau secara spesifik.

`StatusPembayaran` juga berperilaku:

```java
public boolean terbayar() {
    return this == CAPTURE || this == SETTLEMENT;
}

public boolean mati() {
    return this == DENY || this == CANCEL || this == EXPIRE || this == FAILURE;
}
```

`LayananPembayaran` memakai `terbayar()` dan `mati()` untuk menghitung status pesanan dari semua percobaan. Logika “apa arti status ini” berada di enum, bukan tersebar di layanan.

## 4.7 Komposisi

`LayananPembayaran` memiliki gateway dan layanan pemesanan:

```java
private final GatewayPembayaran gateway;
private final LayananPemesanan layananPemesanan;
```

`Pembayaran` memiliki `Pesanan`:

```java
protected final Pesanan pesanan;
protected final BigDecimal jumlah;
```

`Pembayaran` tidak mewarisi `Pesanan`; ia menunjuk pesanan yang dibayar. `LayananPembayaran` tidak mewarisi gateway; ia memakai gateway. Ini dependency injection lewat constructor, bukan warisan.

## 4.8 SOLID

**SRP.** `GatewayPembayaran` hanya kontrak transaksi; `MidtransSimulasi` hanya implementasi simulasi; `Pembayaran` hanya satu percobaan; `LayananPembayaran` mengorkestrasi. `LayananPembayaran` masih menangani verifikasi tanda tangan dan rekomputasi status; keduanya bisa dipecah bila modul membesar.

**OCP.** Gateway baru cukup implementasi interface. Metode pembayaran baru cukup subclass `Pembayaran`. Namun `mulaiPembayaran()` masih memakai `if/else` string metode; menambah metode baru mengharuskan perubahan method itu. Factory map dapat menghilangkan percabangan tersebut.

**LSP.** `PembayaranQris` dan `PembayaranGopay` dapat menggantikan `Pembayaran`; `MidtransSimulasi` dapat menggantikan `GatewayPembayaran`. Subclass tidak mengubah kontrak.

**ISP.** Interface gateway hanya satu method. Tidak ada implementasi yang dipaksa menyediakan operasi yang tidak dipakai.

**DIP.** Ini modul dengan DIP paling jelas: `LayananPembayaran` bergantung pada `GatewayPembayaran`, dan `Main` menyuntikkan `MidtransSimulasi`. Namun `LayananPembayaran` masih bergantung pada `LayananPemesanan` konkret; interface akan membuat lapisan ini lebih longgar.

## 4.9 Exception

| Exception | Induk | Kapan muncul |
|---|---|---|
| `PembayaranException` | `Exception` | Pesanan tidak ditemukan/tidak menunggu bayar, metode tidak dikenal, transaksi tidak ditemukan, nominal tidak cocok/tidak valid/kosong, status transaksi tidak dikenal |
| `GatewayException` | `PembayaranException` | Gateway gagal dihubungi, order_id kosong, nominal tidak valid (dari `MidtransSimulasi`) |
| `NotifikasiTidakSahException` | `PembayaranException` | Notifikasi kosong atau tanda tangan SHA-512 tidak cocok |
| `IllegalStateException` | `RuntimeException` | Algoritma SHA-512 tidak tersedia |

Contoh verifikasi:

```java
private void periksaTandaTangan(NotifikasiPembayaran notif)
        throws NotifikasiTidakSahException {
    if (notif == null) {
        throw new NotifikasiTidakSahException("Notifikasi kosong.");
    }

    String dihitung = tandaTangan(notif.getOrderId(), notif.getStatusCode(),
            notif.getGrossAmount(), signatureSecret);
    ...
    if (!cocok) {
        throw new NotifikasiTidakSahException("Tanda tangan tidak valid.");
    }
}
```

`GatewayException` dibungkus di `mulaiPembayaran()`:

```java
try {
    transaksi = gateway.buatTransaksi(...);
} catch (GatewayException e) {
    throw new PembayaranException("Pembayaran gagal disiapkan: " + e.getMessage());
}
```

Dengan begitu pemanggil cukup menangani `PembayaranException`, sementara detail gateway tetap tercatat di log/exception asal. `NotifikasiTidakSahException` tetap bisa ditangkap terpisah karena kegagalan keamanan perlu perlakuan khusus.

## 4.10 Ringkasan modul pembayaran

| Konsep | Bukti |
|---|---|
| Enkapsulasi | status lewat `terapkanStatus()`, DTO final, secret private |
| Pewarisan | `Pembayaran` → `Qris`/`Gopay`; exception berjenjang |
| Abstract class | `Pembayaran.getMetode()` |
| Interface | `GatewayPembayaran` + `Aksi` di kode uji |
| Polimorfisme | gateway, subclass pembayaran, enum status |
| Komposisi | layanan memiliki gateway; `Pembayaran` memiliki `Pesanan` |
| SOLID | SRP/OCP/LSP/ISP/DIP paling lengkap; OCP dan DIP masih bisa diperkuat |
| Exception | 3 exception domain + `IllegalStateException` |

# Perbandingan antar-modul

| Aspek | Login | Reservasi | Pemesanan | Pembayaran |
|---|---|---|---|---|
| Kelas dengan state paling banyak | `Akun` | `Reservasi` | `Pesanan` | `Pembayaran` |
| Menggunakan abstract class | Ya | Tidak | Tidak | Ya |
| Menggunakan interface | Tidak | Tidak | Tidak | Ya |
| Menggunakan `instanceof` | Ya (`Owner`) | Tidak | Ya (`Admin`) | Tidak |
| Exception domain | 4 | 1 | 2 | 3 |
| Bagian SOLID terkuat | LSP | SRP | Enkapsulasi | DIP/ISP |
| Bagian SOLID terlemah | DIP | OCP | DIP | OCP |

## Kesimpulan

Keempat modul tidak memaksakan semua konsep OOP. Pola yang muncul:

- **Login** memakai abstract class dan pewarisan karena ada tiga peran dengan state bersama.
- **Reservasi** memakai komposisi dan exception; abstract class/interface tidak diperlukan karena tidak ada variasi implementasi.
- **Pemesanan** memakai enkapsulasi kuat, enum state machine, dan exception berjenjang; pewarisan domain tidak diperlukan.
- **Pembayaran** memakai hampir semua konsep: abstract class, interface, pewarisan, polimorfisme, dependency injection, dan exception berjenjang.

Ini justru menunjukkan pemahaman OOP: abstraksi dipakai ketika ada variasi dan state bersama, bukan sekadar agar setiap modul terlihat “menggunakan abstract class” atau “menggunakan interface”.