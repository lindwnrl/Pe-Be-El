# FAQ Modul Pemesanan & Reservasi — Java Nina Rasa

Dokumen ini menggabungkan FAQ dua modul yang diperbarui: Pemesanan dan Reservasi Kursi. Keduanya memakai pola OOP yang sama: abstract class, subclass, enum/interface, komposisi, SOLID, dan exception berjenjang. Versi terpisah juga tersedia sebagai `FAQ-Modul-Pemesanan.pdf` dan `FAQ-Modul-Reservasi.pdf`.

# Bagian 1 — Pemesanan

Dokumen ini menjawab pertanyaan yang paling mungkin muncul saat presentasi atau tanya-jawab modul `ninarasa.pemesanan`. Jawaban mengacu pada kode terbaru: `Pesanan` abstract, `PesananDineIn`/`PesananTakeaway`, `JenisPesanan` sebagai factory, `KatalogMenu`, dan `PemeriksaMeja`.

## 1. Mengapa `Pesanan` sekarang abstract? Bukankah dulu cukup satu kelas?

Karena sekarang ada dua jenis pesanan dengan aturan yang benar-benar berbeda:

- `PesananDineIn` wajib membawa meja;
- `PesananTakeaway` tidak boleh membawa meja.

State dan perilaku umum tetap di `Pesanan`: id, pelanggan, jenis, item, total, status, `ubahStatus()`, dan `takeaway()`. Subclass hanya mengisi aturan yang berbeda. Ini lebih tepat daripada memaksa semua aturan meja ke dalam satu constructor dengan percabangan.

## 2. Apa method abstract di `Pesanan`?

```java
public abstract boolean memakaiMeja();
```

`PesananDineIn` mengembalikan `true`, `PesananTakeaway` mengembalikan `false`. `takeaway()` diturunkan dari method ini, sehingga tidak perlu mengecek enum berulang kali.

## 3. Bagaimana `JenisPesanan` menjadi factory?

Setiap konstanta enum mengimplementasikan method `buat(...)`:

```java
DINE_IN("Dine-in") {
    @Override
    public Pesanan buat(int id, Pelanggan pelanggan, String meja,
                        String catatan, List<ItemPesanan> items) {
        return new PesananDineIn(id, pelanggan, meja, catatan, items);
    }
    ...
}
```

`LayananPemesanan` cukup memanggil:

```java
Pesanan pesanan = jenis.buat(nomorPesanan++, pelanggan, meja, catatan, items);
```

Tidak ada `if (jenis == DINE_IN)` di layanan. Menambah jenis pesanan baru berarti menambah subclass dan konstanta enum; layanan tidak berubah.

## 4. Bagaimana Liskov Substitution Principle dibuktikan?

`PesananDineIn` dan `PesananTakeaway` dipakai sebagai `Pesanan`:

```java
Pesanan pesanan = ...;
pesanan.total();
pesanan.ubahStatus(StatusPesanan.DIBAYAR);
pesanan.memakaiMeja();
```

Keduanya memenuhi kontrak yang sama. Subclass tidak mengubah arti `total()` atau `ubahStatus()`, dan tidak memperketat method induk. Perbedaan validasi meja adalah aturan tambahan yang sesuai dengan jenisnya, bukan pelanggaran kontrak.

Kode uji juga memeriksa tipe konkret:

```java
cek(pesanan instanceof PesananDineIn, "...");
cek(takeaway instanceof PesananTakeaway, "...");
```

## 5. Bagaimana Open/Closed Principle diterapkan?

Dari sisi jenis pesanan: subclass baru + konstanta enum baru. `LayananPemesanan` tidak perlu percabangan jenis.

Dari sisi status: `StatusPesanan` masih berbasis enum dan `switch` di `bolehBerubahKe()`. Menambah status tetap mengubah enum dan aturan transisi. Itu trade-off yang disengaja: aturan transisi harus terpusat dan mudah diaudit. Untuk lima status, `switch` lebih jelas daripada memaksakan pola state object yang kompleks.

## 6. Apa fungsi `KatalogMenu`?

`KatalogMenu` memisahkan tanggung jawab katalog dari `LayananPemesanan`:

```java
public class KatalogMenu {
    private final Map<Integer, Menu> daftarMenu = new LinkedHashMap<>();

    public void tambah(Menu menu) { ... }
    public Menu cari(int id) { ... }
    public List<Menu> semua() { ... }
}
```

Dengan begitu `LayananPemesanan` tidak lagi merangkap sebagai katalog, pemroses pesanan, dan pengelola stok. Ini penerapan Single Responsibility Principle.

## 7. Mengapa memakai interface `PemeriksaMeja`?

`LayananPemesanan` hanya butuh satu kemampuan dari modul reservasi: mencari reservasi aktif pelanggan.

```java
public interface PemeriksaMeja {
    Reservasi aktifUntuk(Pelanggan pelanggan);
}
```

Dengan interface ini:

- `LayananPemesanan` tidak bergantung pada `LayananReservasi` konkret (DIP);
- modul pemesanan tidak dipaksa tahu `pesan`, `lepas`, atau `semuaReservasi` (ISP);
- pengujian dapat memakai pemeriksa palsu tanpa membuat seluruh layanan reservasi.

## 8. Mengapa masih ada `instanceof Admin`? Bukankah itu bukan polimorfisme?

`instanceof` di sini untuk otorisasi, bukan variasi perilaku:

```java
if (!(pelaku instanceof Admin)) {
    throw new PemesananException("Hanya admin yang dapat menyelesaikan pesanan.");
}
```

Yang diperiksa adalah identitas/kapabilitas pelaku. Alternatif yang lebih rapi adalah method pada `Akun`, misalnya `bolehMenyelesaikanPesanan()`, sehingga `Admin` mengembalikan `true` dan peran lain `false`. Saat ini aturan tersebut masih berada di layanan; itu bagian yang bisa diperbaiki.

## 9. Mengapa stok divalidasi dua tahap? Apakah aman untuk multi-thread?

Tahap pertama memeriksa semua item, tahap kedua baru mengurangi stok:

```java
for (item : totalPerMenu) {
    if (stok < jumlah) throw new StokTidakCukupException(...);
}
for (item : totalPerMenu) {
    item.getKey().kurangiStok(item.getValue());
}
```

Tujuannya agar tidak ada stok yang terlanjur berkurang jika salah satu item kurang. Untuk demo satu-thread ini aman. Untuk aplikasi multi-thread, operasi ini perlu lock/transaksi karena dua pesanan bersamaan bisa lolos validasi lalu sama-sama mengurangi stok.

## 10. Mengapa `BigDecimal` dan `List.copyOf`?

`BigDecimal` menghindari galat pembulatan uang:

```java
private final BigDecimal harga;
public BigDecimal subtotal() {
    return menu.getHarga().multiply(BigDecimal.valueOf(jumlah));
}
```

`List.copyOf(items)` membuat daftar item tidak bisa diubah dari luar:

```java
this.items = List.copyOf(items);
```

Perlu dicatat: `List.copyOf` menyalin daftar, bukan `Menu` di dalamnya. `Menu` tetap objek bersama; perubahan stok terlihat oleh semua item. Itu agregasi yang disengaja.

## Ringkasan jawaban singkat

| Pertanyaan | Jawaban singkat |
|---|---|
| Inheritance | `Pesanan` abstract → `PesananDineIn`/`PesananTakeaway` |
| Abstract class | `Pesanan.memakaiMeja()` |
| Interface | `PemeriksaMeja` untuk DIP/ISP |
| SRP | `KatalogMenu` dipisah dari layanan |
| OCP | Factory `JenisPesanan` + subclass |
| LSP | Subclass dapat dipakai sebagai `Pesanan` |
| Exception | `PemesananException` → `StokTidakCukupException` |
| Immutability | `List.copyOf`, `BigDecimal`, field final |


# Bagian 2 — Reservasi Kursi

Dokumen ini menjawab pertanyaan yang paling mungkin muncul saat presentasi atau tanya-jawab modul `ninarasa.reservasi`. Jawaban mengacu pada kode terbaru: `Meja` abstract, `MejaReguler`/`MejaVIP`, interface `KatalogMeja`, dan `PemeriksaMeja`.

## 1. Mengapa `Meja` sekarang abstract?

Karena setiap meja punya state yang sama (`id`, `kapasitas`) tetapi aturan minimal orang berbeda menurut kategori. `Meja` tidak bisa dibuat langsung karena “meja tanpa kategori” tidak punya aturan minimal yang jelas.

```java
public abstract class Meja {
    private final String id;
    private final int kapasitas;

    public abstract String kategori();
    public abstract int minimalOrang();
}
```

Constructor dan getter tetap konkret; subclass mengisi dua perilaku yang bervariasi.

## 2. Apa perbedaan nyata `MejaReguler` dan `MejaVIP`?

`MejaReguler` minimal 1 orang. `MejaVIP` minimal 4 orang:

```java
public class MejaVIP extends Meja {
    @Override public String kategori() { return "VIP"; }
    @Override public int minimalOrang() { return minimalOrang; }
}
```

Di `DenahMeja`, MO1–MO9 adalah `MejaReguler`, MO10 adalah `MejaVIP` berkapasitas 8. Ini bukan subclass hiasan: aturan pemesanan benar-benar berbeda.

## 3. Mengapa tidak memakai enum kategori saja, misalnya `TipeMeja.REGULER/VIP`?

Enum kategori bisa menyimpan label, tetapi perilaku `minimalOrang()` akan tetap harus dicek di layanan dengan `if`/`switch`. Dengan subclass, layanan cukup memanggil `meja.minimalOrang()`; aturan melekat pada objeknya.

Jika nanti ada kategori dengan aturan lain (misalnya VIP dengan minimum pembelian), subclass baru dapat menambahkan perilaku tanpa mengubah `LayananReservasi`.

## 4. Bagaimana Liskov Substitution Principle dibuktikan?

Referensi `Meja` dapat berisi `MejaReguler` atau `MejaVIP`:

```java
Meja meja = denah.cari("MO10");
System.out.println(meja.kategori());      // VIP
System.out.println(meja.minimalOrang());  // 4
```

`LayananReservasi` hanya memakai kontrak `Meja`. Kedua subclass memenuhi `kategori()` dan `minimalOrang()`; subclass tidak mengubah arti method induk. Karena itu substitusi aman.

## 5. Bagaimana Open/Closed Principle diterapkan?

Menambah tipe meja baru cukup membuat subclass `Meja` dan mendaftarkannya di `DenahMeja`. `LayananReservasi` tidak diubah karena hanya memanggil method abstrak.

Aturan reservasi yang sepenuhnya baru — misalnya ketersediaan per tanggal/jam dengan kebijakan berbeda — masih akan mengubah layanan. Untuk itu, strategi `KebijakanKetersediaan` dapat ditambahkan. Jadi OCP terpenuhi untuk variasi tipe meja, belum untuk semua kemungkinan kebijakan.

## 6. Mengapa memakai interface `KatalogMeja`?

`LayananReservasi` hanya butuh dua kemampuan: mencari meja dan membaca semua meja.

```java
public interface KatalogMeja {
    Meja cari(String id);
    List<Meja> semuaMeja();
}
```

`DenahMeja implements KatalogMeja`, dan `LayananReservasi` menerima `KatalogMeja`, bukan `DenahMeja` konkret. Sumber denah bisa diganti tanpa mengubah aturan reservasi. Ini DIP sekaligus ISP karena kontraknya sempit.

## 7. Mengapa ada interface `PemeriksaMeja`?

Modul pemesanan hanya butuh “reservasi aktif pelanggan”, bukan seluruh API reservasi.

```java
public interface PemeriksaMeja {
    Reservasi aktifUntuk(Pelanggan pelanggan);
}
```

`LayananReservasi implements PemeriksaMeja`; `LayananPemesanan` menerima interface itu. Dengan begitu pemesanan tidak bergantung pada `LayananReservasi` konkret, dan pengujian bisa memakai pemeriksa palsu.

## 8. Mengapa `Reservasi` tidak mewarisi `Meja`?

Karena hubungannya bukan **is-a**, melainkan **has-a**. Reservasi bukan jenis meja; reservasi menunjuk meja yang dipesan dan pelanggan yang memesan.

```java
private final Meja meja;
private final Pelanggan pelanggan;
```

Warisan yang dipaksakan seperti `Reservasi extends Meja` akan membawa field yang tidak relevan dan merusak model.

## 9. Mengapa hanya ada satu `ReservasiException`?

Karena semua kegagalan reservasi masih bisa dijelaskan satu tipe: login belum, meja tidak dikenal, nama kosong, jumlah orang tidak valid, meja dipakai, tanggal/waktu salah. Satu tipe cukup dan lebih sederhana untuk ditangkap.

Jika nanti perlu membedakan konflik meja secara khusus, subclass seperti `MejaTerpakaiException extends ReservasiException` dapat ditambahkan tanpa mengubah pemanggil yang sudah menangkap `ReservasiException`.

## 10. Apakah versi Java sudah menerapkan reservasi per tanggal seperti PHP?

Belum. Versi Java masih memakai satu reservasi aktif per meja, sedangkan aplikasi PHP sudah memakai ketersediaan per tanggal. Perbedaan ini disengaja karena proyek Java adalah demo OOP in-memory, bukan salinan penuh aplikasi PHP. Untuk menyamakan, `Reservasi` perlu menyimpan tanggal sebagai bagian identitas ketersediaan dan `LayananReservasi` perlu memeriksa meja + tanggal.

## Ringkasan jawaban singkat

| Pertanyaan | Jawaban singkat |
|---|---|
| Inheritance | `Meja` → `MejaReguler`/`MejaVIP` |
| Abstract class | `Meja.kategori()`, `Meja.minimalOrang()` |
| Interface | `KatalogMeja`, `PemeriksaMeja` |
| Aturan VIP | minimal 4 orang, MO10 |
| LSP | `Meja meja = denah.cari(...)`; override aman |
| OCP | subclass meja baru tanpa mengubah layanan |
| DIP | layanan bergantung `KatalogMeja`/`PemeriksaMeja` |
| Exception | `ReservasiException` tunggal + `IllegalArgumentException` untuk invariant |

