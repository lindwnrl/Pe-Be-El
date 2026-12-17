package ninarasa.reservasi;

import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

/**
 * Denah meja kedai, mengikuti includes/tables.php dengan satu tambahan:
 * MO10 adalah meja VIP dengan minimal empat orang. Kategori lain reguler.
 */
public class DenahMeja implements KatalogMeja {

    private final Map<String, Meja> daftarMeja = new LinkedHashMap<>();

    public DenahMeja() {
        tambah(new MejaReguler("MO1", 4));
        tambah(new MejaReguler("MO2", 4));
        tambah(new MejaReguler("MO3", 4));
        tambah(new MejaReguler("MO4", 6));
        tambah(new MejaReguler("MO5", 6));
        tambah(new MejaReguler("MO6", 2));
        tambah(new MejaReguler("MO7", 2));
        tambah(new MejaReguler("MO8", 4));
        tambah(new MejaReguler("MO9", 4));
        tambah(new MejaVIP("MO10", 8));
    }

    private void tambah(Meja meja) {
        daftarMeja.put(meja.getId(), meja);
    }

    @Override
    public Meja cari(String id) {
        return daftarMeja.get(id);
    }

    @Override
    public List<Meja> semuaMeja() {
        return new ArrayList<>(daftarMeja.values());
    }
}
