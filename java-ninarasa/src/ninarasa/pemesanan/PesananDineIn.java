package ninarasa.pemesanan;

import java.util.List;

import ninarasa.login.Pelanggan;

/** Pesanan makan di tempat: wajib membawa meja dari reservasi aktif. */
public class PesananDineIn extends Pesanan {

    public PesananDineIn(int id, Pelanggan pelanggan, String meja,
                         String catatan, List<ItemPesanan> items) {
        super(id, pelanggan, JenisPesanan.DINE_IN, meja, catatan, items);

        if (getMeja() == null) {
            throw new IllegalArgumentException("Pesanan Dine-in wajib punya meja.");
        }
    }

    @Override
    public boolean memakaiMeja() {
        return true;
    }
}
