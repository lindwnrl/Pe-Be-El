package ninarasa.reservasi;

import java.util.List;

/**
 * Kontrak katalog meja.
 *
 * <p>Layanan reservasi hanya membutuhkan kemampuan mencari meja dan membaca
 * semua meja. Dengan interface ini, sumber denah dapat diganti (in-memory,
 * database, atau fake untuk pengujian) tanpa mengubah aturan reservasi.</p>
 */
public interface KatalogMeja {

    Meja cari(String id);

    List<Meja> semuaMeja();
}