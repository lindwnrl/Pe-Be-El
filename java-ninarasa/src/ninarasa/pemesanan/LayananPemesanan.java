package ninarasa.pemesanan;

import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

import ninarasa.login.Akun;
import ninarasa.login.Admin;
import ninarasa.login.Pelanggan;
import ninarasa.pemesanan.exception.PemesananException;
import ninarasa.pemesanan.exception.StokTidakCukupException;
import ninarasa.reservasi.PemeriksaMeja;
import ninarasa.reservasi.Reservasi;

/**
 * Modul pemesanan: pembuatan pesanan, pemotongan stok, dan penyelesaian.
 *
 * <p>Katalog menu dipisahkan ke {@link KatalogMenu}. Ketergantungan ke modul
 * reservasi memakai interface {@link PemeriksaMeja}, bukan LayananReservasi
 * konkret, sehingga aturan ini dapat diuji dengan pemeriksa palsu.</p>
 *
 * <p>Pemilihan subclass Pesanan dilakukan oleh {@link JenisPesanan}; layanan
 * tidak lagi memakai if/else untuk Dine-in vs Takeaway.</p>
 */
public class LayananPemesanan {

    private final KatalogMenu katalog;
    private final Map<Integer, Pesanan> daftarPesanan = new LinkedHashMap<>();
    private int nomorPesanan = 1;

    public LayananPemesanan() {
        this(new KatalogMenu());
    }

    public LayananPemesanan(KatalogMenu katalog) {
        if (katalog == null) {
            throw new IllegalArgumentException("Katalog menu wajib diisi.");
        }
        this.katalog = katalog;
    }

    public void tambahMenu(Menu menu) {
        katalog.tambah(menu);
    }

    public Pesanan buatPesanan(Pelanggan pelanggan, JenisPesanan jenis, List<ItemPesanan> items,
                               String catatan, PemeriksaMeja pemeriksaMeja)
            throws PemesananException {

        if (pelanggan == null) {
            throw new PemesananException("Login diperlukan.");
        }
        if (!pelanggan.profilLengkap()) {
            throw new PemesananException("Lengkapi profil Anda terlebih dahulu sebelum memesan.");
        }
        if (jenis == null) {
            throw new PemesananException("Jenis pesanan tidak dikenal.");
        }
        if (items == null || items.isEmpty()) {
            throw new PemesananException("Pesanan harus memiliki minimal satu item.");
        }
        if (pemeriksaMeja == null) {
            throw new PemesananException("Pemeriksa meja tidak tersedia.");
        }

        Reservasi reservasiAktif = pemeriksaMeja.aktifUntuk(pelanggan);

        // Aturan "butuh meja" dimiliki JenisPesanan, bukan if/else di layanan.
        String meja = null;
        if (jenis.butuhMeja()) {
            if (reservasiAktif == null) {
                throw new PemesananException("Pilih meja terlebih dahulu sebelum memesan.");
            }
            meja = reservasiAktif.getMeja().getId();
        }

        // Jumlah per menu digabung: menu yang sama bisa muncul dua kali.
        Map<Menu, Integer> totalPerMenu = new LinkedHashMap<>();
        for (ItemPesanan item : items) {
            if (item == null) {
                throw new PemesananException("Item pesanan tidak valid.");
            }
            totalPerMenu.merge(item.getMenu(), item.getJumlah(), Integer::sum);
        }

        // Validasi semua stok dulu supaya tidak ada yang terlanjur berkurang.
        for (Map.Entry<Menu, Integer> entri : totalPerMenu.entrySet()) {
            Menu menu = entri.getKey();
            int jumlah = entri.getValue();
            if (!menu.tersedia()) {
                throw new PemesananException(menu.getNama() + " sedang tidak tersedia.");
            }
            if (menu.getStok() < jumlah) {
                throw new StokTidakCukupException("Stok " + menu.getNama() + " tidak mencukupi.");
            }
        }

        for (Map.Entry<Menu, Integer> entri : totalPerMenu.entrySet()) {
            entri.getKey().kurangiStok(entri.getValue());
        }

        // JenisPesanan adalah factory: DineIn/Takeaway memilih subclass Pesanan.
        Pesanan pesanan = jenis.buat(nomorPesanan++, pelanggan, meja, catatan, items);
        daftarPesanan.put(pesanan.getId(), pesanan);

        // Takeaway melepas meja setelah pesanan berhasil dibuat, bukan sebelumnya:
        // kalau validasi gagal, pelanggan tetap memegang mejanya.
        if (jenis.melepasMeja() && reservasiAktif != null) {
            reservasiAktif.lepas();
        }

        return pesanan;
    }

    /**
     * Admin menandai pesanan yang sudah dibayar sebagai selesai (disajikan).
     * Hanya admin; owner tidak bisa.
     */
    public void selesaikan(Akun pelaku, Pesanan pesanan) throws PemesananException {
        if (!(pelaku instanceof Admin)) {
            throw new PemesananException("Hanya admin yang dapat menyelesaikan pesanan.");
        }
        if (pesanan == null) {
            throw new PemesananException("Pesanan tidak ditemukan.");
        }

        if (pesanan.getStatus() == StatusPesanan.SELESAI) {
            return;
        }
        if (pesanan.getStatus() == StatusPesanan.MENUNGGU_PEMBAYARAN) {
            throw new PemesananException("Pesanan belum dibayar, jadi belum bisa diselesaikan.");
        }
        if (pesanan.getStatus() == StatusPesanan.GAGAL) {
            throw new PemesananException("Pesanan gagal dibayar, jadi belum bisa diselesaikan.");
        }
        if (pesanan.getStatus() == StatusPesanan.DIBATALKAN) {
            throw new PemesananException("Pesanan dibatalkan, jadi belum bisa diselesaikan.");
        }

        pesanan.ubahStatus(StatusPesanan.SELESAI);
    }

    /** Mengembalikan stok semua baris pesanan ke menu masing-masing. */
    public void kembalikanStok(Pesanan pesanan) {
        Map<Menu, Integer> totalPerMenu = new LinkedHashMap<>();
        for (ItemPesanan item : pesanan.getItems()) {
            totalPerMenu.merge(item.getMenu(), item.getJumlah(), Integer::sum);
        }
        for (Map.Entry<Menu, Integer> entri : totalPerMenu.entrySet()) {
            entri.getKey().tambahStok(entri.getValue());
        }
    }

    public Menu cariMenu(int id) {
        return katalog.cari(id);
    }

    public Pesanan cariPesanan(int id) {
        return daftarPesanan.get(id);
    }

    public List<Menu> semuaMenu() {
        return katalog.semua();
    }

    public List<Pesanan> semuaPesanan() {
        return new ArrayList<>(daftarPesanan.values());
    }
}
