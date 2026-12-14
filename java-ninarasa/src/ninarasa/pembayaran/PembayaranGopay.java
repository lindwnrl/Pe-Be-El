package ninarasa.pembayaran;

import ninarasa.pemesanan.Pesanan;

/** Percobaan pembayaran lewat GoPay Midtrans. */
public class PembayaranGopay extends Pembayaran {

    public PembayaranGopay(int id, Pesanan pesanan, String orderId) {
        super(id, pesanan, orderId);
    }

    @Override
    public String getMetode() {
        return "gopay";
    }
}
