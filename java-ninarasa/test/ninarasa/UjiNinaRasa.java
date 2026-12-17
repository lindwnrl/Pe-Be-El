package ninarasa;

import java.math.BigDecimal;
import java.util.List;

import ninarasa.login.Admin;
import ninarasa.login.Akun;
import ninarasa.login.LayananLogin;
import ninarasa.login.Owner;
import ninarasa.login.Pelanggan;
import ninarasa.login.exception.AksesDitolakException;
import ninarasa.login.exception.LoginException;
import ninarasa.login.exception.PasswordLemahException;
import ninarasa.login.exception.UsernameTerpakaiException;
import ninarasa.pembayaran.LayananPembayaran;
import ninarasa.pembayaran.MidtransSimulasi;
import ninarasa.pembayaran.NotifikasiPembayaran;
import ninarasa.pembayaran.Pembayaran;
import ninarasa.pembayaran.StatusPembayaran;
import ninarasa.pembayaran.exception.NotifikasiTidakSahException;
import ninarasa.pembayaran.exception.PembayaranException;
import ninarasa.pemesanan.ItemPesanan;
import ninarasa.pemesanan.JenisPesanan;
import ninarasa.pemesanan.LayananPemesanan;
import ninarasa.pemesanan.Menu;
import ninarasa.pemesanan.Pesanan;
import ninarasa.pemesanan.PesananDineIn;
import ninarasa.pemesanan.PesananTakeaway;
import ninarasa.pemesanan.StatusPesanan;
import ninarasa.pemesanan.exception.PemesananException;
import ninarasa.pemesanan.exception.StokTidakCukupException;
import ninarasa.reservasi.DenahMeja;
import ninarasa.reservasi.LayananReservasi;
import ninarasa.reservasi.Reservasi;
import ninarasa.reservasi.exception.ReservasiException;

/**
 * Uji tanpa JUnit: cukup jalankan main, keluar kode 1 bila ada yang gagal.
 */
public class UjiNinaRasa {

    private static final String SECRET = "SIG-TEST";
    private static int lulus = 0;
    private static int gagal = 0;

    @FunctionalInterface
    interface Aksi {
        void jalankan() throws Exception;
    }

    public static void main(String[] args) throws Exception {
        ujiLogin();
        ujiReservasi();
        ujiPemesanan();
        ujiPembayaran();

        System.out.println();
        System.out.println("  LULUS: " + lulus + "   GAGAL: " + gagal);
        if (gagal > 0) {
            System.exit(1);
        }
    }

    private static void ujiLogin() throws Exception {
        System.out.println("== LOGIN ==");
        LayananLogin layanan = new LayananLogin();
        Owner owner = layanan.ciptakanOwnerPertama("pemilik", "rahasia123");

        cek(owner.peran().equals("owner"), "owner pertama berperan owner");
        cek(layanan.login("pemilik", "rahasia123") == owner, "login owner dengan password benar");
        harusGagal("login password salah ditolak", LoginException.class,
                () -> layanan.login("pemilik", "salah"));
        harusGagal("owner pertama kedua ditolak", LoginException.class,
                () -> layanan.ciptakanOwnerPertama("pemilik2", "rahasia123"));
        harusGagal("password owner < 8 ditolak", PasswordLemahException.class,
                () -> new LayananLogin().ciptakanOwnerPertama("pemi", "1234567"));

        Admin admin = layanan.buatAdmin(owner, "kasir", "admin12345", "kasir@ninarasa.id");
        cek(admin.peran().equals("admin"), "owner dapat membuat admin");
        harusGagal("admin tidak dapat membuat staf", AksesDitolakException.class,
                () -> layanan.buatAdmin(admin, "kasir2", "admin12345", "kasir2@ninarasa.id"));
        harusGagal("email staf ganda ditolak", LoginException.class,
                () -> layanan.buatAdmin(owner, "kasir2", "admin12345", "kasir@ninarasa.id"));
        harusGagal("username dengan spasi ditolak", LoginException.class,
                () -> layanan.daftar("bad name", "rahasia123"));
        harusGagal("username < 3 karakter ditolak", LoginException.class,
                () -> layanan.daftar("ab", "rahasia123"));
        harusGagal("password pelanggan < 6 ditolak", PasswordLemahException.class,
                () -> layanan.daftar("pendek", "12345"));

        Pelanggan budi = layanan.daftar("budi", "rahasia123");
        cek(budi.peran().equals("pengguna"), "pelanggan baru berperan pengguna");
        harusGagal("username ganda ditolak", UsernameTerpakaiException.class,
                () -> layanan.daftar("budi", "rahasia123"));

        cek(!budi.profilLengkap(), "pelanggan baru belum punya profil lengkap");
        harusGagal("jenis kelamin tidak valid ditolak", LoginException.class,
                () -> layanan.lengkapiProfil(budi, "Budi", "0812", "budi@example.com",
                        "Laki-laki", "2000-01-01"));
        harusGagal("tanggal lahir tidak valid ditolak", LoginException.class,
                () -> layanan.lengkapiProfil(budi, "Budi", "0812", "budi@example.com",
                        "laki-laki", "2026-02-31"));
        layanan.lengkapiProfil(budi, "Budi", "0812", "budi@example.com",
                "laki-laki", "2000-01-01");
        cek(budi.profilLengkap(), "profil lengkap setelah diisi");
        cek(layanan.login("budi@example.com", "rahasia123") == budi,
                "login dengan email berhasil");
    }

    private static void ujiReservasi() throws Exception {
        System.out.println();
        System.out.println("== RESERVASI KURSI ==");

        LayananLogin ll = new LayananLogin();
        Owner owner = ll.ciptakanOwnerPertama("pemilik", "rahasia123");
        Pelanggan p1 = ll.daftar("budi", "rahasia123");
        Pelanggan p2 = ll.daftar("sari", "rahasia123");
        Pelanggan kosong = ll.daftar("dina", "rahasia123");
        ll.lengkapiProfil(p1, "Budi", "0811", "budi@x.id", "laki-laki", "2000-01-01");
        ll.lengkapiProfil(p2, "Sari", "0812", "sari@x.id", "perempuan", "2000-01-01");

        DenahMeja denah = new DenahMeja();
        LayananReservasi sr = new LayananReservasi(denah);

        cek(denah.semuaMeja().size() == 10, "denah punya 10 meja");
        cek(denah.cari("MO10").getKapasitas() == 8, "MO10 berkapasitas 8");
        cek(denah.cari("MO10").kategori().equals("VIP"), "MO10 adalah meja VIP");
        harusGagal("VIP minimal 4 orang ditolak", ReservasiException.class,
                () -> sr.pesan(p1, "MO10", "", 2, "2026-12-20", "19:00"));

        harusGagal("meja tidak dikenal ditolak", ReservasiException.class,
                () -> sr.pesan(p1, "MO99", "", 2, "2026-12-20", "19:00"));
        harusGagal("melebihi kapasitas ditolak", ReservasiException.class,
                () -> sr.pesan(p1, "MO7", "", 3, "2026-12-20", "19:00"));
        harusGagal("tanggal tidak valid ditolak", ReservasiException.class,
                () -> sr.pesan(p1, "MO1", "", 2, "2026-13-40", "19:00"));
        harusGagal("waktu tidak valid ditolak", ReservasiException.class,
                () -> sr.pesan(p1, "MO1", "", 2, "2026-12-20", "25:99"));
        harusGagal("nama kosong ditolak", ReservasiException.class,
                () -> sr.pesan(kosong, "MO1", "", 2, "2026-12-20", "19:00"));

        Reservasi r1 = sr.pesan(p1, "MO8", "", 2, "2026-12-20", "19:00");
        cek(r1.getMeja().getId().equals("MO8") && r1.aktif(), "reservasi meja tersimpan aktif");
        cek(sr.aktifUntuk(p1) == r1, "aktifUntuk mengembalikan reservasi pelanggan");
        harusGagal("meja yang sama oleh pelanggan lain ditolak", ReservasiException.class,
                () -> sr.pesan(p2, "MO8", "", 2, "2026-12-20", "19:00"));

        Reservasi rUlang = sr.pesan(p1, "MO8", "Nama Baru", 3, "2026-12-21", "18:00");
        cek(rUlang == r1 && r1.getJumlahOrang() == 3
                        && r1.getNamaPemesan().equals("Nama Baru"),
                "booking ulang meja yang sama memperbarui baris yang sama");

        Reservasi r2 = sr.pesan(p1, "MO1", "", 4, "2026-12-20", "19:00");
        cek(r2 != r1 && !r1.aktif() && r2.aktif(), "pindah meja melepas reservasi lama");
        cek(sr.aktifUntukMeja("MO8") == null, "meja lama kosong kembali");

        Reservasi r3 = sr.pesan(p2, "MO8", "", 2, "2026-12-20", "19:00");
        cek(r3.getMeja().getId().equals("MO8"), "pelanggan lain dapat mengambil meja yang dilepas");

        harusGagal("pindah ke meja orang lain ditolak", ReservasiException.class,
                () -> sr.pesan(p1, "MO8", "", 2, "2026-12-20", "19:00"));
        cek(sr.aktifUntuk(p1) == r2, "reservasi lama tetap dipegang setelah pindah gagal");

        sr.lepasKarenaTakeaway(p1);
        cek(!r2.aktif() && sr.aktifUntukMeja("MO1") == null, "takeaway melepas meja");
    }

    private static void ujiPemesanan() throws Exception {
        System.out.println();
        System.out.println("== PEMESANAN ==");

        LayananLogin ll = new LayananLogin();
        Owner owner = ll.ciptakanOwnerPertama("pemilik", "rahasia123");
        Admin admin = ll.buatAdmin(owner, "kasir", "admin12345", "kasir@ninarasa.id");
        Pelanggan p = ll.daftar("budi", "rahasia123");
        Pelanggan r = ll.daftar("dina", "rahasia123");
        ll.lengkapiProfil(p, "Budi", "0811", "budi@x.id", "laki-laki", "2000-01-01");

        DenahMeja denah = new DenahMeja();
        LayananReservasi sr = new LayananReservasi(denah);
        LayananPemesanan sp = new LayananPemesanan();
        Menu bakso = new Menu(1, "Bakso", 20000, 10);
        Menu teh = new Menu(2, "Teh", 5000, 5);
        sp.tambahMenu(bakso);
        sp.tambahMenu(teh);

        harusGagal("pesan tanpa profil lengkap ditolak", PemesananException.class,
                () -> sp.buatPesanan(r, JenisPesanan.TAKEAWAY,
                        List.of(new ItemPesanan(bakso, 1)), "", sr));
        harusGagal("pesan tanpa item ditolak", PemesananException.class,
                () -> sp.buatPesanan(p, JenisPesanan.TAKEAWAY, List.of(), "", sr));
        harusGagal("dine-in tanpa meja ditolak", PemesananException.class,
                () -> sp.buatPesanan(p, JenisPesanan.DINE_IN,
                        List.of(new ItemPesanan(bakso, 1)), "", sr));

        sr.pesan(p, "MO1", "", 2, "2026-12-20", "19:00");
        Pesanan pesanan = sp.buatPesanan(p, JenisPesanan.DINE_IN,
                List.of(new ItemPesanan(bakso, 2), new ItemPesanan(teh, 1)), "pedas", sr);

        cek(pesanan.getStatus() == StatusPesanan.MENUNGGU_PEMBAYARAN, "pesanan baru menunggu pembayaran");
        cek(pesanan instanceof PesananDineIn, "dine-in memakai subclass PesananDineIn");
        cek("MO1".equals(pesanan.getMeja()), "dine-in memakai meja reservasi, bukan input");
        cek(pesanan.total().compareTo(new BigDecimal("45000")) == 0, "total dihitung dari baris");
        cek(bakso.getStok() == 8 && teh.getStok() == 4, "stok berkurang sesuai jumlah");

        harusGagal("melebihi stok ditolak", StokTidakCukupException.class,
                () -> sp.buatPesanan(p, JenisPesanan.TAKEAWAY,
                        List.of(new ItemPesanan(teh, 99)), "", sr));
        cek(teh.getStok() == 4, "stok tidak berubah setelah pesanan ditolak");
        cek(sr.aktifUntukMeja("MO1") != null, "meja tetap dipegang setelah pesanan ditolak");

        Pesanan takeaway = sp.buatPesanan(p, JenisPesanan.TAKEAWAY,
                List.of(new ItemPesanan(bakso, 1)), "", sr);
        cek(takeaway.getMeja() == null && takeaway.takeaway(), "takeaway tidak membawa meja");
        cek(takeaway instanceof PesananTakeaway, "takeaway memakai subclass PesananTakeaway");
        cek(sr.aktifUntukMeja("MO1") == null, "takeaway melepas meja");

        harusGagal("selesaikan pesanan belum dibayar ditolak", PemesananException.class,
                () -> sp.selesaikan(admin, takeaway));

        takeaway.ubahStatus(StatusPesanan.DIBAYAR);
        harusGagal("owner tidak dapat menyelesaikan pesanan", PemesananException.class,
                () -> sp.selesaikan(owner, takeaway));
        sp.selesaikan(admin, takeaway);
        cek(takeaway.getStatus() == StatusPesanan.SELESAI, "admin menyelesaikan pesanan dibayar");
        sp.selesaikan(admin, takeaway);
        cek(takeaway.getStatus() == StatusPesanan.SELESAI, "selesaikan idempoten");

        Pesanan gagal = sp.buatPesanan(p, JenisPesanan.TAKEAWAY,
                List.of(new ItemPesanan(bakso, 1)), "", sr);
        gagal.ubahStatus(StatusPesanan.GAGAL);
        harusGagal("selesaikan pesanan gagal ditolak", PemesananException.class,
                () -> sp.selesaikan(admin, gagal));
    }

    private static void ujiPembayaran() throws Exception {
        System.out.println();
        System.out.println("== PEMBAYARAN ==");

        LayananLogin ll = new LayananLogin();
        Owner owner = ll.ciptakanOwnerPertama("pemilik", "rahasia123");
        Admin admin = ll.buatAdmin(owner, "kasir", "admin12345", "kasir@ninarasa.id");
        Pelanggan p = ll.daftar("budi", "rahasia123");
        ll.lengkapiProfil(p, "Budi", "0811", "budi@x.id", "laki-laki", "2000-01-01");

        DenahMeja denah = new DenahMeja();
        LayananReservasi sr = new LayananReservasi(denah);
        LayananPemesanan sp = new LayananPemesanan();
        Menu bakso = new Menu(1, "Bakso", 20000, 10);
        sp.tambahMenu(bakso);

        MidtransSimulasi gateway = new MidtransSimulasi(false);
        LayananPembayaran bayar = new LayananPembayaran(gateway, sp, SECRET);

        Pesanan pesanan = sp.buatPesanan(p, JenisPesanan.TAKEAWAY,
                List.of(new ItemPesanan(bakso, 2)), "", sr);
        cek(bakso.getStok() == 8, "stok berkurang saat pesanan dibuat");

        Pembayaran b1 = bayar.mulaiPembayaran(pesanan, "qris");
        cek(b1.getOrderId().startsWith("NR-" + pesanan.getId() + "-"),
                "order_id berpola NR-<pesanan>-<acak>");
        cek(b1.getToken() != null && b1.getToken().startsWith("SNAP-"),
                "gateway mengembalikan token");
        cek(b1.getStatus() == StatusPembayaran.PENDING, "percobaan baru berstatus pending");

        Pembayaran b2 = bayar.mulaiPembayaran(pesanan, "gopay");
        cek(!b1.getOrderId().equals(b2.getOrderId()),
                "percobaan baru punya order_id unik");

        kirim(bayar, b1, "expire", SECRET);
        cek(pesanan.getStatus() == StatusPesanan.MENUNGGU_PEMBAYARAN,
                "expire satu percobaan tidak menggagalkan pesanan yang masih pending lain");
        cek(bakso.getStok() == 8, "stok belum kembali selama masih ada percobaan pending");

        kirim(bayar, b2, "settlement", SECRET);
        cek(pesanan.getStatus() == StatusPesanan.DIBAYAR, "settlement menjadikan pesanan dibayar");
        cek(b2.getStatus() == StatusPembayaran.SETTLEMENT, "status pembayaran settlement");
        cek(b2.getPaidAt() != null, "waktu bayar tercatat");

        kirim(bayar, b2, "settlement", SECRET);
        cek(pesanan.getStatus() == StatusPesanan.DIBAYAR, "notifikasi ganda tidak mengubah status");

        harusGagal("tanda tangan salah ditolak", NotifikasiTidakSahException.class,
                () -> bayar.terimaNotifikasi(notifPalsu(b2)));
        harusGagal("nominal salah ditolak", PembayaranException.class,
                () -> bayar.terimaNotifikasi(new NotifikasiPembayaran(
                        b2.getOrderId(), "200", "1.00", "settlement", "accept",
                        "gopay", "tx", LayananPembayaran.tandaTangan(
                        b2.getOrderId(), "200", "1.00", SECRET))));

        cek(StatusPembayaran.dariMidtrans("capture", "challenge") == StatusPembayaran.PENDING,
                "capture challenge masih pending");
        cek(StatusPembayaran.dariMidtrans("capture", "accept") == StatusPembayaran.CAPTURE,
                "capture accept menjadi capture");

        sp.selesaikan(admin, pesanan);
        cek(pesanan.getStatus() == StatusPesanan.SELESAI, "admin menyelesaikan pesanan dibayar");

        // Retry & expire: stok kembali tepat satu kali.
        Pesanan pesanan2 = sp.buatPesanan(p, JenisPesanan.TAKEAWAY,
                List.of(new ItemPesanan(bakso, 3)), "", sr);
        cek(bakso.getStok() == 5, "stok turun lagi setelah pesanan kedua");
        Pembayaran x1 = bayar.mulaiPembayaran(pesanan2, "qris");
        kirim(bayar, x1, "expire", SECRET);
        cek(pesanan2.getStatus() == StatusPesanan.GAGAL, "semua percobaan expire menjadikan gagal");
        cek(bakso.getStok() == 8, "stok kembali setelah pesanan gagal");
        kirim(bayar, x1, "expire", SECRET);
        cek(bakso.getStok() == 8, "expire ganda tidak mengembalikan stok dua kali");

        harusGagal("bayar ulang pesanan gagal ditolak", PembayaranException.class,
                () -> bayar.mulaiPembayaran(pesanan2, "qris"));
        harusGagal("bayar ulang pesanan selesai ditolak", PembayaranException.class,
                () -> bayar.mulaiPembayaran(pesanan, "qris"));

        // Refund.
        Pesanan pesanan3 = sp.buatPesanan(p, JenisPesanan.TAKEAWAY,
                List.of(new ItemPesanan(bakso, 1)), "", sr);
        Pembayaran b3 = bayar.mulaiPembayaran(pesanan3, "qris");
        kirim(bayar, b3, "settlement", SECRET);
        cek(pesanan3.getStatus() == StatusPesanan.DIBAYAR, "pesanan ketiga dibayar");
        kirim(bayar, b3, "refund", SECRET);
        cek(pesanan3.getStatus() == StatusPesanan.DIBATALKAN, "refund menjadikan pesanan dibatalkan");
        cek(b3.getStatus() == StatusPembayaran.REFUND, "status pembayaran refund");

        // Gateway mati: pesanan tetap menunggu.
        Pesanan pesanan4 = sp.buatPesanan(p, JenisPesanan.TAKEAWAY,
                List.of(new ItemPesanan(bakso, 1)), "", sr);
        gateway.setPaksaGagal(true);
        harusGagal("gateway mati ditolak", PembayaranException.class,
                () -> bayar.mulaiPembayaran(pesanan4, "qris"));
        gateway.setPaksaGagal(false);
        cek(pesanan4.getStatus() == StatusPesanan.MENUNGGU_PEMBAYARAN,
                "pesanan tetap menunggu setelah gateway gagal");
    }

    private static NotifikasiPembayaran notif(Pembayaran p, String status, String secret) {
        String gross = p.getJumlah().setScale(2).toPlainString();
        String sig = LayananPembayaran.tandaTangan(p.getOrderId(), "200", gross, secret);
        return new NotifikasiPembayaran(
                p.getOrderId(), "200", gross, status, "accept",
                p.getMetode(), "tx-" + p.getOrderId(), sig);
    }

    private static NotifikasiPembayaran notifPalsu(Pembayaran p) {
        String gross = p.getJumlah().setScale(2).toPlainString();
        return new NotifikasiPembayaran(
                p.getOrderId(), "200", gross, "settlement", "accept",
                p.getMetode(), "tx-palsu", "tanda-tangan-palsu");
    }

    private static void kirim(LayananPembayaran layanan, Pembayaran p,
                              String status, String secret) throws Exception {
        layanan.terimaNotifikasi(notif(p, status, secret));
    }

    private static void cek(boolean kondisi, String nama) {
        if (kondisi) {
            lulus++;
            System.out.println("  OK   " + nama);
        } else {
            gagal++;
            System.out.println("  FAIL " + nama);
        }
    }

    private static void harusGagal(String nama, Class<? extends Exception> jenis, Aksi aksi) {
        try {
            aksi.jalankan();
            gagal++;
            System.out.println("  FAIL " + nama + " (tidak ada exception)");
        } catch (Exception e) {
            if (jenis.isInstance(e)) {
                lulus++;
                System.out.println("  OK   " + nama + " (" + e.getMessage() + ")");
            } else {
                gagal++;
                System.out.println("  FAIL " + nama + " (exception lain: " + e + ")");
            }
        }
    }
}
