package ninarasa.pembayaran.exception;

/** Kesalahan umum pada modul pembayaran. */
public class PembayaranException extends Exception {

    public PembayaranException(String pesan) {
        super(pesan);
    }
}
