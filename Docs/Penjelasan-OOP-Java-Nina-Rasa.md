# Analisis OOP pada Proyek Java Nina Rasa

Dokumen ini menjelaskan penerapan **Object-Oriented Programming (OOP)** pada proyek `java-ninarasa`: pewarisan, abstract class, interface, polimorfisme, enkapsulasi, komposisi, exception, enum, serta sejauh mana prinsip **SOLID** diterapkan.

Proyek ini adalah versi Java murni dari aplikasi Nina Rasa dan terdiri atas empat modul: login, reservasi kursi, pemesanan, dan pembayaran. Seluruh data disimpan di memori; tidak ada database, HTTP, atau framework. Program utama ada di `src/ninarasa/Main.java`, dan pemeriksaan perilaku ada di `test/ninarasa/UjiNinaRasa.java` (83 pemeriksaan).

## Peta kelas

```text
ninarasa.login
  Akun (abstract)
  ├── Pelanggan     peran() = "pengguna", password minimal 6
  ├── Admin         peran() = "admin",    password minimal 8
  └── Owner         peran() = "owner",    password minimal 8
  Profil            data profil pelanggan/staf
  Password          utilitas hash SHA-256 + salt
  LayananLogin      pendaftaran, login, pembuatan staf, profil
  exception/
    LoginException
    ├── AksesDitolakException
    ├── PasswordLemahException
    └── UsernameTerpakaiException

ninarasa.reservasi
  Meja (abstract)
  ├── MejaReguler   minimal 1 orang
  └── MejaVIP       minimal 4 orang
  KatalogMeja (interface)
  └── DenahMeja
  PemeriksaMeja (interface)
  └── LayananReservasi
  Reservasi, StatusReservasi
  exception/ReservasiException

ninarasa.pemesanan
  Menu, ItemPesanan, KatalogMenu
  Pesanan (abstract)
  ├── PesananDineIn    wajib meja
  └── PesananTakeaway  tanpa meja
  JenisPesanan (enum + factory), StatusPesanan
  LayananPemesanan  pesanan, stok, penyelesaian
  exception/
    PemesananException
    └── StokTidakCukupException

ninarasa.pembayaran
  GatewayPembayaran (interface)
  └── MidtransSimulasi
  Pembayaran (abstract)
  ├── PembayaranQris
  └── PembayaranGopay
  StatusPembayaran, TransaksiSnap, NotifikasiPembayaran
  LayananPembayaran
  exception/
    PembayaranException
    ├── GatewayException
    └── NotifikasiTidakSahException

ninarasa.util.Rupiah  format rupiah
```

## 1. Enkapsulasi

Enkapsulasi berarti data disimpan di dalam objek dan hanya dapat diubah melalui method yang menjaga aturan. Proyek ini menerapkannya di beberapa tingkat.

**Field tidak dibuka langsung.**

```java
public abstract class Akun {
    protected int id;
    protected String username;
    protected String passwordHash;
    protected Profil profil;
```

`passwordHash` tidak pernah punya setter. Password asli tidak disimpan; constructor memanggil `Password.hash(password)` dan verifikasi dilakukan oleh `cocokPassword()`.

**Validasi berada di constructor.**

```java
public Menu(int id, String nama, BigDecimal harga, int stok) {
    if (id <= 0) {
        throw new IllegalArgumentException("Id menu harus positif.");
    }
    if (nama == null || nama.isBlank()) {
        throw new IllegalArgumentException("Nama menu wajib diisi.");
    }
    if (harga == null || harga.signum() < 0) {
        throw new IllegalArgumentException("Harga menu tidak boleh negatif.");
    }
    if (stok < 0) {
        throw new IllegalArgumentException("Stok menu tidak boleh negatif.");
    }
```

Objek `Menu` yang berhasil dibuat selalu valid. Aturan yang sama ada di `Pesanan` (Dine-in wajib meja, Takeaway tidak boleh meja, minimal satu item) dan `ItemPesanan` (jumlah minimal 1).

**Perubahan state melewati method yang memeriksa aturan.**

`Pesanan.status` bersifat `private`. Perubahan hanya lewat `ubahStatus()`:

```java
public void ubahStatus(StatusPesanan baru) throws PemesananException {
    if (!status.bolehBerubahKe(baru)) {
        throw new PemesananException(...);
    }
    this.status = baru;
}
```

Status tidak bisa “dilompati”, misalnya dari `MENUNGGU_PEMBAYARAN` langsung ke `SELESAI`, karena `StatusPesanan.bolehBerubahKe()` mendefinisikan transisi yang sah.

**Koleksi dikembalikan sebagai salinan.**

```java
this.items = List.copyOf(items);

public List<ItemPesanan> getItems() {
    return items;
}
```

Pemanggil tidak bisa menambah atau menghapus item dari luar; daftar item hanya bisa ditentukan saat `Pesanan` dibuat.

**Stok tidak punya setter publik.** `Menu` menyediakan `kurangiStok()` dan `tambahStok()`; pemanggil tidak bisa menulis `menu.stok = -5`. `tersedia()` menjadi satu-satunya cara membaca apakah menu bisa dipesan.

**Utilitas tanpa instance.** `Password` dan `Rupiah` adalah `final` dengan constructor `private`. Keduanya hanya berisi method statis, sehingga tidak masuk akal untuk dibuat sebagai objek.

Catatan kecil: field `Profil` memakai `protected`, padahal `Profil` tidak punya subclass. Secara desain bisa dibuat `private`; `protected` di sini mengikuti gaya Jobsheet10 dan tidak menimbulkan bug karena akses tetap melalui method.

## 2. Pewarisan (Inheritance)

Pewarisan dipakai ketika ada hubungan **is-a** yang nyata dan subclass berbagi state/perilaku induk.

### Hierarki akun

```java
public abstract class Akun { ... }

public class Pelanggan extends Akun {
    @Override public String peran() { return "pengguna"; }
    @Override public int minimalPanjangPassword() { return 6; }
}

public class Admin extends Akun {
    @Override public String peran() { return "admin"; }
    @Override public int minimalPanjangPassword() { return 8; }
}

public class Owner extends Akun {
    @Override public String peran() { return "owner"; }
    @Override public int minimalPanjangPassword() { return 8; }
}
```

Yang diwarisi:

- `id`, `username`, `passwordHash`, `profil`
- constructor `Akun(int, String, String)`
- `cocokPassword()`, `profilLengkap()`, `getId()`, `getUsername()`, `getProfil()`

Yang wajib di-override:

- `peran()` — identitas peran
- `minimalPanjangPassword()` — aturan password berbeda per peran

Keuntungannya: `LayananLogin` tidak perlu menulis tiga versi `cocokPassword()`. Perbedaan antarperan cukup dinyatakan sebagai override.

### Hierarki pembayaran

```java
public abstract class Pembayaran {
    ...
    public abstract String getMetode();
}

public class PembayaranQris extends Pembayaran {
    @Override public String getMetode() { return "qris"; }
}

public class PembayaranGopay extends Pembayaran {
    @Override public String getMetode() { return "gopay"; }
}
```

Kedua subclass berbagi seluruh mekanisme: `orderId`, `jumlah`, `status`, `token`, `redirectUrl`, `paidAt`, `catatTransaksi()`, `terapkanStatus()`, `terbayar()`, `mati()`. Yang berbeda hanya nama metode.

### Hierarki meja

```java
public abstract class Meja { ... }
public class MejaReguler extends Meja { minimalOrang() = 1 }
public class MejaVIP     extends Meja { minimalOrang() = 4 }
```

`Meja` menyimpan id dan kapasitas; subclass mengisi kategori dan minimal orang. MO10 adalah `MejaVIP`, sisanya `MejaReguler`.

### Hierarki pesanan

```java
public abstract class Pesanan {
    public abstract boolean memakaiMeja();
}
public class PesananDineIn   extends Pesanan { memakaiMeja() = true }
public class PesananTakeaway extends Pesanan { memakaiMeja() = false }
```

State umum (id, pelanggan, item, total, status) diwarisi; aturan meja diisi subclass. `JenisPesanan` menjadi factory untuk memilih subclass.

### Hierarki exception

```text
LoginException
├── AksesDitolakException
├── PasswordLemahException
└── UsernameTerpakaiException

PemesananException
└── StokTidakCukupException

PembayaranException
├── GatewayException
└── NotifikasiTidakSahException
```

Ini juga pewarisan. Tujuannya bukan berbagi data, melainkan **taksonomi kesalahan**: pemanggil bisa menangkap `LoginException` untuk semua kesalahan login, atau `PasswordLemahException` bila hanya peduli aturan password. `StokTidakCukupException` adalah kasus khusus `PemesananException`, sehingga kode yang menangkap tipe induk tetap menangani stok habis.

### Prinsip substitusi Liskov

Subclass harus bisa menggantikan induk tanpa merusak perilaku. Di proyek ini:

- `Akun` dipegang oleh map `Map<String, Akun>`; isinya boleh `Pelanggan`, `Admin`, atau `Owner`.
- Pemanggil hanya memakai kontrak `Akun`: `getUsername()`, `peran()`, `cocokPassword()`, `profilLengkap()`.
- `Pembayaran` dipegang oleh `List<Pembayaran>`; `getMetode()`, `terbayar()`, `mati()` tetap bermakna untuk semua subclass.
- `Meja` dipegang oleh katalog; `MejaReguler` dan `MejaVIP` tetap memenuhi `kategori()` dan `minimalOrang()`.
- `Pesanan` dipegang oleh layanan/pembayaran; `PesananDineIn` dan `PesananTakeaway` tetap memenuhi `memakaiMeja()`, `total()`, dan `ubahStatus()`.
- Subclass tidak memperketat precondition constructor atau mengubah arti method induk.

## 3. Abstract Class

Ada empat abstract class: `Akun`, `Pembayaran`, `Meja`, dan `Pesanan`. Dua yang pertama dibahas di sini; `Meja` dan `Pesanan` mengikuti pola yang sama dan dijelaskan pada dokumen per modul.

### Mengapa `Akun` abstract?

`Akun` tidak boleh dibuat langsung karena “akun” tanpa peran tidak punya arti di aplikasi. Yang boleh dibuat hanya `Pelanggan`, `Admin`, atau `Owner`. Dengan `abstract`, compiler mencegah `new Akun(...)`.

`Akun` menyimpan **state bersama** (id, username, hash, profil) dan **perilaku konkret** (hashing dicek lewat `cocokPassword`, profil lengkap, getter). Yang tidak bisa ditentukan di induk adalah dua hal yang bergantung pada peran:

```java
public abstract String peran();
public abstract int minimalPanjangPassword();
```

Ini pola **template**: induk mengatur kerangka, subclass mengisi bagian yang bervariasi.

### Mengapa `Pembayaran` abstract?

`Pembayaran` menyimpan data yang sama untuk semua percobaan bayar dan method konkret untuk menerapkan status. Namun nama metode (`qris`, `gopay`) hanya diketahui subclass:

```java
public abstract String getMetode();
```

Membuat `new Pembayaran(...)` langsung tidak masuk akal karena tidak ada metode pembayaran yang bisa disebut.

### Abstract class vs interface

| Aspek | Abstract class | Interface |
|---|---|---|
| State instance | Boleh (`id`, `passwordHash`, `status`) | Tidak boleh |
| Constructor | Boleh | Tidak ada |
| Method konkret | Boleh | Boleh (`default`), tetapi di proyek ini tidak dipakai |
| Pewarisan | Satu induk | Bisa banyak |
| Kapan dipakai | Ada state/perilaku bersama dan hubungan is-a | Hanya kontrak perilaku, tanpa state |
| Contoh di proyek | `Akun`, `Pembayaran` | `GatewayPembayaran` |

`Akun` cocok menjadi abstract class karena butuh constructor, field, dan method bersama. `GatewayPembayaran` cocok menjadi interface karena hanya mendefinisikan satu kemampuan yang bisa dimiliki implementasi apa pun, tanpa state yang perlu diwarisi.

## 4. Interface

Hanya ada satu interface domain, yaitu `GatewayPembayaran`:

```java
public interface GatewayPembayaran {
    TransaksiSnap buatTransaksi(String orderId, BigDecimal jumlah, String deskripsi)
            throws GatewayException;
}
```

Implementasinya:

```java
public class MidtransSimulasi implements GatewayPembayaran {
    @Override
    public TransaksiSnap buatTransaksi(...) throws GatewayException {
        if (paksaGagal) {
            throw new GatewayException("Midtrans tidak dapat dihubungi (simulasi).");
        }
        ...
    }
}
```

Manfaat interface di sini:

1. **Batas modul.** `LayananPembayaran` tidak tahu apakah gateway memakai HTTP, library, atau simulasi. Ia hanya tahu ada method `buatTransaksi`.
2. **Dependency injection.** `LayananPembayaran` menerima `GatewayPembayaran` lewat constructor; implementasi bisa diganti tanpa mengubah layanan.
3. **Pengujian.** `MidtransSimulasi` bisa disetel `setPaksaGagal(true)` untuk menguji jalur gagal tanpa jaringan.
4. **Kontrak yang sempit.** Interface hanya punya satu method; pemakai tidak dipaksa mengimplementasikan method yang tidak relevan.

Interface kedua ada di kode uji, bukan domain:

```java
@FunctionalInterface
interface Aksi {
    void jalankan() throws Exception;
}
```

Interface ini memungkinkan `harusGagal(...)` menerima blok kode sebagai lambda. Ini contoh interface fungsional murni: satu method, tanpa state.

**Mengapa tidak semua kelas dibuat interface?** Interface yang tidak menambah kemampuan nyata hanya menambah lapisan. `Meja`, `Menu`, `Profil` adalah data dengan perilaku sederhana; membuat `IMeja`, `IMenu`, dan sebagainya justru melanggar semangat “interface segregation” karena memecah kontrak tanpa manfaat.

## 5. Polimorfisme

Polimorfisme berarti satu tipe referensi dapat menunjuk banyak bentuk objek, dan method yang dipanggil mengikuti objek sebenarnya.

### Referensi induk, objek subclass

```java
Akun masuk = layananLogin.login("budi", "rahasia123");
System.out.println(masuk.getUsername() + " (" + masuk.peran() + ")");
```

`login()` mengembalikan `Akun`, tetapi objeknya bisa `Pelanggan`, `Admin`, atau `Owner`. Pemanggilan `peran()` memilih implementasi subclass saat runtime (dynamic dispatch).

### Koleksi heterogen

```java
private final Map<String, Akun> semuaAkun = new LinkedHashMap<>();
```

Satu map menyimpan semua jenis akun. `cariAkun()` mengembalikan `Akun`; pemanggil tidak perlu tahu kelas konkretnya. Saat reset password atau login, method `cocokPassword()` yang dipanggil adalah method yang diwarisi, bukan salinan per kelas.

### Polymorphism pada pembayaran

```java
Pembayaran pembayaran;
if ("qris".equalsIgnoreCase(metode)) {
    pembayaran = new PembayaranQris(...);
} else if ("gopay".equalsIgnoreCase(metode)) {
    pembayaran = new PembayaranGopay(...);
}
...
pembayaran.catatTransaksi(transaksi);
```

Variabel bertipe `Pembayaran`, objeknya subclass. `catatTransaksi()` adalah method konkret induk; `getMetode()` akan memanggil override subclass.

### `instanceof` untuk otorisasi

```java
if (!(pelaku instanceof Owner)) {
    throw new AksesDitolakException("Hanya owner yang dapat membuat akun staf.");
}
```

Di sini polimorfisme tidak dipakai untuk mengganti percabangan peran, karena aturannya memang **siapa pelakunya**. `instanceof` tepat ketika yang diperiksa adalah kapabilitas/identitas objek, bukan variasi perilaku. Contoh lain:

```java
if (!(pelaku instanceof Admin)) {
    throw new PemesananException("Hanya admin yang dapat menyelesaikan pesanan.");
}
```

Namun perlu dicatat: `instanceof` yang tersebar bisa menjadi tanda bahwa aturan akses sebaiknya dipusatkan (misalnya method `bolehMembuatStaf()` pada `Akun`). Saat ini aturan tersebut masih tersebar di `LayananLogin` dan `LayananPemesanan`.

### Enum juga berpolimorfisme internal

`StatusPesanan` dan `StatusPembayaran` adalah enum dengan field dan method. `switch` pada enum tetap type-safe; setiap konstanta boleh punya perilaku berbeda melalui method seperti `terbayar()`, `mati()`, dan `bolehBerubahKe()`.

## 6. Komposisi dan Agregasi

Proyek ini lebih banyak memakai komposisi daripada pewarisan dalam membangun objek.

| Objek | Terdiri atas / memakai | Jenis hubungan |
|---|---|---|
| `Reservasi` | `Meja`, `Pelanggan` | agregasi (objek yang sudah ada) |
| `Pesanan` | `List<ItemPesanan>` | komposisi (salinan daftar) |
| `ItemPesanan` | `Menu` | agregasi (menu dipakai bersama) |
| `LayananReservasi` | `DenahMeja` | komposisi |
| `LayananPembayaran` | `GatewayPembayaran`, `LayananPemesanan` | dependency injection |
| `Pembayaran` | `Pesanan` | agregasi |
| `DenahMeja` | `Map<String, Meja>` | komposisi |

Contoh:

```java
public Reservasi(int id, Meja meja, Pelanggan pelanggan, ...) {
    this.meja = meja;
    this.pelanggan = pelanggan;
    ...
}
```

`Reservasi` tidak mewarisi `Meja` atau `Pelanggan`; ia **memiliki** keduanya. Ini menghindari hierarki warisan yang salah, misalnya `Reservasi extends Meja` yang tidak masuk akal.

`Pesanan` menerima `List<ItemPesanan>`, lalu menyimpan `List.copyOf(items)`. `ItemPesanan` menyimpan referensi `Menu`, sehingga perubahan stok pada `Menu` terlihat oleh semua item yang memakainya. Ini agregasi yang disengaja: menu adalah entitas bersama, bukan salinan per pesanan.

## 7. Prinsip SOLID

### S — Single Responsibility Principle

Satu kelas sebaiknya punya satu alasan untuk berubah.

| Kelas | Tanggung jawab |
|---|---|
| `Password` | hash dan verifikasi password |
| `Rupiah` | format angka rupiah |
| `Menu` | data menu + stok |
| `Pesanan` | data pesanan + total + transisi status |
| `StatusPesanan` | aturan transisi status |
| `Profil` | data profil |
| `DenahMeja` | katalog meja |
| `NotifikasiPembayaran`, `TransaksiSnap` | membawa data (DTO) |
| `LayananLogin` | orkestrasi akun/login |
| `LayananReservasi` | orkestrasi meja/reservasi |
| `LayananPemesanan` | orkestrasi pesanan/stok |
| `LayananPembayaran` | orkestrasi pembayaran/notifikasi |

Pemisahan terlihat dari struktur paket: model, layanan, exception, dan utilitas tidak dicampur.

`LayananPemesanan` sekarang dibantu `KatalogMenu`: katalog menu punya kelas sendiri, sedangkan layanan menangani pembuatan pesanan, stok, dan penyelesaian. Ini memperbaiki SRP dibanding versi awal yang merangkap katalog.

`LayananPembayaran` juga menangani verifikasi tanda tangan, pencocokan nominal, dan rekomputasi status pesanan. Verifikasi tanda tangan bisa dipindah ke kelas `TandaTanganMidtrans` bila modul pembayaran membesar.

### O — Open/Closed Principle

Kelas seharusnya terbuka untuk ekstensi, tertutup untuk modifikasi.

**Yang sudah baik:**

- Menambah metode pembayaran baru bisa dilakukan dengan subclass `Pembayaran` baru (`PembayaranShopeepay`) tanpa mengubah `Pembayaran`.
- Gateway baru cukup mengimplementasikan `GatewayPembayaran`; `LayananPembayaran` tidak berubah.
- Menambah jenis exception baru cukup menambah subclass tanpa mengubah penanganan induk.

**Yang belum sepenuhnya tertutup:**

- `LayananPembayaran.mulaiPembayaran()` masih memakai `if/else` berdasarkan string metode. Menambah metode baru berarti mengubah method tersebut.
- `StatusPembayaran.dariMidtrans()` dan `StatusPesanan.bolehBerubahKe()` memakai `switch`; menambah status berarti mengubah dua tempat itu.
- `LayananLogin.buatStaf()` juga memakai percabangan string peran.

Untuk skala kecil, percabangan ini lebih mudah dibaca daripada memaksakan registry/factory. Jika metode pembayaran bertambah banyak, pola factory atau map `Map<String, Supplier<Pembayaran>>` dapat menggantikan `if/else`.

### L — Liskov Substitution Principle

Subclass harus dapat menggantikan induk tanpa mengubah kebenaran program.

- `Pelanggan`, `Admin`, `Owner` dapat disimpan sebagai `Akun`; method yang dipanggil tetap berperilaku sesuai kontrak.
- `PembayaranQris` dan `PembayaranGopay` dapat disimpan sebagai `Pembayaran`.
- Exception subclass dapat ditangkap sebagai tipe induknya.
- Subclass tidak melemahkan validasi induk; justru menambah aturan yang sesuai.

Satu hal yang perlu dijaga: `LayananLogin.buatAdmin()` melakukan cast hasil `buatStaf()` ke `Admin`. Cast ini aman karena `buatStaf` hanya membuat `Admin` saat `peran` bernilai `"admin"`, tetapi cast adalah sinyal bahwa tipe kembalian sebenarnya bisa dibuat lebih eksplisit.

### I — Interface Segregation Principle

Klien tidak boleh dipaksa bergantung pada method yang tidak dipakainya.

`GatewayPembayaran` hanya memiliki satu method: `buatTransaksi()`. `LayananPembayaran` tidak perlu tahu `refund`, `cekStatus`, atau `batalkan` karena tidak memakainya. Interface `Aksi` di kode uji juga hanya satu method, sehingga bisa dipakai sebagai lambda.

Tidak ada “god interface” seperti `IPembayaran` yang memuat semua operasi gateway, status, dan notifikasi sekaligus. Pemisahan ini membuat implementasi lebih kecil dan mudah diuji.

### D — Dependency Inversion Principle

Modul tingkat tinggi sebaiknya bergantung pada abstraksi, bukan implementasi konkret.

```java
public LayananPembayaran(GatewayPembayaran gateway,
                         LayananPemesanan layananPemesanan,
                         String signatureSecret) {
    this.gateway = gateway;
    this.layananPemesanan = layananPemesanan;
    this.signatureSecret = signatureSecret;
}
```

`LayananPembayaran` bergantung pada interface `GatewayPembayaran`, bukan `MidtransSimulasi`. `Main` yang merakit implementasinya:

```java
MidtransSimulasi gateway = new MidtransSimulasi(false);
LayananPembayaran layananPembayaran =
        new LayananPembayaran(gateway, layananPemesanan, SECRET);
```

Ini **constructor injection** sederhana. Di kode uji, gateway yang sama bisa disetel gagal tanpa mengubah layanan.

**Yang sudah membaik:**

- `LayananPemesanan` sekarang bergantung pada interface `PemeriksaMeja`, bukan `LayananReservasi` konkret.
- `LayananReservasi` sekarang bergantung pada interface `KatalogMeja`, bukan `DenahMeja` konkret.

**Yang masih terbuka:**

- `LayananPembayaran` masih bergantung pada kelas konkret `LayananPemesanan`, bukan interface.

Untuk aplikasi tanpa database dan tanpa framework, ini trade-off yang wajar: membuat interface untuk setiap layanan akan menambah banyak file tanpa variasi implementasi. Jika proyek berkembang, interface seperti `PenyimpananPesanan`, `PenyimpananReservasi`, dan `PenyediaPembayaran` dapat ditambahkan.

## 8. Exception per Modul

Proyek membedakan dua kelompok kesalahan:

**Kesalahan pemrograman → unchecked exception.** `IllegalArgumentException` dipakai di constructor `Menu`, `ItemPesanan`, dan `Pesanan` ketika argumen mustahil diproses, misalnya id negatif, harga negatif, atau daftar item kosong. Kesalahan ini seharusnya tidak terjadi jika kode pemanggil benar.

**Kesalahan aturan bisnis → checked exception.** Setiap modul punya exception domain yang harus ditangani atau diteruskan pemanggil. Tujuannya agar kegagalan yang wajar terjadi (password salah, meja dipakai, stok habis, tanda tangan palsu) tidak tertukar dengan bug pemrograman.

### 8.1 Modul Login

| Exception | Induk | Kapan dilempar |
|---|---|---|
| `LoginException` | `Exception` | Kesalahan umum login: owner pertama sudah ada, username/password salah, username tidak valid, email tidak valid/sudah dipakai, profil tidak lengkap, tanggal lahir salah |
| `AksesDitolakException` | `LoginException` | Pelaku bukan `Owner` tetapi mencoba membuat akun staf |
| `PasswordLemahException` | `LoginException` | Password kosong, kurang dari batas minimal, atau lebih dari 72 byte |
| `UsernameTerpakaiException` | `LoginException` | Username sudah ada di `semuaAkun` |

Contoh alur:

```java
public Pelanggan daftar(String username, String password) throws LoginException {
    username = rapikan(username);
    validasiUsername(username);          // LoginException
    validasiPassword(password, 6);       // PasswordLemahException
    pastikanUsernameBaru(username);      // UsernameTerpakaiException

    Pelanggan pelanggan = new Pelanggan(nomorAkun++, username, password);
    semuaAkun.put(username, pelanggan);
    return pelanggan;
}
```

`AksesDitolakException` dipilih daripada `LoginException` biasa karena pemanggil mungkin ingin membedakan “tidak punya izin” dari “kredensial salah”:

```java
if (!(pelaku instanceof Owner)) {
    throw new AksesDitolakException("Hanya owner yang dapat membuat akun staf.");
}
```

`Password.hash()` juga dapat melempar `IllegalStateException` jika algoritma `SHA-256` tidak tersedia di JVM. Ini bukan kesalahan pengguna, melainkan konfigurasi runtime yang rusak, sehingga tidak dibuat sebagai exception domain.

### 8.2 Modul Reservasi

| Exception | Induk | Kapan dilempar |
|---|---|---|
| `ReservasiException` | `Exception` | Login belum dilakukan, meja tidak dikenal, nama pemesan kosong, jumlah orang kurang dari 1, jumlah orang melebihi kapasitas, meja sedang dipakai pelanggan lain, tanggal tidak valid, waktu tidak valid |

Belum ada subclass untuk reservasi karena semua kegagalan masih bisa dijelaskan oleh satu tipe. Contoh:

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

Jika nanti ada kebutuhan menangani “meja penuh” secara khusus, subclass seperti `MejaTerpakaiException extends ReservasiException` dapat ditambahkan tanpa mengubah pemanggil yang sudah menangkap `ReservasiException`.

### 8.3 Modul Pemesanan

| Exception | Induk | Kapan dilempar |
|---|---|---|
| `PemesananException` | `Exception` | Login belum dilakukan, profil belum lengkap, jenis pesanan tidak dikenal, item kosong/tidak valid, meja belum dipilih, menu tidak tersedia, pesanan tidak ditemukan, admin/owner tidak berhak menyelesaikan, transisi status tidak sah |
| `StokTidakCukupException` | `PemesananException` | Jumlah yang diminta melebihi `Menu.getStok()` |
| `IllegalArgumentException` | `RuntimeException` | Pelanggaran invariant constructor `Menu`, `ItemPesanan`, `Pesanan` |

Bedanya `PemesananException` dan `StokTidakCukupException`:

```java
if (!menu.tersedia()) {
    throw new PemesananException(menu.getNama() + " sedang tidak tersedia.");
}
if (menu.getStok() < jumlah) {
    throw new StokTidakCukupException("Stok " + menu.getNama() + " tidak mencukupi.");
}
```

Pemanggil yang hanya peduli “pesanan gagal” dapat menangkap `PemesananException`; pemanggil yang ingin menampilkan pesan stok khusus dapat menangkap `StokTidakCukupException` lebih dulu.

`Pesanan.ubahStatus()` juga melempar `PemesananException` ketika transisi tidak diizinkan:

```java
if (!status.bolehBerubahKe(baru)) {
    throw new PemesananException("Pesanan #" + id + " tidak bisa berpindah dari "
            + status.label() + " ke " + (baru == null ? "null" : baru.label()) + ".");
}
```

Contoh `IllegalArgumentException` adalah `Pesanan` yang menolak Dine-in tanpa meja atau Takeaway yang membawa meja. Ini bukan kegagalan bisnis yang wajar, melainkan objek yang disusun salah oleh kode pemanggil.

### 8.4 Modul Pembayaran

| Exception | Induk | Kapan dilempar |
|---|---|---|
| `PembayaranException` | `Exception` | Pesanan tidak ditemukan, pesanan tidak menunggu pembayaran, metode pembayaran tidak dikenal, transaksi tidak ditemukan, nominal notifikasi tidak cocok/tidak valid/kosong, status transaksi tidak dikenal, kegagalan gateway yang dibungkus ulang |
| `GatewayException` | `PembayaranException` | Gateway tidak dapat dihubungi, `order_id` kosong, nominal tidak lebih dari nol (dilempar `MidtransSimulasi`) |
| `NotifikasiTidakSahException` | `PembayaranException` | Notifikasi kosong atau tanda tangan SHA-512 tidak cocok |
| `IllegalStateException` | `RuntimeException` | Algoritma `SHA-512` tidak tersedia saat membuat tanda tangan |

Verifikasi notifikasi adalah contoh paling jelas:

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

`GatewayException` sengaja dibungkus menjadi `PembayaranException` di `mulaiPembayaran()`:

```java
try {
    transaksi = gateway.buatTransaksi(...);
} catch (GatewayException e) {
    throw new PembayaranException("Pembayaran gagal disiapkan: " + e.getMessage());
}
```

Dengan begitu, pemanggil modul pembayaran cukup menangani satu tipe (`PembayaranException`) tanpa harus tahu detail gateway. `NotifikasiTidakSahException` tetap dapat ditangkap terpisah karena merupakan kegagalan keamanan yang perlu dicatat.

### 8.5 Exception Bawaan Java yang Dipakai

Tidak semua kesalahan perlu kelas baru. Proyek memakai exception bawaan secara sengaja:

| Exception | Jenis | Dipakai untuk |
|---|---|---|
| `IllegalArgumentException` | unchecked | Argumen constructor tidak masuk akal (`Menu`, `ItemPesanan`, `Pesanan`) |
| `IllegalStateException` | unchecked | Runtime tidak mendukung algoritma hash yang dibutuhkan (`Password`, `LayananPembayaran`) |
| `NumberFormatException` | unchecked | Ditangkap di `periksaNominal()` lalu diubah menjadi `PembayaranException` |
| `DateTimeParseException` | unchecked | Ditangkap di `LayananLogin`/`LayananReservasi` lalu diubah menjadi exception domain |

Pola ini penting: exception teknis dari library tidak dibiarkan bocor ke pemanggil. Ia ditangkap di batas modul dan diterjemahkan menjadi exception yang bermakna bagi domain.

### 8.6 Bagaimana Exception Ditangani

`Main` mendemonstrasikan penanganan per tipe:

```java
try {
    layananLogin.login("budi", "salah");
} catch (LoginException e) {
    System.out.println("Login password salah -> ditolak: " + e.getMessage());
}
```

Kode uji memakai helper `harusGagal()` untuk memastikan tipe exception tepat:

```java
private static void harusGagal(String nama, Class<? extends Exception> jenis, Aksi aksi) {
    try {
        aksi.jalankan();
        gagal++;
        System.out.println("  FAIL " + nama + " (tidak ada exception)");
    } catch (Exception e) {
        if (jenis.isInstance(e)) {
            lulus++;
            System.out.println("  OK   " + nama + " (" + e.getMessage() + ")");
        } else {
            gagal++;
            System.out.println("  FAIL " + nama + " (exception lain: " + e + ")");
        }
    }
}
```

Ini membuktikan bukan hanya “ada error”, tetapi **error yang benar**: password lemah harus `PasswordLemahException`, stok habis harus `StokTidakCukupException`, tanda tangan palsu harus `NotifikasiTidakSahException`.

Ringkasan alasan desain exception:

- Checked exception memaksa pemanggil memikirkan kegagalan yang wajar.
- Hirarki memungkinkan penanganan umum (`catch (LoginException)`) atau khusus (`catch (StokTidakCukupException)`).
- Exception domain membawa pesan berbahasa pengguna, bukan detail teknis.
- Exception teknis (`NoSuchAlgorithmException`, `DateTimeParseException`, `NumberFormatException`) diterjemahkan di batas modul.
- `IllegalArgumentException` dipakai untuk melanggar invariant objek, bukan untuk aturan bisnis.

## 9. Enum sebagai State Machine

`StatusPesanan` bukan sekadar daftar konstanta; ia memuat aturan transisi:

```java
public boolean bolehBerubahKe(StatusPesanan tujuan) {
    if (tujuan == null || tujuan == this) {
        return false;
    }
    return switch (this) {
        case MENUNGGU_PEMBAYARAN -> tujuan == DIBAYAR || tujuan == GAGAL || tujuan == DIBATALKAN;
        case DIBAYAR -> tujuan == SELESAI || tujuan == DIBATALKAN;
        case SELESAI, GAGAL, DIBATALKAN -> false;
    };
}
```

Tabel transisi:

| Dari | Boleh ke |
|---|---|
| `MENUNGGU_PEMBAYARAN` | `DIBAYAR`, `GAGAL`, `DIBATALKAN` |
| `DIBAYAR` | `SELESAI`, `DIBATALKAN` |
| `SELESAI` | tidak ada |
| `GAGAL` | tidak ada |
| `DIBATALKAN` | tidak ada |

Dengan aturan ini, `Pesanan.ubahStatus()` tidak perlu menulis `if` panjang; ia cukup bertanya kepada status saat ini. Ini contoh **tell, don’t ask**: objek status yang tahu aturannya.

`StatusPembayaran` juga punya perilaku:

```java
public boolean terbayar() {
    return this == CAPTURE || this == SETTLEMENT;
}

public boolean mati() {
    return this == DENY || this == CANCEL || this == EXPIRE || this == FAILURE;
}
```

`LayananPembayaran` memakai `terbayar()` dan `mati()` untuk menghitung status pesanan dari seluruh percobaan. Logika “apa arti status ini” tetap berada di enum, bukan tersebar di layanan.

`JenisPesanan` menyimpan label tampilan (`Dine-in`, `Takeaway`), sehingga kode lain tidak perlu menulis string berulang.

## 10. Immutability dan Keamanan Nilai

Beberapa kelas dirancang tidak bisa diubah setelah dibuat:

- `Meja`: `id` dan `kapasitas` final.
- `ItemPesanan`: `menu` dan `jumlah` final; `subtotal()` dihitung.
- `TransaksiSnap`: `orderId`, `token`, `redirectUrl` final.
- `NotifikasiPembayaran`: seluruh field final.
- `Pesanan`: `items` disalin dengan `List.copyOf`.

Uang memakai `BigDecimal`, bukan `double`:

```java
private final BigDecimal harga;
...
public BigDecimal subtotal() {
    return menu.getHarga().multiply(BigDecimal.valueOf(jumlah));
}
```

Ini menghindari galat pembulatan floating point. Waktu memakai `Instant`/`LocalDate`/`LocalTime`, bukan string mentah, sehingga perbandingan dan format tidak bergantung pada parsing manual.

`Password` menyimpan hash dan salt, bukan password asli, serta membandingkan dengan `MessageDigest.isEqual()` (waktu konstan). Ini bukan enkripsi reversibel; password asli tidak bisa dipulihkan dari hash.

## 11. Layering dan Tanggung Jawab

Struktur paket mencerminkan pemisahan lapisan:

| Lapisan | Isi | Contoh |
|---|---|---|
| Model/domain | objek data dan aturan lokal | `Menu`, `Pesanan`, `Reservasi`, `Akun` |
| Layanan | orkestrasi banyak objek | `LayananLogin`, `LayananReservasi`, `LayananPemesanan`, `LayananPembayaran` |
| Kontrak | interface | `GatewayPembayaran` |
| Exception | kesalahan domain | `LoginException`, `StokTidakCukupException` |
| Utilitas | fungsi statis murni | `Password`, `Rupiah` |
| Demo/uji | pemakaian | `Main`, `UjiNinaRasa` |

Arah dependensi dijaga: model tidak mengimpor layanan; layanan mengimpor model; `Main` merakit semuanya. Tidak ada kode UI atau SQL di dalam model, sehingga aturan bisnis bisa diuji tanpa database.

Kode uji `UjiNinaRasa` juga mengikuti gaya OOP: satu method per modul (`ujiLogin`, `ujiReservasi`, `ujiPemesanan`, `ujiPembayaran`), helper `cek()` dan `harusGagal()`, serta interface `Aksi` untuk lambda. Hasilnya 83 pemeriksaan, termasuk jalur gagal (password lemah, akses ditolak, stok habis, tanda tangan palsu, gateway mati).

## 12. Kesesuaian dengan Gaya Jobsheet10

Kemiripan dengan Jobsheet10:

- abstract class dengan subclass dan `@Override`;
- interface dan implementasi konkret;
- field `protected` pada kelas induk;
- `Main` yang membuat objek, memanggil method, dan mencetak hasil;
- exception kustom untuk aturan yang dilanggar.

Yang lebih jauh dari Jobsheet10:

- pemisahan paket per modul (`login`, `reservasi`, `pemesanan`, `pembayaran`);
- lapisan layanan (`Layanan...`) yang memisahkan aturan dari objek data;
- dependency injection untuk gateway;
- uji otomatis tanpa JUnit;
- penggunaan `BigDecimal`, `Instant`, `List.copyOf`, dan enum berperilaku.

Jadi gaya OOP-nya tetap sejalan dengan Jobsheet10, tetapi strukturnya lebih rapi untuk proyek empat modul.

## 13. Penilaian Jujur dan Saran

**Kekuatan:**

- Hierarki `Akun` dan `Pembayaran` sederhana dan tepat guna.
- Enkapsulasi state penting (status pesanan, stok, password).
- Pemisahan modul jelas; tidak ada ketergantungan melingkar.
- Interface gateway kecil dan diinjeksi, mudah diganti/diuji.
- Exception berjenjang dan pesan yang bisa dibaca pengguna.
- Enum memegang aturan transisi, bukan hanya label.

**Yang bisa ditingkatkan:**

- `LayananPemesanan` bisa dipecah menjadi katalog dan pemrosesan pesanan.
- `LayananPembayaran.mulaiPembayaran()` masih memakai `if/else`; factory map akan lebih terbuka.
- `LayananPemesanan` dan `LayananPembayaran` bergantung pada kelas layanan konkret; interface akan memperkuat DIP.
- `instanceof` untuk otorisasi bisa dipusatkan menjadi method pada `Akun` (misalnya `bolehMembuatStaf()`).
- `Profil` bisa memakai field `private` karena tidak punya subclass.
- `Main` cukup panjang karena berfungsi sebagai demo; memecahnya per skenario akan memudahkan presentasi.

## Ringkasan

| Konsep OOP | Bukti di proyek |
|---|---|
| Enkapsulasi | field private/protected, validasi constructor, `List.copyOf`, `Pesanan.ubahStatus()` |
| Pewarisan | `Akun` → `Pelanggan`/`Admin`/`Owner`; `Pembayaran` → `Qris`/`Gopay`; exception berjenjang |
| Abstract class | `Akun` (`peran`, `minimalPanjangPassword`), `Pembayaran` (`getMetode`) |
| Interface | `GatewayPembayaran` → `MidtransSimulasi`; `Aksi` di kode uji |
| Polimorfisme | `Akun masuk = login(...)`, `peran()`; `Pembayaran.getMetode()`; enum berperilaku |
| Komposisi | `Reservasi` memiliki `Meja`/`Pelanggan`; `Pesanan` memiliki `ItemPesanan`; layanan memiliki dependensi |
| SOLID | SRP pemisahan model/layanan/utilitas; OCP subclass pembayaran; LSP subclass akun; ISP interface sempit; DIP constructor injection |
| Exception | checked exception domain + hierarki; `IllegalArgumentException` untuk kesalahan programmer |
| Enum | `StatusPesanan` state machine, `StatusPembayaran` makna status, `JenisPesanan` label |
| Immutability | `final`, `BigDecimal`, `Instant`, `List.copyOf`, kelas DTO tanpa setter |

Dengan struktur ini, proyek tidak hanya “menggunakan class”, tetapi menerapkan gagasan OOP untuk menjaga aturan bisnis: siapa yang boleh melakukan apa, kapan status boleh berubah, kapan stok berkurang, dan bagaimana pembayaran diverifikasi.