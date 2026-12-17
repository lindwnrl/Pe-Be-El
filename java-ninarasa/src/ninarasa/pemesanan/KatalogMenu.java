package ninarasa.pemesanan;

import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

/**
 * Katalog menu: satu tanggung jawab, yaitu menyimpan dan mencari Menu.
 *
 * <p>Dipisahkan dari LayananPemesanan agar layanan tidak merangkap sebagai
 * katalog sekaligus pemroses pesanan (Single Responsibility Principle).</p>
 */
public class KatalogMenu {

    private final Map<Integer, Menu> daftarMenu = new LinkedHashMap<>();

    public void tambah(Menu menu) {
        if (menu == null) {
            throw new IllegalArgumentException("Menu tidak boleh null.");
        }
        daftarMenu.put(menu.getId(), menu);
    }

    public Menu cari(int id) {
        return daftarMenu.get(id);
    }

    public List<Menu> semua() {
        return new ArrayList<>(daftarMenu.values());
    }
}
