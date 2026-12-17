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
| Pewarisan domain | `Akun` → 3 subclass | `Meja` → `MejaReguler`/`MejaVIP` | `Pesanan` → `PesananDineIn`/`PesananTakeaway` | `Pembayaran` → 2 subclass |
| Pewarisan exception | Ya | Ya | Ya | Ya |
| Abstract class | `Akun` | `Meja` | `Pesanan` | `Pembayaran` |
| Interface | Tidak ada | `KatalogMeja`, `PemeriksaMeja` | `PemeriksaMeja` | `GatewayPembayaran` |
| Polimorfisme | Ya | Ya (`Meja`, interface) | Ya (factory + subclass) | Ya (kuat) |
| Komposisi | `Akun` → `Profil` | `Reservasi` → `Meja`/`Pelanggan` | `Pesanan` → `ItemPesanan` | `Pembayaran` → `Pesanan` |
| SOLID | Sebagian | Lebih lengkap | Lebih lengkap | Paling lengkap |
| Exception domain | 4 kelas | 1 kelas + invariant | 2 kelas + invariant | 3 kelas |

Hampir semua modul sekarang memakai abstract class/pewarisan. Hanya Login yang tidak membutuhkan interface domain karena kontraknya sudah diwakili abstract class `Akun`.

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

Kelas: `Meja` (abstract), `MejaReguler`, `MejaVIP`, `KatalogMeja` (interface), `DenahMeja`, `PemeriksaMeja` (interface), `Reservasi`, `StatusReservasi`, `LayananReservasi`, `ReservasiException`.

## 2.1 Gambaran dan kelas

Modul ini mengatur meja dan reservasi aktif. `DenahMeja` adalah katalog meja; `LayananReservasi` menyimpan semua baris reservasi dan menegakkan aturan:

- satu meja hanya punya satu reservasi aktif;
- satu pelanggan hanya memegang satu meja;
- pindah meja melepas meja lama;
- booking ulang meja yang sama memperbarui baris yang sama;
- jumlah orang tidak boleh kurang dari minimal orang meja;
- jumlah orang tidak boleh melebihi kapasitas meja.

```text
Meja (abstract)
├── MejaReguler   kategori "Reguler", minimal 1 orang
└── MejaVIP       kategori "VIP", minimal 4 orang

KatalogMeja (interface)
└── DenahMeja     MO1..MO9 reguler, MO10 VIP

PemeriksaMeja (interface)
└── LayananReservasi

Reservasi         satu baris pemesanan
StatusReservasi   AKTIF, SELESAI
```

## 2.2 Enkapsulasi

`Meja` menyimpan `id` dan `kapasitas` sebagai `private final`; subclass tidak bisa mengganti nilainya. Constructor memvalidasi id dan kapasitas.

`MejaVIP` menambah aturan sendiri:

```java
public MejaVIP(String id, int kapasitas, int minimalOrang) {
    super(id, kapasitas);
    if (minimalOrang < 1 || minimalOrang > kapasitas) {
        throw new IllegalArgumentException(...);
    }
    this.minimalOrang = minimalOrang;
}
```

`DenahMeja` menyimpan `Map<String, Meja>` private dan hanya membuka `cari()` serta `semuaMeja()`. `Reservasi` menjaga statusnya lewat `lepas()`:

```java
public void lepas() {
    if (status == StatusReservasi.AKTIF) {
        status = StatusReservasi.SELESAI;
        dirilisPada = Instant.now();
    }
}
```

Pemanggil tidak bisa menulis `reservasi.status = SELESAI` dari luar. `LayananReservasi` menyembunyikan map reservasi dan counter id.

## 2.3 Pewarisan

Sekarang ada pewarisan domain yang nyata:

```java
public abstract class Meja { ... }

public class MejaReguler extends Meja {
    @Override public String kategori() { return "Reguler"; }
    @Override public int minimalOrang() { return 1; }
}

public class MejaVIP extends Meja {
    @Override public String kategori() { return "VIP"; }
    @Override public int minimalOrang() { return minimalOrang; }
}
```

`Meja` menyimpan state bersama (`id`, `kapasitas`) dan constructor; subclass mengisi dua perilaku yang berbeda: kategori dan minimal orang. `LayananReservasi` tidak perlu tahu kelas meja konkret:

```java
Meja meja = denah.cari(mejaId);
if (jumlahOrang < meja.minimalOrang()) { ... }
```

Pewarisan exception tetap ada:

```text
ReservasiException extends Exception
```

Tidak ada subclass exception karena semua kegagalan reservasi masih bisa dijelaskan satu tipe; subclass dapat ditambahkan nanti tanpa mengubah penangkap tipe induk.

## 2.4 Abstract class

`Meja` abstract karena “meja” tanpa kategori tidak punya aturan minimal orang yang jelas. Dua method abstract mewakili variasi itu:

```java
public abstract String kategori();
public abstract int minimalOrang();
```

Sisanya konkret: constructor, validasi id/kapasitas, dan getter. Ini pola template: induk mengatur state dan validasi umum, subclass mengisi kebijakan yang berbeda.

`Meja` tidak dibuat interface karena ia menyimpan state (`id`, `kapasitas`) dan constructor. Interface tidak bisa menyimpan state instance.

## 2.5 Interface

Ada dua interface dengan tanggung jawab sempit.

**KatalogMeja** — kontrak sumber denah:

```java
public interface KatalogMeja {
    Meja cari(String id);
    List<Meja> semuaMeja();
}
```

`DenahMeja implements KatalogMeja`. `LayananReservasi` menerima `KatalogMeja`, bukan `DenahMeja` konkret:

```java
public LayananReservasi(KatalogMeja denah) { ... }
```

Dengan begitu sumber denah bisa diganti (in-memory, database, fake test) tanpa mengubah aturan reservasi.

**PemeriksaMeja** — kontrak untuk modul pemesanan:

```java
public interface PemeriksaMeja {
    Reservasi aktifUntuk(Pelanggan pelanggan);
}
```

`LayananReservasi implements PemeriksaMeja`. Modul pemesanan hanya butuh satu kemampuan ini, bukan seluruh method reservasi. Ini interface segregation yang nyata.

## 2.6 Polimorfisme

Referensi `Meja` menunjuk objek `MejaReguler` atau `MejaVIP`; pemanggilan `minimalOrang()` memilih override subclass:

```java
Meja meja = denah.cari("MO10");
System.out.println(meja.kategori());      // VIP
System.out.println(meja.minimalOrang());  // 4
```

`LayananReservasi` memakai `Meja` sebagai tipe, bukan `MejaReguler`/`MejaVIP`. Jika nanti ada `MejaBar`, aturan reservasi tidak berubah.

Interface juga dipakai secara polimorfik:

- `LayananReservasi` melihat `KatalogMeja`, bukan `DenahMeja`;
- `LayananPemesanan` melihat `PemeriksaMeja`, bukan `LayananReservasi`.

Tidak ada `instanceof` di modul ini; tipe parameter dan interface sudah cukup.

## 2.7 Komposisi

`LayananReservasi` memiliki `KatalogMeja`:

```java
private final KatalogMeja denah;
```

`Reservasi` memiliki `Meja` dan `Pelanggan`:

```java
private final Meja meja;
private final Pelanggan pelanggan;
```

Ini komposisi/agregasi yang tepat. `Reservasi` tidak mewarisi `Meja`; ia menunjuk meja yang dipesan. `LayananReservasi` tidak mewarisi `DenahMeja`; ia memakai katalog.

## 2.8 SOLID

**SRP.** `Meja` dan subclass hanya model meja; `DenahMeja` hanya katalog; `Reservasi` hanya satu baris; `LayananReservasi` mengatur alur. Pemisahan ini baik.

**OCP.** Menambah kategori meja baru cukup membuat subclass `Meja` baru dan mendaftarkannya di `DenahMeja`; aturan `minimalOrang()` dan `kategori()` tidak perlu diubah di layanan. Menambah sumber katalog cukup implementasi `KatalogMeja`. Aturan reservasi yang benar-benar baru (misalnya per tanggal/jam) masih akan mengubah `LayananReservasi`; untuk itu strategi terpisah baru diperlukan.

**LSP.** `MejaReguler` dan `MejaVIP` dapat dipakai sebagai `Meja` tanpa merusak kontrak. Keduanya memenuhi `kategori()` dan `minimalOrang()`; subclass tidak memperketat kontrak induk.

**ISP.** `KatalogMeja` hanya dua method yang memang dipakai; `PemeriksaMeja` hanya satu method. Tidak ada interface besar yang memaksa implementasi method tidak relevan.

**DIP.** `LayananReservasi` bergantung pada `KatalogMeja` (abstraksi), bukan `DenahMeja` konkret. Modul pemesanan bergantung pada `PemeriksaMeja`, bukan `LayananReservasi`. Ini memperbaiki DIP yang sebelumnya lemah.

## 2.9 Exception

| Exception | Induk | Kapan muncul |
|---|---|---|
| `ReservasiException` | `Exception` | Login belum, meja tidak dikenal, nama kosong, jumlah orang < 1, kurang dari minimal orang VIP, melebihi kapasitas, meja dipakai orang lain, tanggal tidak valid, waktu tidak valid |
| `IllegalArgumentException` | `RuntimeException` | Constructor `Meja`/`MejaVIP` menerima id, kapasitas, atau minimal orang yang tidak masuk akal |

Contoh aturan VIP:

```java
if (jumlahOrang < meja.minimalOrang()) {
    throw new ReservasiException("Meja " + meja.getId() + " (" + meja.kategori()
            + ") minimal " + meja.minimalOrang() + " orang.");
}
```

Urutan pengecekan tetap penting: konflik meja diperiksa sebelum melepas reservasi lama pelanggan, supaya percobaan gagal tidak ikut melepas meja yang sedang dipegang.

## 2.10 Ringkasan modul reservasi

| Konsep | Bukti |
|---|---|
| Enkapsulasi | field final `Meja`, validasi `MejaVIP`, `Reservasi.lepas()`, map private |
| Pewarisan | `Meja` → `MejaReguler`/`MejaVIP`; `ReservasiException` |
| Abstract class | `Meja.kategori()`, `Meja.minimalOrang()` |
| Interface | `KatalogMeja` → `DenahMeja`; `PemeriksaMeja` → `LayananReservasi` |
| Polimorfisme | `Meja meja = denah.cari(...)`; `minimalOrang()`/`kategori()` |
| Komposisi | `Reservasi` → `Meja`/`Pelanggan`; layanan → `KatalogMeja` |
| SOLID | SRP, OCP, LSP, ISP, DIP terpenuhi untuk kebutuhan saat ini |
| Exception | `ReservasiException` + `IllegalArgumentException` untuk invariant |

# Modul 3 — Pemesanan

Paket: `ninarasa.pemesanan`

Kelas: `Menu`, `ItemPesanan`, `KatalogMenu`, `JenisPesanan`, `StatusPesanan`, `Pesanan` (abstract), `PesananDineIn`, `PesananTakeaway`, `LayananPemesanan`, `PemesananException`, `StokTidakCukupException`, serta `PemeriksaMeja` (interface dari paket reservasi).

## 3.1 Gambaran dan kelas

Modul ini mengubah pilihan menu menjadi pesanan, memotong stok, dan mengubah status pesanan.

```text
Menu              id, nama, harga BigDecimal, stok
ItemPesanan       Menu + jumlah, subtotal()
KatalogMenu       menyimpan dan mencari Menu

Pesanan (abstract)
├── PesananDineIn    wajib meja
└── PesananTakeaway  tanpa meja

JenisPesanan      enum + factory subclass
StatusPesanan     state machine pesanan
LayananPemesanan  pesanan, stok, penyelesaian
```

## 3.2 Enkapsulasi

`Menu` tidak membuka setter stok; perubahan hanya lewat `kurangiStok()`, `tambahStok()`, dan `tersedia()`.

`Pesanan` menyimpan state umum dan menyalin daftar item:

```java
this.items = List.copyOf(items);
```

Status hanya berubah lewat `ubahStatus()` yang memeriksa transisi. Subclass menjaga aturan meja:

```java
public PesananDineIn(...) {
    super(id, pelanggan, JenisPesanan.DINE_IN, meja, catatan, items);
    if (getMeja() == null) {
        throw new IllegalArgumentException("Pesanan Dine-in wajib punya meja.");
    }
}
```

`PesananTakeaway` selalu memanggil `super(..., null, ...)` dan mengoverride `memakaiMeja()` menjadi `false`. Pemanggil tidak bisa membuat takeaway yang membawa meja lewat constructor itu.

## 3.3 Pewarisan

Sekarang ada pewarisan domain:

```java
public abstract class Pesanan { ... }

public class PesananDineIn extends Pesanan {
    @Override public boolean memakaiMeja() { return true; }
}

public class PesananTakeaway extends Pesanan {
    @Override public boolean memakaiMeja() { return false; }
}
```

State dan perilaku umum tinggal di `Pesanan`: id, pelanggan, jenis, catatan, item, total, status, `ubahStatus()`, `takeaway()`. Subclass mengisi aturan meja yang berbeda.

Pewarisan exception tetap:

```text
PemesananException
└── StokTidakCukupException
```

`Pesanan` juga memakai abstract method `memakaiMeja()`, sehingga `takeaway()` dapat diturunkan dari perilaku subclass, bukan dari percabangan jenis.

## 3.4 Abstract class

`Pesanan` abstract karena pesanan harus jelas jenisnya: Dine-in atau Takeaway. Constructor-nya `protected` dan hanya dipanggil subclass.

Method abstract:

```java
public abstract boolean memakaiMeja();
```

Method konkret: total, `ubahStatus()`, getter, dan `takeaway()` yang memakai hasil `memakaiMeja()`.

`Pesanan` tidak dibuat interface karena menyimpan state instance dan constructor. Interface hanya akan kehilangan state bersama yang sekarang diwarisi subclass.

## 3.5 Interface

`LayananPemesanan` memakai interface dari modul reservasi:

```java
public Pesanan buatPesanan(..., PemeriksaMeja pemeriksaMeja)
```

Dengan begitu pemesanan tidak bergantung pada `LayananReservasi` konkret. Ini memperbaiki DIP dan memudahkan fake pemeriksa pada pengujian.

`KatalogMenu` adalah **kelas**, bukan interface, karena tidak ada variasi sumber menu saat ini. Yang dipisahkan adalah tanggung jawabnya dari `LayananPemesanan` (SRP), bukan kontraknya.

## 3.6 Polimorfisme

`JenisPesanan` menjadi factory dan berperilaku seperti subtype:

```java
Pesanan pesanan = jenis.buat(nomorPesanan++, pelanggan, meja, catatan, items);
```

Referensi `Pesanan` bisa berisi `PesananDineIn` atau `PesananTakeaway`. Pemanggilan `memakaiMeja()` memilih override subclass.

Enum juga menyimpan aturan yang berbeda per konstanta:

```java
DINE_IN ... butuhMeja() = true,  melepasMeja() = false
TAKEAWAY ... butuhMeja() = false, melepasMeja() = true
```

`LayananPemesanan` memakai `jenis.butuhMeja()` dan `jenis.melepasMeja()` tanpa `if (jenis == ...)`.

`instanceof` masih dipakai untuk otorisasi admin:

```java
if (!(pelaku instanceof Admin)) { ... }
```

Ini pemeriksaan identitas/kapabilitas, bukan variasi perilaku pesanan.

## 3.7 Komposisi

`Pesanan` memiliki `List<ItemPesanan>`; `ItemPesanan` memiliki `Menu`; `KatalogMenu` memiliki map menu; `LayananPemesanan` memiliki katalog dan map pesanan.

```java
public BigDecimal total() {
    BigDecimal total = BigDecimal.ZERO;
    for (ItemPesanan item : items) {
        total = total.add(item.subtotal());
    }
    return total;
}
```

Total selalu dihitung dari baris. `KatalogMenu` dipisahkan agar layanan tidak merangkap katalog.

## 3.8 SOLID

**SRP.** `KatalogMenu` sekarang hanya katalog; `LayananPemesanan` menangani pembuatan pesanan, stok, dan penyelesaian. `Pesanan` hanya data/status pesanan. Tanggung jawab lebih sempit daripada sebelumnya.

**OCP.** Menambah jenis pesanan baru berarti menambah subclass `Pesanan` dan konstanta `JenisPesanan` dengan factory; `LayananPemesanan` tidak perlu `if/else` jenis. Menambah status tetap mengubah `StatusPesanan`/`bolehBerubahKe()`; state machine sengaja terpusat.

**LSP.** `PesananDineIn` dan `PesananTakeaway` dapat dipakai sebagai `Pesanan`. Keduanya memenuhi kontrak `memakaiMeja()`, `total()`, `ubahStatus()`, dan tidak memperketat method induk.

**ISP.** `PemeriksaMeja` hanya satu method; `LayananPemesanan` tidak dipaksa bergantung pada seluruh API reservasi.

**DIP.** `LayananPemesanan` bergantung pada `PemeriksaMeja` (abstraksi), bukan `LayananReservasi` konkret. `KatalogMenu` masih kelas konkret; interface `KatalogMenu` dapat ditambahkan jika sumber menu beragam.

## 3.9 Exception

| Exception | Induk | Kapan muncul |
|---|---|---|
| `PemesananException` | `Exception` | Login belum, profil belum lengkap, jenis pesanan tidak dikenal, item kosong/tidak valid, meja belum dipilih, menu tidak tersedia, pesanan tidak ditemukan, bukan admin yang menyelesaikan, transisi status tidak sah |
| `StokTidakCukupException` | `PemesananException` | Jumlah yang diminta melebihi stok menu |
| `IllegalArgumentException` | `RuntimeException` | Constructor `Menu`, `ItemPesanan`, `PesananDineIn`, `Pesanan` menerima argumen yang melanggar invariant |

Contoh pembedaan stok:

```java
if (!menu.tersedia()) {
    throw new PemesananException(menu.getNama() + " sedang tidak tersedia.");
}
if (menu.getStok() < jumlah) {
    throw new StokTidakCukupException("Stok " + menu.getNama() + " tidak mencukupi.");
}
```

Validasi stok dilakukan untuk semua item terlebih dahulu, baru stok dikurangi. Jika satu item kurang, tidak ada stok yang terlanjur berkurang.

## 3.10 Ringkasan modul pemesanan

| Konsep | Bukti |
|---|---|
| Enkapsulasi | stok lewat method, `Pesanan.ubahStatus()`, `List.copyOf`, validasi subclass |
| Pewarisan | `Pesanan` → `PesananDineIn`/`PesananTakeaway`; `PemesananException` → `StokTidakCukupException` |
| Abstract class | `Pesanan.memakaiMeja()` |
| Interface | `PemeriksaMeja` → `LayananReservasi` |
| Polimorfisme | `jenis.buat(...)`, referensi `Pesanan`, override `memakaiMeja()` |
| Komposisi | `Pesanan` → `ItemPesanan` → `Menu`; `LayananPemesanan` → `KatalogMenu` |
| SOLID | SRP, OCP, LSP, ISP, DIP terpenuhi untuk kebutuhan saat ini |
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
| Menggunakan abstract class | Ya | Ya (`Meja`) | Ya (`Pesanan`) | Ya |
| Menggunakan interface | Tidak | Ya (`KatalogMeja`, `PemeriksaMeja`) | Ya (`PemeriksaMeja`) | Ya |
| Menggunakan `instanceof` | Ya (`Owner`) | Tidak | Ya (`Admin`) | Tidak |
| Exception domain | 4 | 1 | 2 | 3 |
| Bagian SOLID terkuat | LSP | OCP/DIP | OCP/DIP | DIP/ISP |
| Bagian SOLID terlemah | DIP | Aturan tanggal/waktu masih di layanan | Status masih `switch` | OCP metode bayar |

## Kesimpulan

Keempat modul kini memakai abstraksi yang sesuai dengan variasi nyata di domainnya:

- **Login** memakai abstract class dan pewarisan karena ada tiga peran dengan state bersama.
- **Reservasi** memakai abstract `Meja` dengan `MejaReguler`/`MejaVIP`, serta interface `KatalogMeja` dan `PemeriksaMeja`. Perbedaan VIP (minimal 4 orang) adalah aturan nyata, bukan label.
- **Pemesanan** memakai abstract `Pesanan` dengan `PesananDineIn`/`PesananTakeaway`, factory `JenisPesanan`, `KatalogMenu` untuk SRP, dan `PemeriksaMeja` untuk DIP.
- **Pembayaran** tetap menjadi contoh terlengkap: abstract class, interface, pewarisan, polimorfisme, dependency injection, dan exception berjenjang.

Prinsipnya: abstraksi dipakai saat ada state/perilaku bersama atau variasi implementasi. Setelah update ini, variasi itu memang ada di Reservasi dan Pemesanan, sehingga inheritance/abstract class/interface menjadi beralasan, bukan sekadar formalitas.