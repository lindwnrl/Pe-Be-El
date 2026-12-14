package ninarasa.pembayaran;

import java.math.BigDecimal;
import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.util.ArrayList;
import java.util.HashSet;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.Set;
import java.util.UUID;

import ninarasa.pembayaran.exception.GatewayException;
import ninarasa.pembayaran.exception.NotifikasiTidakSahException;
import ninarasa.pembayaran.exception.PembayaranException;
import ninarasa.pemesanan.LayananPemesanan;
import ninarasa.pemesanan.Pesanan;
import ninarasa.pemesanan.StatusPesanan;
import ninarasa.pemesanan.exception.PemesananException;

/**
 * Modul pembayaran: membuat percobaan bayar, memverifikasi notifikasi
 * Midtrans, dan memindahkan status pesanan.
 *
 * Aturan yang sama dengan includes/midtrans.php:
 * - satu percobaan = satu order_id unik;
 * - tanda tangan SHA-512(order_id + status_code + gross_amount + secret);
 * - status pesanan dihitung ulang dari SEMUA percobaan;
 * - stok dikembalikan sekali saja ketika semua percobaan mati.
 */
public class LayananPembayaran {

    private final GatewayPembayaran gateway;
    private final LayananPemesanan layananPemesanan;
    private final String signatureSecret;

    private final Map<String, Pembayaran> byOrderId = new LinkedHashMap<>();
    private final List<Pembayaran> semuaPembayaran = new ArrayList<>();
    private final Set<Integer> stokSudahKembali = new HashSet<>();
    private int nomorPembayaran = 1;

    public LayananPembayaran(GatewayPembayaran gateway,
                             LayananPemesanan layananPemesanan,
                             String signatureSecret) {
        this.gateway = gateway;
        this.layananPemesanan = layananPemesanan;
        this.signatureSecret = signatureSecret;
    }

    /** Membuka percobaan pembayaran baru untuk pesanan yang menunggu bayar. */
    public Pembayaran mulaiPembayaran(Pesanan pesanan, String metode) throws PembayaranException {
        if (pesanan == null) {
            throw new PembayaranException("Pesanan tidak ditemukan.");
        }
        if (pesanan.getStatus() != StatusPesanan.MENUNGGU_PEMBAYARAN) {
            throw new PembayaranException("Pesanan ini tidak menunggu pembayaran.");
        }

        Pembayaran pembayaran;
        if ("qris".equalsIgnoreCase(metode)) {
            pembayaran = new PembayaranQris(nomorPembayaran++, pesanan, buatOrderId(pesanan.getId()));
        } else if ("gopay".equalsIgnoreCase(metode)) {
            pembayaran = new PembayaranGopay(nomorPembayaran++, pesanan, buatOrderId(pesanan.getId()));
        } else {
            throw new PembayaranException("Metode pembayaran tidak dikenal: " + metode);
        }

        TransaksiSnap transaksi;
        try {
            transaksi = gateway.buatTransaksi(pembayaran.getOrderId(), pembayaran.getJumlah(),
                    "Pesanan #" + pesanan.getId());
        } catch (GatewayException e) {
            throw new PembayaranException("Pembayaran gagal disiapkan: " + e.getMessage());
        }

        pembayaran.catatTransaksi(transaksi);
        byOrderId.put(pembayaran.getOrderId(), pembayaran);
        semuaPembayaran.add(pembayaran);
        return pembayaran;
    }

    /** Menerapkan satu notifikasi Midtrans yang sudah bertanda tangan. */
    public Pembayaran terimaNotifikasi(NotifikasiPembayaran notif) throws PembayaranException {
        periksaTandaTangan(notif);

        Pembayaran pembayaran = byOrderId.get(notif.getOrderId());
        if (pembayaran == null) {
            throw new PembayaranException("Transaksi tidak ditemukan: " + notif.getOrderId());
        }

        periksaNominal(notif, pembayaran);

        StatusPembayaran baru = StatusPembayaran.dariMidtrans(
                notif.getTransactionStatus(), notif.getFraudStatus());
        if (baru == null) {
            throw new PembayaranException(
                    "transaction_status tidak dikenal: " + notif.getTransactionStatus());
        }

        // Idempoten: notifikasi settlement yang datang dua kali tidak boleh
        // mengubah apa pun lagi.
        if (pembayaran.getStatus().terbayar() && baru != StatusPembayaran.REFUND) {
            return pembayaran;
        }

        pembayaran.terapkanStatus(baru, notif.getTransactionId());

        Pesanan pesanan = pembayaran.getPesanan();
        StatusPesanan statusBaru = hitungStatusPesanan(pesanan);

        if (statusBaru != pesanan.getStatus()) {
            try {
                pesanan.ubahStatus(statusBaru);
            } catch (PemesananException e) {
                throw new PembayaranException(e.getMessage());
            }
        }

        // Stok kembali sekali saja, ketika semua percobaan sudah mati.
        if (statusBaru == StatusPesanan.GAGAL && !stokSudahKembali.contains(pesanan.getId())) {
            layananPemesanan.kembalikanStok(pesanan);
            stokSudahKembali.add(pesanan.getId());
        }

        return pembayaran;
    }

    private StatusPesanan hitungStatusPesanan(Pesanan pesanan) {
        boolean adaRefund = false;
        boolean adaTerbayar = false;
        boolean adaPending = false;

        for (Pembayaran p : semuaPembayaran) {
            if (p.getPesanan() != pesanan) {
                continue;
            }
            if (p.getStatus() == StatusPembayaran.REFUND) {
                adaRefund = true;
            } else if (p.getStatus().terbayar()) {
                adaTerbayar = true;
            } else if (p.getStatus() == StatusPembayaran.PENDING) {
                adaPending = true;
            }
        }

        if (adaRefund) {
            return StatusPesanan.DIBATALKAN;
        }
        if (adaTerbayar) {
            return StatusPesanan.DIBAYAR;
        }
        if (adaPending) {
            return StatusPesanan.MENUNGGU_PEMBAYARAN;
        }
        return StatusPesanan.GAGAL;
    }

    private void periksaNominal(NotifikasiPembayaran notif, Pembayaran pembayaran)
            throws PembayaranException {
        try {
            BigDecimal kirim = new BigDecimal(notif.getGrossAmount());
            if (kirim.compareTo(pembayaran.getJumlah()) != 0) {
                throw new PembayaranException("Nominal notifikasi tidak cocok dengan pesanan.");
            }
        } catch (NumberFormatException e) {
            throw new PembayaranException("Nominal notifikasi tidak valid.");
        } catch (NullPointerException e) {
            throw new PembayaranException("Nominal notifikasi kosong.");
        }
    }

    private void periksaTandaTangan(NotifikasiPembayaran notif)
            throws NotifikasiTidakSahException {
        if (notif == null) {
            throw new NotifikasiTidakSahException("Notifikasi kosong.");
        }

        String dihitung = tandaTangan(notif.getOrderId(), notif.getStatusCode(),
                notif.getGrossAmount(), signatureSecret);
        String dikirim = notif.getSignatureKey() == null ? "" : notif.getSignatureKey();

        boolean cocok = MessageDigest.isEqual(
                dihitung.getBytes(StandardCharsets.UTF_8),
                dikirim.getBytes(StandardCharsets.UTF_8));

        if (!cocok) {
            throw new NotifikasiTidakSahException("Tanda tangan tidak valid.");
        }
    }

    /** SHA-512(order_id + status_code + gross_amount + secret), sama dengan PHP. */
    public static String tandaTangan(String orderId, String statusCode,
                                     String grossAmount, String secret) {
        try {
            MessageDigest md = MessageDigest.getInstance("SHA-512");
            byte[] data = (orderId + statusCode + grossAmount + secret)
                    .getBytes(StandardCharsets.UTF_8);
            byte[] hasil = md.digest(data);

            StringBuilder hex = new StringBuilder(hasil.length * 2);
            for (byte b : hasil) {
                hex.append(String.format("%02x", b & 0xff));
            }
            return hex.toString();
        } catch (NoSuchAlgorithmException e) {
            throw new IllegalStateException(e);
        }
    }

    private String buatOrderId(int pesananId) {
        // Unik per percobaan: tiap klik "Bayar sekarang" membuka percobaan baru.
        String acak = UUID.randomUUID().toString().replace("-", "")
                .substring(0, 8).toUpperCase(Locale.ROOT);
        return "NR-" + pesananId + "-" + acak;
    }

    public List<Pembayaran> riwayat(Pesanan pesanan) {
        List<Pembayaran> hasil = new ArrayList<>();
        for (Pembayaran pembayaran : semuaPembayaran) {
            if (pembayaran.getPesanan() == pesanan) {
                hasil.add(pembayaran);
            }
        }
        return hasil;
    }

    public Pembayaran cari(String orderId) {
        return byOrderId.get(orderId);
    }

    public List<Pembayaran> semuaPembayaran() {
        return List.copyOf(semuaPembayaran);
    }
}
