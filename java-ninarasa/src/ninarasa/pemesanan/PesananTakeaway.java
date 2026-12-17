package ninarasa.pemesanan;

import java.util.List;

import ninarasa.login.Pelanggan;

/** Pesanan dibawa pulang: tidak membawa meja. */
public class PesananTakeaway extends Pesanan {

    public PesananTakeaway(int id, Pelanggan pelanggan, String catatan,
                           List<ItemPesanan> items) {
        super(id, pelanggan, JenisPesanan.TAKEAWAY, null, catatan, items);
    }

    @Override
    public boolean memakaiMeja() {
        return false;
    }
}
