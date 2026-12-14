package ninarasa.pembayaran.exception;

/** Gateway (Midtrans) gagal dihubungi atau menolak transaksi. */
public class GatewayException extends PembayaranException {

    public GatewayException(String pesan) {
        super(pesan);
    }
}
