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
import ninarasa.reservasi.LayananReservasi;
import ninarasa.reservasi.Reservasi;

/**
 * Modul pemesanan: katalog menu, pembuatan pesanan, pemotongan stok, dan
 * penyelesaian pesanan oleh admin.
 */
public class LayananPemesanan {

    private final Map<Integer, Menu> daftarMenu = new LinkedHashMap<>();
    private final Map<Integer, Pesanan> daftarPesanan = new LinkedHashMap<>();
    private int nomorPesanan = 1;

    public void tambahMenu(Menu menu) {
        daftarMenu.put(menu.getId(), menu);
    }

    public Pesanan buatPesanan(Pelanggan pelanggan, JenisPesanan jenis, List<ItemPesanan> items,
                               String catatan, LayananReservasi layananReservasi)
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

        String meja = null;
        Reservasi reservasiAktif = layananReservasi.aktifUntuk(pelanggan);

        if (jenis == JenisPesanan.DINE_IN) {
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

        Pesanan pesanan = new Pesanan(nomorPesanan++, pelanggan, jenis, meja, catatan, items);
        daftarPesanan.put(pesanan.getId(), pesanan);

        // Takeaway melepas meja setelah pesanan berhasil dibuat, bukan sebelumnya:
        // kalau validasi gagal, pelanggan tetap memegang mejanya.
        if (jenis == JenisPesanan.TAKEAWAY && reservasiAktif != null) {
            reservasiAktif.lepas();
        }

        return pesanan;
    }

    /**
     * Admin menandai pesanan yang sudah dibayar sebagai selesai (disajikan).
     * Hanya admin; owner tidak bisa (sama seperti api/admin/orders.php).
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
        return daftarMenu.get(id);
    }

    public Pesanan cariPesanan(int id) {
        return daftarPesanan.get(id);
    }

    public List<Menu> semuaMenu() {
        return new ArrayList<>(daftarMenu.values());
    }

    public List<Pesanan> semuaPesanan() {
        return new ArrayList<>(daftarPesanan.values());
    }
}
