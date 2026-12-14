package ninarasa.pemesanan.exception;

/** Kesalahan umum saat membuat atau mengubah pesanan. */
public class PemesananException extends Exception {

    public PemesananException(String pesan) {
        super(pesan);
    }
}
