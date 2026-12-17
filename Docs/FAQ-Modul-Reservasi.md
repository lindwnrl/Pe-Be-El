# FAQ Modul Reservasi Kursi — Java Nina Rasa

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
