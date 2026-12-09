# Folder foto developer

Taruh 4 foto di sini dengan nama **persis** seperti ini:

```
assets/devs/dev-1.jpg
assets/devs/dev-2.jpg
assets/devs/dev-3.jpg
assets/devs/dev-4.jpg
```

`TheDev.html` sudah menunjuk ke nama-nama tersebut, jadi cukup salin filenya
dan halaman langsung memakainya. Tidak perlu mengubah HTML.

## Spesifikasi foto

| | |
|---|---|
| Rasio | **1 : 1** (persegi). Foto bukan persegi akan dipotong otomatis dari tengah. |
| Ukuran ideal | 600 × 600 px (atau lebih, asal persegi) |
| Format | JPG, PNG, atau WebP. Ekstensi di HTML `.jpg`, jadi paling aman pakai JPG. |
| Ukuran file | di bawah ~300 KB per foto supaya halaman tetap ringan |

## Kalau mau pakai nama lain

Ubah atribut `src` pada `<img>` di `TheDev.html`:

```html
<img src="/assets/devs/nama-file-kamu.jpg" alt="Foto Nama Developer" onerror="this.remove()">
```

`onerror="this.remove()"` membuat foto yang hilang tidak menampilkan ikon rusak —
huruf besar di tengah kartu tetap terlihat sampai foto asli dipasang.

## Mengganti nama, peran, dan warna

| Yang diubah | Di mana |
|---|---|
| Nama | `.dev__name` |
| Peran / role | `.dev__role` |
| Label pada trapezoid | `.dev__tag` |
| Huruf pengganti sebelum ada foto | `.dev__initial` |
| Warna pedestal + kaca | kelas `dev--navy` / `dev--indigo` / `dev--orange` / `dev--green` |
