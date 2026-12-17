package ninarasa.pemesanan;

import java.util.List;

import ninarasa.login.Pelanggan;

/**
 * Cara pesanan diambil. Setiap konstanta juga menjadi factory untuk subclass
 * Pesanan yang sesuai, sehingga layanan tidak perlu memilih konstruktor dengan
 * percabangan.
 */
public enum JenisPesanan {
    DINE_IN("Dine-in") {
        @Override
        public Pesanan buat(int id, Pelanggan pelanggan, String meja,
                            String catatan, List<ItemPesanan> items) {
            return new PesananDineIn(id, pelanggan, meja, catatan, items);
        }

        @Override
        public boolean butuhMeja() {
            return true;
        }

        @Override
        public boolean melepasMeja() {
            return false;
        }
    },
    TAKEAWAY("Takeaway") {
        @Override
        public Pesanan buat(int id, Pelanggan pelanggan, String meja,
                            String catatan, List<ItemPesanan> items) {
            return new PesananTakeaway(id, pelanggan, catatan, items);
        }

        @Override
        public boolean butuhMeja() {
            return false;
        }

        @Override
        public boolean melepasMeja() {
            return true;
        }
    };

    private final String label;

    JenisPesanan(String label) {
        this.label = label;
    }

    public String getLabel() {
        return label;
    }

    /** Membuat subclass Pesanan yang tepat untuk jenis ini. */
    public abstract Pesanan buat(int id, Pelanggan pelanggan, String meja,
                                 String catatan, List<ItemPesanan> items);

    /** Apakah jenis ini membutuhkan meja dari reservasi aktif? */
    public abstract boolean butuhMeja();

    /** Apakah pesanan ini melepas meja setelah berhasil dibuat? */
    public abstract boolean melepasMeja();
}
