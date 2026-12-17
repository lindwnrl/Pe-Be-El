package ninarasa;

import java.util.List;

import ninarasa.login.Admin;
import ninarasa.login.Akun;
import ninarasa.login.LayananLogin;
import ninarasa.login.Owner;
import ninarasa.login.Pelanggan;
import ninarasa.login.exception.AksesDitolakException;
import ninarasa.login.exception.LoginException;
import ninarasa.pembayaran.LayananPembayaran;
import ninarasa.pembayaran.MidtransSimulasi;
import ninarasa.pembayaran.NotifikasiPembayaran;
import ninarasa.pembayaran.Pembayaran;
import ninarasa.pembayaran.exception.NotifikasiTidakSahException;
import ninarasa.pembayaran.exception.PembayaranException;
import ninarasa.pemesanan.ItemPesanan;
import ninarasa.pemesanan.JenisPesanan;
import ninarasa.pemesanan.LayananPemesanan;
import ninarasa.pemesanan.Menu;
import ninarasa.pemesanan.Pesanan;
import ninarasa.pemesanan.exception.PemesananException;
import ninarasa.pemesanan.exception.StokTidakCukupException;
import ninarasa.reservasi.DenahMeja;
import ninarasa.reservasi.LayananReservasi;
import ninarasa.reservasi.Reservasi;
import ninarasa.reservasi.exception.ReservasiException;
import ninarasa.util.Rupiah;

/**
 * Demo keempat modul sekaligus: login, reservasi kursi, pemesanan, pembayaran.
 *
 * Bentuknya mengikuti gaya Jobsheet10: satu program utama yang membuat objek,
 * memanggil method, dan mencetak hasilnya dengan System.out.println.
 */
public class Main {

    private static final String SECRET = "SIG-KEY-DEMO";

    public static void main(String[] args) throws Exception {
        new Main().jalankan();
    }

    private void jalankan() throws Exception {
        LayananLogin layananLogin = new LayananLogin();
        DenahMeja denah = new DenahMeja();
        LayananReservasi layananReservasi = new LayananReservasi(denah);
        LayananPemesanan layananPemesanan = new LayananPemesanan();
        MidtransSimulasi gateway = new MidtransSimulasi(false);
        LayananPembayaran layananPembayaran =
                new LayananPembayaran(gateway, layananPemesanan, SECRET);

        Menu bakso = new Menu(1, "Bakso Solo Campur", 20000, 10);
        Menu baksoTahu = new Menu(2, "Bakso Solo Tanpa Tahu", 20000, 8);
        Menu cilok = new Menu(3, "Cilok 1 Porsi", 5000, 20);
        Menu esTeh = new Menu(4, "Es Teh", 5000, 30);
        layananPemesanan.tambahMenu(bakso);
        layananPemesanan.tambahMenu(baksoTahu);
        layananPemesanan.tambahMenu(cilok);
        layananPemesanan.tambahMenu(esTeh);

        judul("NINA RASA - PEMROGRAMAN BERORIENTASI OBJEK (JAVA)");

        // ── 1. LOGIN ────────────────────────────────────────────────────
        bagian("1. LOGIN");

        Owner owner = layananLogin.ciptakanOwnerPertama("pemilik", "rahasia123");
        System.out.println("Owner pertama dibuat (setara INSERT SQL): "
                + owner.getUsername() + " (" + owner.peran() + ")");

        Admin admin = layananLogin.buatAdmin(owner, "kasir", "admin12345", "kasir@ninarasa.id");
        System.out.println("Admin dibuat oleh owner: "
                + admin.getUsername() + " (" + admin.peran() + ")");

        try {
            layananLogin.buatAdmin(admin, "kasir2", "admin12345", "kasir2@ninarasa.id");
        } catch (AksesDitolakException e) {
            System.out.println("Admin mencoba membuat staf -> ditolak: " + e.getMessage());
        }

        Pelanggan budi = layananLogin.daftar("budi", "rahasia123");
        System.out.println("Pelanggan mendaftar: "
                + budi.getUsername() + " (" + budi.peran() + ")");

        try {
            layananLogin.login("budi", "salah");
        } catch (LoginException e) {
            System.out.println("Login password salah -> ditolak: " + e.getMessage());
        }

        Akun masuk = layananLogin.login("budi", "rahasia123");
        System.out.println("Login berhasil: " + masuk.getUsername() + " (" + masuk.peran() + ")");

        try {
            layananPemesanan.buatPesanan(budi, JenisPesanan.TAKEAWAY,
                    List.of(new ItemPesanan(bakso, 1)), "", layananReservasi);
        } catch (PemesananException e) {
            System.out.println("Pesan sebelum profil lengkap -> ditolak: " + e.getMessage());
        }

        layananLogin.lengkapiProfil(budi, "Budi Santoso", "081234567890",
                "budi@example.com", "laki-laki", "1998-05-12");
        System.out.println("Profil Budi lengkap: " + budi.profilLengkap());

        Pelanggan sari = layananLogin.daftar("sari", "rahasia123");
        layananLogin.lengkapiProfil(sari, "Sari Dewi", "081298765432",
                "sari@example.com", "perempuan", "2000-08-21");

        Pelanggan dina = layananLogin.daftar("dina", "rahasia123");
        layananLogin.lengkapiProfil(dina, "Dina Lestari", "081311112222",
                "dina@example.com", "perempuan", "2002-03-04");

        // ── 2. RESERVASI KURSI ─────────────────────────────────────────
        bagian("2. RESERVASI KURSI");

        Reservasi r1 = layananReservasi.pesan(budi, "MO8", "", 2, "2026-12-20", "19:00");
        System.out.println("Budi memesan meja " + r1.getMeja().getId()
                + " untuk " + r1.getJumlahOrang() + " orang");
        System.out.println("Kategori meja " + r1.getMeja().getId() + ": "
                + r1.getMeja().kategori() + "; MO10: " + denah.cari("MO10").kategori()
                + " minimal " + denah.cari("MO10").minimalOrang() + " orang");

        try {
            layananReservasi.pesan(sari, "MO8", "", 2, "2026-12-20", "19:00");
        } catch (ReservasiException e) {
            System.out.println("Sari mencoba meja yang sama -> ditolak: " + e.getMessage());
        }

        Reservasi r2 = layananReservasi.pesan(budi, "MO1", "", 4, "2026-12-20", "19:00");
        System.out.println("Budi pindah ke meja " + r2.getMeja().getId()
                + "; MO8 sekarang kosong? " + (layananReservasi.aktifUntukMeja("MO8") == null));

        Reservasi r3 = layananReservasi.pesan(sari, "MO8", "", 2, "2026-12-20", "19:30");
        System.out.println("Sari sekarang memesan meja " + r3.getMeja().getId()
                + " untuk " + r3.getJumlahOrang() + " orang");

        try {
            layananReservasi.pesan(budi, "MO1", "", 5, "2026-12-20", "19:00");
        } catch (ReservasiException e) {
            System.out.println("Melebihi kapasitas -> ditolak: " + e.getMessage());
        }

        // ── 3. PEMESANAN ───────────────────────────────────────────────
        bagian("3. PEMESANAN");

        Pesanan pesananBudi = layananPemesanan.buatPesanan(
                budi, JenisPesanan.DINE_IN,
                List.of(new ItemPesanan(bakso, 2), new ItemPesanan(esTeh, 1)),
                "tanpa mie", layananReservasi);
        System.out.println("Pesanan #" + pesananBudi.getId()
                + " " + pesananBudi.getJenis().getLabel()
                + " meja " + pesananBudi.getMeja()
                + ", total " + Rupiah.format(pesananBudi.total())
                + ", status " + pesananBudi.getStatus().label());
        System.out.println("Subclass pesanan: " + pesananBudi.getClass().getSimpleName());
        System.out.println("Stok Bakso Solo Campur berkurang menjadi " + bakso.getStok());

        Pesanan pesananSari = layananPemesanan.buatPesanan(
                sari, JenisPesanan.TAKEAWAY,
                List.of(new ItemPesanan(cilok, 1)), "", layananReservasi);
        System.out.println("Pesanan #" + pesananSari.getId()
                + " " + pesananSari.getJenis().getLabel()
                + ", meja = " + pesananSari.getMeja()
                + ", MO8 dilepas? " + (layananReservasi.aktifUntukMeja("MO8") == null));

        try {
            layananPemesanan.buatPesanan(budi, JenisPesanan.TAKEAWAY,
                    List.of(new ItemPesanan(bakso, 999)), "", layananReservasi);
        } catch (StokTidakCukupException e) {
            System.out.println("Pesanan melebihi stok -> ditolak: " + e.getMessage());
        }
        System.out.println("Meja Budi masih dipegang setelah pesanan gagal? "
                + (layananReservasi.aktifUntukMeja("MO1") != null));

        try {
            layananPemesanan.buatPesanan(dina, JenisPesanan.DINE_IN,
                    List.of(new ItemPesanan(bakso, 1)), "", layananReservasi);
        } catch (PemesananException e) {
            System.out.println("Dine-in tanpa meja -> ditolak: " + e.getMessage());
        }

        Pesanan pesananDina = layananPemesanan.buatPesanan(
                dina, JenisPesanan.TAKEAWAY,
                List.of(new ItemPesanan(baksoTahu, 2)), "", layananReservasi);
        System.out.println("Pesanan #" + pesananDina.getId()
                + " milik Dina, total " + Rupiah.format(pesananDina.total())
                + ", stok Bakso Solo Tanpa Tahu = " + baksoTahu.getStok());

        // ── 4. PEMBAYARAN ──────────────────────────────────────────────
        bagian("4. PEMBAYARAN");

        Pembayaran bayarBudi = layananPembayaran.mulaiPembayaran(pesananBudi, "qris");
        System.out.println("Percobaan QRIS untuk pesanan #" + pesananBudi.getId()
                + " order_id=" + bayarBudi.getOrderId()
                + " token=" + bayarBudi.getToken());

        NotifikasiPembayaran notifBudi = notifikasi(
                bayarBudi, "settlement", "accept", SECRET);
        layananPembayaran.terimaNotifikasi(notifBudi);
        System.out.println("Setelah notifikasi settlement: pesanan="
                + pesananBudi.getStatus().label()
                + ", pembayaran=" + bayarBudi.getStatus().kode());

        layananPembayaran.terimaNotifikasi(notifBudi);
        System.out.println("Notifikasi ganda diabaikan; status tetap "
                + pesananBudi.getStatus().label());

        try {
            layananPembayaran.terimaNotifikasi(notifikasiPalsu(bayarBudi));
        } catch (NotifikasiTidakSahException e) {
            System.out.println("Tanda tangan palsu -> ditolak: " + e.getMessage());
        }

        layananPemesanan.selesaikan(admin, pesananBudi);
        System.out.println("Admin menyelesaikan pesanan #" + pesananBudi.getId()
                + ": " + pesananBudi.getStatus().label());

        Pembayaran bayarSari = layananPembayaran.mulaiPembayaran(pesananSari, "gopay");
        layananPembayaran.terimaNotifikasi(notifikasi(bayarSari, "settlement", "accept", SECRET));
        System.out.println("Pesanan #" + pesananSari.getId() + " via GoPay: "
                + pesananSari.getStatus().label());

        try {
            layananPemesanan.selesaikan(owner, pesananSari);
        } catch (PemesananException e) {
            System.out.println("Owner mencoba menyelesaikan pesanan -> ditolak: " + e.getMessage());
        }

        layananPemesanan.selesaikan(admin, pesananSari);
        System.out.println("Admin menyelesaikan pesanan #" + pesananSari.getId()
                + ": " + pesananSari.getStatus().label());

        Pembayaran percobaan1 = layananPembayaran.mulaiPembayaran(pesananDina, "qris");
        Pembayaran percobaan2 = layananPembayaran.mulaiPembayaran(pesananDina, "gopay");
        System.out.println("Pesanan #" + pesananDina.getId() + " punya dua percobaan: "
                + percobaan1.getOrderId() + " dan " + percobaan2.getOrderId());

        layananPembayaran.terimaNotifikasi(notifikasi(percobaan1, "expire", "accept", SECRET));
        System.out.println("Percobaan pertama expire; pesanan masih "
                + pesananDina.getStatus().label());

        layananPembayaran.terimaNotifikasi(notifikasi(percobaan2, "expire", "accept", SECRET));
        System.out.println("Semua percobaan expire -> pesanan " + pesananDina.getStatus().label()
                + ", stok Bakso Solo Tanpa Tahu kembali ke " + baksoTahu.getStok());

        layananPembayaran.terimaNotifikasi(notifikasi(percobaan2, "expire", "accept", SECRET));
        System.out.println("Expire ganda tidak mengembalikan stok dua kali: "
                + baksoTahu.getStok());

        try {
            layananPembayaran.mulaiPembayaran(pesananDina, "qris");
        } catch (PembayaranException e) {
            System.out.println("Bayar ulang pesanan gagal -> ditolak: " + e.getMessage());
        }

        // Refund: pesanan sudah dibayar lalu diretur.
        Pesanan pesananRefund = layananPemesanan.buatPesanan(
                dina, JenisPesanan.TAKEAWAY,
                List.of(new ItemPesanan(cilok, 1)), "", layananReservasi);
        Pembayaran bayarRefund = layananPembayaran.mulaiPembayaran(pesananRefund, "qris");
        layananPembayaran.terimaNotifikasi(notifikasi(bayarRefund, "settlement", "accept", SECRET));
        System.out.println("Pesanan #" + pesananRefund.getId() + " dibayar: "
                + pesananRefund.getStatus().label());
        layananPembayaran.terimaNotifikasi(notifikasi(bayarRefund, "refund", "accept", SECRET));
        System.out.println("Setelah refund: pesanan " + pesananRefund.getStatus().label()
                + ", pembayaran " + bayarRefund.getStatus().kode());

        // ── RINGKASAN ──────────────────────────────────────────────────
        bagian("RINGKASAN");
        for (Pesanan p : layananPemesanan.semuaPesanan()) {
            System.out.println("Pesanan #" + p.getId()
                    + " | " + p.getJenis().getLabel()
                    + " | " + p.getStatus().label()
                    + " | " + Rupiah.format(p.total()));
        }
        System.out.println("Stok akhir: bakso=" + bakso.getStok()
                + ", baksoTahu=" + baksoTahu.getStok()
                + ", cilok=" + cilok.getStok()
                + ", esTeh=" + esTeh.getStok());
    }

    private static NotifikasiPembayaran notifikasi(Pembayaran pembayaran, String statusMidtrans,
                                                   String fraudStatus, String secret) {
        String gross = pembayaran.getJumlah().setScale(2).toPlainString();
        String signature = LayananPembayaran.tandaTangan(
                pembayaran.getOrderId(), "200", gross, secret);
        return new NotifikasiPembayaran(
                pembayaran.getOrderId(), "200", gross,
                statusMidtrans, fraudStatus, pembayaran.getMetode(),
                "tx-" + pembayaran.getOrderId(), signature);
    }

    private static NotifikasiPembayaran notifikasiPalsu(Pembayaran pembayaran) {
        String gross = pembayaran.getJumlah().setScale(2).toPlainString();
        return new NotifikasiPembayaran(
                pembayaran.getOrderId(), "200", gross,
                "settlement", "accept", pembayaran.getMetode(),
                "tx-palsu", "tanda-tangan-palsu");
    }

    private static void judul(String teks) {
        System.out.println("==================================================");
        System.out.println(teks);
        System.out.println("==================================================");
    }

    private static void bagian(String teks) {
        System.out.println();
        System.out.println("--- " + teks + " ---");
    }
}
