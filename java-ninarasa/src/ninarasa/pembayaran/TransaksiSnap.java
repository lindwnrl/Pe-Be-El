package ninarasa.pembayaran;

/** Hasil transaksi dari gateway: token Snap dan URL redirect. */
public class TransaksiSnap {
    private final String orderId;
    private final String token;
    private final String redirectUrl;

    public TransaksiSnap(String orderId, String token, String redirectUrl) {
        this.orderId = orderId;
        this.token = token;
        this.redirectUrl = redirectUrl;
    }

    public String getOrderId() {
        return orderId;
    }

    public String getToken() {
        return token;
    }

    public String getRedirectUrl() {
        return redirectUrl;
    }
}
