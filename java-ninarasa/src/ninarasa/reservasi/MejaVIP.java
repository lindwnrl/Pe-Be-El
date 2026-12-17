package ninarasa.reservasi;

/**
 * Meja VIP: aturan nyata yang berbeda dari meja reguler, yaitu minimal empat
 * orang. Ini alasan kategori ini menjadi subclass, bukan sekadar label.
 */
public class MejaVIP extends Meja {

    private static final int MINIMAL_ORANG_DEFAULT = 4;

    private final int minimalOrang;

    public MejaVIP(String id, int kapasitas) {
        this(id, kapasitas, MINIMAL_ORANG_DEFAULT);
    }

    public MejaVIP(String id, int kapasitas, int minimalOrang) {
        super(id, kapasitas);

        if (minimalOrang < 1 || minimalOrang > kapasitas) {
            throw new IllegalArgumentException(
                    "Minimal orang meja VIP harus antara 1 dan kapasitas meja.");
        }

        this.minimalOrang = minimalOrang;
    }

    @Override
    public String kategori() {
        return "VIP";
    }

    @Override
    public int minimalOrang() {
        return minimalOrang;
    }
}