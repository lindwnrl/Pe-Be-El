package ninarasa.pemesanan.exception;

/** Stok menu tidak mencukupi jumlah yang diminta. */
public class StokTidakCukupException extends PemesananException {

    public StokTidakCukupException(String pesan) {
        super(pesan);
    }
}
