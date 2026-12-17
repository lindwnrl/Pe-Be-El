package ninarasa.reservasi;

/** Meja biasa: satu orang sudah boleh memesan. */
public class MejaReguler extends Meja {

    public MejaReguler(String id, int kapasitas) {
        super(id, kapasitas);
    }

    @Override
    public String kategori() {
        return "Reguler";
    }

    @Override
    public int minimalOrang() {
        return 1;
    }
}