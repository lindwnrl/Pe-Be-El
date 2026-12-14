package ninarasa.pemesanan;

import java.math.BigDecimal;
import java.time.Instant;
import java.util.List;

import ninarasa.login.Pelanggan;
import ninarasa.pemesanan.exception.PemesananException;

/** Satu pesanan pelanggan beserta baris-barisnya. */
public class Pesanan {

    private final int id;
    private final Pelanggan pelanggan;
    private final JenisPesanan jenis;
    private final String meja;
    private final String catatan;
    private final List<ItemPesanan> items;
    private final Instant dibuatPada;
    private StatusPesanan status;

    public Pesanan(int id, Pelanggan pelanggan, JenisPesanan jenis, String meja,
                   String catatan, List<ItemPesanan> items) {
        if (id <= 0) {
            throw new IllegalArgumentException("Id pesanan harus positif.");
        }
        if (pelanggan == null) {
            throw new IllegalArgumentException("Pelanggan wajib diisi.");
        }
        if (jenis == null) {
            throw new IllegalArgumentException("Jenis pesanan wajib diisi.");
        }
        if (items == null || items.isEmpty()) {
            throw new IllegalArgumentException("Pesanan harus punya minimal satu item.");
        }

        String mejaBersih = (meja == null || meja.isBlank()) ? null : meja.trim();

        if (jenis == JenisPesanan.DINE_IN && mejaBersih == null) {
            throw new IllegalArgumentException("Pesanan Dine-in wajib punya meja.");
        }
        if (jenis == JenisPesanan.TAKEAWAY && mejaBersih != null) {
            throw new IllegalArgumentException("Pesanan Takeaway tidak boleh punya meja.");
        }

        this.id = id;
        this.pelanggan = pelanggan;
        this.jenis = jenis;
        this.meja = mejaBersih;
        this.catatan = (catatan == null || catatan.isBlank()) ? null : catatan.trim();
        this.items = List.copyOf(items);
        this.dibuatPada = Instant.now();
        this.status = StatusPesanan.MENUNGGU_PEMBAYARAN;
    }

    /** Total selalu dihitung dari baris, bukan angka yang bisa menyimpang. */
    public BigDecimal total() {
        BigDecimal total = BigDecimal.ZERO;
        for (ItemPesanan item : items) {
            total = total.add(item.subtotal());
        }
        return total;
    }

    public void ubahStatus(StatusPesanan baru) throws PemesananException {
        if (!status.bolehBerubahKe(baru)) {
            throw new PemesananException("Pesanan #" + id + " tidak bisa berpindah dari "
                    + status.label() + " ke " + (baru == null ? "null" : baru.label()) + ".");
        }
        this.status = baru;
    }

    public boolean takeaway() {
        return jenis == JenisPesanan.TAKEAWAY;
    }

    public int getId() {
        return id;
    }

    public Pelanggan getPelanggan() {
        return pelanggan;
    }

    public JenisPesanan getJenis() {
        return jenis;
    }

    /** Nomor meja, atau null untuk takeaway. */
    public String getMeja() {
        return meja;
    }

    public String getCatatan() {
        return catatan;
    }

    public List<ItemPesanan> getItems() {
        return items;
    }

    public Instant getDibuatPada() {
        return dibuatPada;
    }

    public StatusPesanan getStatus() {
        return status;
    }
}
