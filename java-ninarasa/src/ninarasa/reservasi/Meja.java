package ninarasa.reservasi;

/**
 * Satu meja di denah kedai.
 *
 * <p>Meja adalah kelas abstrak karena setiap meja punya identitas dan
 * kapasitas, tetapi aturan minimal orang berbeda menurut kategori. Subclass
 * yang menentukan aturan itu; {@link LayananReservasi} cukup memanggil
 * {@link #minimalOrang()} tanpa mengetahui jenis meja konkretnya.</p>
 */
public abstract class Meja {
    private final String id;
    private final int kapasitas;

    protected Meja(String id, int kapasitas) {
        if (id == null || id.isBlank()) {
            throw new IllegalArgumentException("Id meja wajib diisi.");
        }
        if (kapasitas < 1) {
            throw new IllegalArgumentException("Kapasitas meja minimal 1.");
        }

        this.id = id.trim();
        this.kapasitas = kapasitas;
    }

    /** Nama kategori yang ditampilkan, misalnya "Reguler" atau "VIP". */
    public abstract String kategori();

    /** Jumlah orang paling sedikit yang boleh memesan meja ini. */
    public abstract int minimalOrang();

    public String getId() {
        return id;
    }

    public int getKapasitas() {
        return kapasitas;
    }
}