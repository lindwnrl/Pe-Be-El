package ninarasa.pembayaran;

import java.math.BigDecimal;
import java.time.Instant;

import ninarasa.pemesanan.Pesanan;

/**
 * Induk semua percobaan pembayaran.
 *
 * Setiap percobaan punya orderId sendiri karena Midtrans menolak order_id yang
 * dipakai ulang — satu pesanan bisa punya beberapa percobaan.
 */
public abstract class Pembayaran {

    protected final int id;
    protected final Pesanan pesanan;
    protected final String orderId;
    protected final BigDecimal jumlah;
    protected StatusPembayaran status;
    protected String token;
    protected String redirectUrl;
    protected String transaksiId;
    protected Instant paidAt;
    protected final Instant dibuatPada;

    protected Pembayaran(int id, Pesanan pesanan, String orderId) {
        this.id = id;
        this.pesanan = pesanan;
        this.orderId = orderId;
        this.jumlah = pesanan.total();
        this.status = StatusPembayaran.PENDING;
        this.dibuatPada = Instant.now();
    }

    /** Nama metode pembayaran: "qris", "gopay". */
    public abstract String getMetode();

    protected void catatTransaksi(TransaksiSnap transaksi) {
        this.token = transaksi.getToken();
        this.redirectUrl = transaksi.getRedirectUrl();
    }

    protected void terapkanStatus(StatusPembayaran baru, String transaksiId) {
        this.status = baru;
        if (transaksiId != null) {
            this.transaksiId = transaksiId;
        }
        if (baru.terbayar() && this.paidAt == null) {
            this.paidAt = Instant.now();
        }
    }

    public boolean terbayar() {
        return status.terbayar();
    }

    public boolean mati() {
        return status.mati();
    }

    public int getId() {
        return id;
    }

    public Pesanan getPesanan() {
        return pesanan;
    }

    public String getOrderId() {
        return orderId;
    }

    public BigDecimal getJumlah() {
        return jumlah;
    }

    public StatusPembayaran getStatus() {
        return status;
    }

    public String getToken() {
        return token;
    }

    public String getRedirectUrl() {
        return redirectUrl;
    }

    public String getTransaksiId() {
        return transaksiId;
    }

    public Instant getPaidAt() {
        return paidAt;
    }

    public Instant getDibuatPada() {
        return dibuatPada;
    }
}
