package ninarasa.pemesanan;

import java.math.BigDecimal;

/** Satu menu di katalog beserta harga dan stoknya. */
public class Menu {
    private final int id;
    private final String nama;
    private final BigDecimal harga;
    private int stok;

    public Menu(int id, String nama, long harga, int stok) {
        this(id, nama, BigDecimal.valueOf(harga), stok);
    }

    public Menu(int id, String nama, BigDecimal harga, int stok) {
        if (id <= 0) {
            throw new IllegalArgumentException("Id menu harus positif.");
        }
        if (nama == null || nama.isBlank()) {
            throw new IllegalArgumentException("Nama menu wajib diisi.");
        }
        if (harga == null || harga.signum() < 0) {
            throw new IllegalArgumentException("Harga menu tidak boleh negatif.");
        }
        if (stok < 0) {
            throw new IllegalArgumentException("Stok menu tidak boleh negatif.");
        }

        this.id = id;
        this.nama = nama;
        this.harga = harga;
        this.stok = stok;
    }

    public boolean tersedia() {
        return stok > 0;
    }

    public void kurangiStok(int jumlah) {
        this.stok -= jumlah;
    }

    public void tambahStok(int jumlah) {
        this.stok += jumlah;
    }

    public int getId() {
        return id;
    }

    public String getNama() {
        return nama;
    }

    public BigDecimal getHarga() {
        return harga;
    }

    public int getStok() {
        return stok;
    }
}
