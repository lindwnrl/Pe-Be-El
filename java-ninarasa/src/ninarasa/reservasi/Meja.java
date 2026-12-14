package ninarasa.reservasi;

/** Satu meja di denah kedai. */
public class Meja {
    private final String id;
    private final int kapasitas;

    public Meja(String id, int kapasitas) {
        this.id = id;
        this.kapasitas = kapasitas;
    }

    public String getId() {
        return id;
    }

    public int getKapasitas() {
        return kapasitas;
    }
}
