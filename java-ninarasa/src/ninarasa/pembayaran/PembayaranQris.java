package ninarasa.pembayaran;

import ninarasa.pemesanan.Pesanan;

/** Percobaan pembayaran lewat QRIS Midtrans. */
public class PembayaranQris extends Pembayaran {

    public PembayaranQris(int id, Pesanan pesanan, String orderId) {
        super(id, pesanan, orderId);
    }

    @Override
    public String getMetode() {
        return "qris";
    }
}
