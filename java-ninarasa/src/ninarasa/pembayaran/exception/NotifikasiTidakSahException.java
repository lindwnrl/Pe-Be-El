package ninarasa.pembayaran.exception;

/** Notifikasi tidak lolos verifikasi tanda tangan atau tidak dikenal. */
public class NotifikasiTidakSahException extends PembayaranException {

    public NotifikasiTidakSahException(String pesan) {
        super(pesan);
    }
}
