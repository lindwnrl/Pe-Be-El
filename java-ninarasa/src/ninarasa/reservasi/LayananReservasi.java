package ninarasa.reservasi;

import java.time.LocalDate;
import java.time.LocalTime;
import java.time.format.DateTimeParseException;
import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

import ninarasa.login.Pelanggan;
import ninarasa.reservasi.exception.ReservasiException;

/**
 * Modul reservasi kursi.
 *
 * Aturan yang sama dengan api/reservasi.php:
 * - satu meja hanya boleh punya satu reservasi AKTIF;
 * - satu pelanggan hanya memegang satu meja; pindah meja melepas yang lama;
 * - booking ulang meja yang sama memperbarui barisnya, bukan membuat baru;
 * - jumlah orang tidak boleh kurang dari minimal orang meja (VIP minimal 4);
 * - jumlah orang tidak boleh melebihi kapasitas meja.
 *
 * Layanan bergantung pada interface {@link KatalogMeja}, bukan DenahMeja
 * konkret, sehingga sumber denah bisa diganti tanpa mengubah aturan.
 */
public class LayananReservasi implements PemeriksaMeja {

    private final KatalogMeja denah;
    private final Map<Integer, Reservasi> semuaReservasi = new LinkedHashMap<>();
    private int nomorReservasi = 1;

    public LayananReservasi(KatalogMeja denah) {
        this.denah = denah;
    }

    public Reservasi pesan(Pelanggan pelanggan, String mejaId, String namaPemesan,
                           int jumlahOrang, String tanggalTeks, String waktuTeks)
            throws ReservasiException {

        if (pelanggan == null) {
            throw new ReservasiException("Login diperlukan untuk memesan meja.");
        }

        Meja meja = denah.cari(mejaId);
        if (meja == null) {
            throw new ReservasiException("Meja tidak dikenal.");
        }

        String nama = (namaPemesan == null || namaPemesan.isBlank())
                ? pelanggan.getProfil().getNama()
                : namaPemesan.trim();
        if (nama.isBlank()) {
            throw new ReservasiException("Nama pemesan wajib diisi.");
        }

        if (jumlahOrang < 1) {
            throw new ReservasiException("Jumlah orang minimal 1.");
        }
        if (jumlahOrang < meja.minimalOrang()) {
            throw new ReservasiException("Meja " + meja.getId() + " (" + meja.kategori()
                    + ") minimal " + meja.minimalOrang() + " orang.");
        }
        if (jumlahOrang > meja.getKapasitas()) {
            throw new ReservasiException("Jumlah orang melebihi kapasitas meja " + meja.getId()
                    + " (" + meja.getKapasitas() + " kursi).");
        }

        LocalDate tanggal = bacaTanggal(tanggalTeks);
        LocalTime waktu = bacaWaktu(waktuTeks);

        Reservasi milikSendiri = aktifUntuk(pelanggan);
        Reservasi pemegang = aktifUntukMeja(mejaId);

        // Meja dipegang orang lain: tolak sebelum menyentuh reservasi lama milik
        // pelanggan ini, supaya kegagalan tidak ikut melepas mejanya.
        if (pemegang != null && pemegang != milikSendiri) {
            throw new ReservasiException("Meja " + mejaId
                    + " sedang dipakai. Silakan pilih meja lain.");
        }

        // Booking ulang meja yang sama: cukup perbarui rinciannya.
        if (milikSendiri != null && milikSendiri.getMeja().getId().equals(mejaId)) {
            milikSendiri.ubah(nama, jumlahOrang, tanggal, waktu);
            return milikSendiri;
        }

        // Pindah meja: lepas meja lama dulu, lalu buat reservasi baru.
        if (milikSendiri != null) {
            milikSendiri.lepas();
        }

        Reservasi baru = new Reservasi(nomorReservasi++, meja, pelanggan,
                nama, jumlahOrang, tanggal, waktu);
        semuaReservasi.put(baru.getId(), baru);
        return baru;
    }

    /** Meja yang sedang dipegang pelanggan ini, atau null. */
    @Override
    public Reservasi aktifUntuk(Pelanggan pelanggan) {
        if (pelanggan == null) {
            return null;
        }
        for (Reservasi reservasi : semuaReservasi.values()) {
            if (reservasi.aktif()
                    && reservasi.getPelanggan().getId() == pelanggan.getId()) {
                return reservasi;
            }
        }
        return null;
    }

    /** Reservasi aktif pada satu meja, atau null bila meja kosong. */
    public Reservasi aktifUntukMeja(String mejaId) {
        for (Reservasi reservasi : semuaReservasi.values()) {
            if (reservasi.aktif() && reservasi.getMeja().getId().equals(mejaId)) {
                return reservasi;
            }
        }
        return null;
    }

    public void lepas(Reservasi reservasi) {
        if (reservasi != null) {
            reservasi.lepas();
        }
    }

    /** Meja dilepas saat pelanggan memilih pesanan takeaway. */
    public void lepasKarenaTakeaway(Pelanggan pelanggan) {
        Reservasi reservasi = aktifUntuk(pelanggan);
        if (reservasi != null) {
            reservasi.lepas();
        }
    }

    public List<Reservasi> semuaReservasi() {
        return new ArrayList<>(semuaReservasi.values());
    }

    public KatalogMeja getDenah() {
        return denah;
    }

    private static LocalDate bacaTanggal(String teks) throws ReservasiException {
        String bersih = teks == null ? "" : teks.trim();
        if (!bersih.matches("\\d{4}-\\d{2}-\\d{2}")) {
            throw new ReservasiException("Tanggal reservasi tidak valid.");
        }
        try {
            return LocalDate.parse(bersih);
        } catch (DateTimeParseException e) {
            throw new ReservasiException("Tanggal reservasi tidak valid.");
        }
    }

    private static LocalTime bacaWaktu(String teks) throws ReservasiException {
        String bersih = teks == null ? "" : teks.trim();
        if (!bersih.matches("\\d{2}:\\d{2}")) {
            throw new ReservasiException("Waktu reservasi tidak valid.");
        }
        try {
            return LocalTime.parse(bersih);
        } catch (DateTimeParseException e) {
            throw new ReservasiException("Waktu reservasi tidak valid.");
        }
    }
}
