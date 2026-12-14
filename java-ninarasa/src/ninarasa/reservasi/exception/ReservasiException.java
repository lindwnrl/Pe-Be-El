package ninarasa.reservasi.exception;

/** Kesalahan pada pemilihan atau pemesanan meja. */
public class ReservasiException extends Exception {

    public ReservasiException(String pesan) {
        super(pesan);
    }
}
