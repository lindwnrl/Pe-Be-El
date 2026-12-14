package ninarasa.reservasi;

import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

/**
 * Denah meja kedai, disalin persis dari includes/tables.php di PHP:
 * MO1..MO10 dengan kapasitas masing-masing.
 */
public class DenahMeja {

    private final Map<String, Meja> daftarMeja = new LinkedHashMap<>();

    public DenahMeja() {
        tambah("MO1", 4);
        tambah("MO2", 4);
        tambah("MO3", 4);
        tambah("MO4", 6);
        tambah("MO5", 6);
        tambah("MO6", 2);
        tambah("MO7", 2);
        tambah("MO8", 4);
        tambah("MO9", 4);
        tambah("MO10", 8);
    }

    private void tambah(String id, int kapasitas) {
        daftarMeja.put(id, new Meja(id, kapasitas));
    }

    public Meja cari(String id) {
        return daftarMeja.get(id);
    }

    public List<Meja> semuaMeja() {
        return new ArrayList<>(daftarMeja.values());
    }
}
