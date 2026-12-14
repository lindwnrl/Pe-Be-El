package ninarasa.pemesanan;

import java.math.BigDecimal;

/** Satu baris pesanan: menu apa dan berapa porsi. */
public class ItemPesanan {
    private final Menu menu;
    private final int jumlah;

    public ItemPesanan(Menu menu, int jumlah) {
        if (menu == null) {
            throw new IllegalArgumentException("Menu wajib diisi.");
        }
        if (jumlah < 1) {
            throw new IllegalArgumentException("Jumlah item minimal 1.");
        }
        this.menu = menu;
        this.jumlah = jumlah;
    }

    public BigDecimal subtotal() {
        return menu.getHarga().multiply(BigDecimal.valueOf(jumlah));
    }

    public Menu getMenu() {
        return menu;
    }

    public int getJumlah() {
        return jumlah;
    }
}
