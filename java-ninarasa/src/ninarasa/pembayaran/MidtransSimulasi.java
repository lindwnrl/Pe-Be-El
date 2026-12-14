package ninarasa.pembayaran;

import java.math.BigDecimal;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

import ninarasa.pembayaran.exception.GatewayException;

/**
 * Tiruan Midtrans Snap untuk demo/pengujian tanpa jaringan.
 * Token dibentuk deterministik dari order id supaya keluaran demo bisa diulang.
 */
public class MidtransSimulasi implements GatewayPembayaran {

    private final boolean produksi;
    private boolean paksaGagal;
    private final List<String> catatan = new ArrayList<>();

    public MidtransSimulasi(boolean produksi) {
        this.produksi = produksi;
    }

    public void setPaksaGagal(boolean paksaGagal) {
        this.paksaGagal = paksaGagal;
    }

    @Override
    public TransaksiSnap buatTransaksi(String orderId, BigDecimal jumlah, String deskripsi)
            throws GatewayException {
        if (paksaGagal) {
            throw new GatewayException("Midtrans tidak dapat dihubungi (simulasi).");
        }
        if (orderId == null || orderId.isBlank()) {
            throw new GatewayException("order_id wajib diisi.");
        }
        if (jumlah == null || jumlah.signum() <= 0) {
            throw new GatewayException("Nominal transaksi harus lebih dari nol.");
        }

        String token = "SNAP-" + Integer.toHexString((orderId + "|" + jumlah.toPlainString()).hashCode())
                .toUpperCase(Locale.ROOT);
        String dasar = produksi
                ? "https://app.midtrans.com/snap/v4/redirection/"
                : "https://app.sandbox.midtrans.com/snap/v4/redirection/";

        catatan.add("buatTransaksi " + orderId + " = " + jumlah.toPlainString());
        return new TransaksiSnap(orderId, token, dasar + token);
    }

    public List<String> getCatatan() {
        return List.copyOf(catatan);
    }
}
