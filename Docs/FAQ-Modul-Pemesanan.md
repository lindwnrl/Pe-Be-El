# FAQ Modul Pemesanan — Java Nina Rasa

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
