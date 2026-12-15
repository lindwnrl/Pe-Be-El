# Penjelasan Query Riwayat Pesanan

Dokumen ini menjelaskan *one-shot query* untuk menampilkan riwayat pesanan — semua pesanan beserta isi pesanan dan percobaan pembayarannya — dalam satu `SELECT` yang bisa langsung dijalankan di pgAdmin.

> Query ini adalah versi inspeksi. Halaman **Riwayat pesanan** di Admin memakai data yang sama, tetapi diambil lewat endpoint `api/admin/history.php` yang mengembalikan hasil terstruktur (item per baris, daftar pembayaran, kontak pelanggan) dan mendukung filter serta paging.

## Query lengkap

```sql
SELECT p.pesanan_id,
       to_char(p.tanggal_pesanan, 'DD Mon YYYY HH24:MI') AS waktu,
       p.nama_pemesan,
       p.jenis_pesanan,
       p.meja,
       (SELECT string_agg(d.jumlah || 'x ' || m.nama_menu, ', ' ORDER BY d.detail_id)
          FROM detail_pesanan d LEFT JOIN menu m ON m.menu_id = d.menu_id
         WHERE d.pesanan_id = p.pesanan_id) AS pesanan,
       p.total_harga,
       p.status_pesanan,
       (SELECT string_agg(b.metode || ' · ' || b.status, ' ; ' ORDER BY b.created_at)
          FROM pembayaran b WHERE b.pesanan_id = p.pesanan_id) AS pembayaran
FROM pesanan p
ORDER BY p.tanggal_pesanan DESC, p.pesanan_id DESC;
```

## Tabel yang terlibat

| Tabel | Isi | Kunci relasi |
|---|---|---|
| `pesanan` | header pesanan: waktu, nama pemesan, jenis, meja, total, status | `pesanan_id` |
| `detail_pesanan` | baris item pesanan: jumlah, subtotal | `pesanan_id`, `menu_id` |
| `menu` | nama menu dan harga | `menu_id` |
| `pembayaran` | setiap percobaan pembayaran (Midtrans) | `pesanan_id`, `order_id` |

Relasinya: satu `pesanan` punya banyak `detail_pesanan`; satu `detail_pesanan` menunjuk satu `menu`; satu `pesanan` punya nol atau banyak `pembayaran`. Query tetap menghasilkan **satu baris per pesanan** — data yang relasinya satu-ke-banyak diubah menjadi teks ringkas lewat subquery.

## Contoh hasil

```text
 pesanan_id |       waktu       | nama_pemesan | jenis_pesanan | meja |         pesanan          | total_harga | status_pesanan |            pembayaran
------------+-------------------+--------------+---------------+------+--------------------------+-------------+----------------+-----------------------------------
          3 | 15 Dec 2026 14:57 | Rahmad       | Takeaway      |      | 1x Cilok 1 Porsi         |     5000.00 | gagal          | qris · expire
          2 | 14 Dec 2026 14:57 | Sari         | Takeaway      |      | 1x Bakso Solo Tanpa Tahu |    20000.00 | selesai        | gopay · settlement
          1 | 13 Dec 2026 14:57 | Rahmad       | Dine-in       | MO1  | 2x Bakso Solo Campur     |    40000.00 | dibayar        | qris · settlement ; qris · expire
```

Baris 1 adalah contoh paling menarik: ada **dua percobaan pembayaran** — percobaan pertama `expire`, percobaan kedua `settlement`.

## 1. Query luar: satu baris per pesanan

```sql
FROM pesanan p
```

`pesanan` adalah tabel header pesanan. Setiap baris memiliki:

| Kolom | Arti |
|---|---|
| `pesanan_id` | nomor pesanan (`#1`, `#2`, `#3`) |
| `tanggal_pesanan` | waktu pesanan dibuat (`TIMESTAMPTZ`) |
| `nama_pemesan` | nama yang diisi saat checkout |
| `jenis_pesanan` | `Dine-in` atau `Takeaway` |
| `meja` | kode meja untuk dine-in (`MO1`), `NULL` untuk takeaway |
| `total_harga` | total pesanan (`NUMERIC(10,2)`) |
| `status_pesanan` | `menunggu_pembayaran`, `dibayar`, `selesai`, `gagal`, `dibatalkan` |

`p` adalah **alias** — nama pendek untuk tabel, supaya kolom cukup ditulis `p.pesanan_id` daripada `pesanan.pesanan_id`. Alias lain (`d`, `m`, `b`) melakukan hal yang sama untuk tabel di dalam subquery.

Karena tidak ada `JOIN` di query luar, jumlah baris hasil **tepat satu per pesanan**.

## 2. `to_char(...) AS waktu` — tanggal menjadi teks yang mudah dibaca

```sql
to_char(p.tanggal_pesanan, 'DD Mon YYYY HH24:MI') AS waktu
```

`tanggal_pesanan` bertipe timestamp. `to_char` memformatnya:

| Pola | Hasil |
|---|---|
| `DD` | tanggal (`13`) |
| `Mon` | nama bulan singkat (`Dec`) |
| `YYYY` | tahun (`2026`) |
| `HH24` | jam format 24 jam |
| `MI` | menit |

Hasilnya: `13 Dec 2026 14:57`. `AS waktu` mengganti nama kolom hasil. Pengurutan tetap memakai timestamp asli (`p.tanggal_pesanan`), bukan teks hasil format.

## 3. Subquery pertama: apa yang dipesan

```sql
(SELECT string_agg(d.jumlah || 'x ' || m.nama_menu, ', ' ORDER BY d.detail_id)
   FROM detail_pesanan d LEFT JOIN menu m ON m.menu_id = d.menu_id
  WHERE d.pesanan_id = p.pesanan_id) AS pesanan
```

Ini adalah **scalar subquery**: diletakkan di posisi kolom dan mengembalikan tepat satu nilai untuk setiap baris luar. Subquery dijalankan sekali per pesanan.

### `detail_pesanan d`

Setiap baris adalah satu item dari pesanan: `jumlah` (kuantitas), `subtotal`, dan `menu_id` yang menunjuk ke item menu.

### `LEFT JOIN menu m ON m.menu_id = d.menu_id`

Menggabungkan menu untuk mendapatkan namanya. `LEFT` join berarti walaupun baris menu sudah dihapus, baris pesanan tetap muncul — `nama_menu` menjadi `NULL`, dan operator `||` melewati `NULL`, sehingga muncul `2x ` alih-alih barisnya hilang. Ini disengaja untuk riwayat: pesanan lama tidak boleh hilang hanya karena menunya dihapus.

### `WHERE d.pesanan_id = p.pesanan_id`

`p.pesanan_id` adalah id pesanan dari query luar. Inilah "korelasi" — subquery terikat pada baris luar yang sedang diproses. Tanpa klausa ini, setiap baris akan berisi seluruh item dari semua pesanan.

### `d.jumlah || 'x ' || m.nama_menu`

Menyusun label `2x Bakso Solo Campur`. Operator `||` menggabungkan teks; angka otomatis di-cast menjadi teks. `'x '` adalah teks literal.

### `string_agg(..., ', ' ORDER BY d.detail_id)`

Meringkas semua baris yang cocok menjadi **satu string teks** dengan pemisah `, `, misalnya `2x Bakso Solo Campur, 1x Es Teh`. `ORDER BY d.detail_id` di dalam `string_agg` menjaga urutan item sesuai urutan saat ditambahkan. Jika pesanan tidak punya item, `string_agg` mengembalikan `NULL` (bukan error).

## 4. Subquery kedua: bagaimana dibayar

```sql
(SELECT string_agg(b.metode || ' · ' || b.status, ' ; ' ORDER BY b.created_at)
   FROM pembayaran b WHERE b.pesanan_id = p.pesanan_id) AS pembayaran
```

Polanya sama, tetapi dari tabel `pembayaran`, yang menyimpan **setiap percobaan pembayaran**. Satu pesanan bisa punya beberapa percobaan — misalnya percobaan pertama `expire`, percobaan kedua `settlement`.

- `b.metode`: metode pembayaran (`qris`, `gopay`, dan sebagainya).
- `b.status`: status dari Midtrans (`expire`, `settlement`, `pending`, dan sebagainya).
- `ORDER BY b.created_at`: mengurutkan percobaan dari yang paling lama, sehingga terbaca sebagai kronologi.
- Pemisah ` ; ` memisahkan antar percobaan; karakter `·` hanyalah pemisah literal di dalam teks.

Contoh hasil: `qris · settlement ; qris · expire`.

## 5. Kolom biasa: total dan status pesanan

```sql
p.total_harga,
p.status_pesanan
```

`total_harga` diambil dari header pesanan (bukan dijumlah ulang dari detail item). Bertipe `NUMERIC`, sehingga tidak ada pembulatan yang mengejutkan.

`status_pesanan` adalah status pesanan, **terpisah** dari status pembayaran:

| Konsep | Contoh nilai | Arti |
|---|---|---|
| Status pesanan | `dibayar`, `selesai`, `gagal` | siklus hidup pesanan |
| Status pembayaran | `settlement`, `expire`, `pending` | yang diberitahukan Midtrans |

Sebuah pesanan bisa berstatus `dibayar` sementara di riwayat pembayarannya masih ada percobaan `expire` sebelumnya.

## 6. `ORDER BY p.tanggal_pesanan DESC, p.pesanan_id DESC`

Mengurutkan hasil akhir:

- `DESC` pada tanggal: pesanan terbaru tampil paling atas.
- Kunci kedua `p.pesanan_id DESC` memecah seri saat dua pesanan dibuat pada detik yang sama — id lebih besar berarti lebih baru, sehingga urutan tetap deterministik.

## 7. Kenapa bukan JOIN biasa?

Jika `pesanan` di-JOIN langsung ke `detail_pesanan` dan `pembayaran` dalam satu `FROM`:

```text
pesanan (1 baris) x detail_pesanan (2 item) x pembayaran (2 percobaan)
= 4 baris hasil untuk satu pesanan yang sama
```

Akibatnya `total_harga` ikut dihitung empat kali. Dua subquery berkorelasi menjaga query luar tetap **satu baris per pesanan**, sambil tetap mengumpulkan data satu-ke-banyak sebagai teks ringkas.

Konsekuensinya, setiap subquery dijalankan per baris `pesanan`. Untuk tampilan riwayat yang menampilkan 20 baris setelah filter, ini tetap ringan. Itulah sebabnya endpoint aplikasi memakai bentuk lain: lima query dengan `WHERE pesanan_id IN (...)`, tanpa subquery per baris, agar mendukung paging dan data terstruktur.

## 8. Pemetaan ke tampilan Admin

| Kolom hasil query | Kolom tabel Riwayat pesanan |
|---|---|
| `pesanan_id` | `#` |
| `waktu` | Waktu |
| `nama_pemesan` | Pemesan |
| `jenis_pesanan`, `meja` | Jenis (`Dine-in · MO1`) |
| `pesanan` | Pesanan (ringkasan item) |
| `total_harga` | Total |
| `status_pesanan` | Lencana Status |
| `pembayaran` | Bayar (percobaan terakhir diringkas) |

Endpoint `api/admin/history.php` mengembalikan data yang sama dalam bentuk terstruktur: subtotal per item, setiap pembayaran beserta waktunya, dan kontak pelanggan untuk tampilan detail baris.

## 9. Catatan saat membaca hasil di pgAdmin

Subquery mengembalikan `NULL` untuk pesanan yang belum punya item atau belum punya pembayaran. pgAdmin menampilkannya sebagai sel kosong — itu berarti "tidak ada data", bukan error.
