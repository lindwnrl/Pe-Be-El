package ninarasa.pembayaran;

/** Status satu percobaan pembayaran, memetakan status transaksi Midtrans. */
public enum StatusPembayaran {
    PENDING("pending"),
    CAPTURE("capture"),
    SETTLEMENT("settlement"),
    DENY("deny"),
    CANCEL("cancel"),
    EXPIRE("expire"),
    FAILURE("failure"),
    REFUND("refund");

    private final String kode;

    StatusPembayaran(String kode) {
        this.kode = kode;
    }

    public String kode() {
        return kode;
    }

    /** Uang sudah diterima (capture atau settlement). */
    public boolean terbayar() {
        return this == CAPTURE || this == SETTLEMENT;
    }

    /** Percobaan mati; stok yang ditahan boleh dikembalikan. */
    public boolean mati() {
        return this == DENY || this == CANCEL || this == EXPIRE || this == FAILURE;
    }

    /**
     * Padanan nina_midtrans_payment_status() di PHP.
     * "capture" dengan fraud_status "challenge" masih pending ditinjau.
     */
    public static StatusPembayaran dariMidtrans(String transactionStatus, String fraudStatus) {
        if (transactionStatus == null) {
            return null;
        }
        return switch (transactionStatus) {
            case "capture" -> "challenge".equals(fraudStatus) ? PENDING : CAPTURE;
            case "settlement" -> SETTLEMENT;
            case "pending" -> PENDING;
            case "deny" -> DENY;
            case "cancel" -> CANCEL;
            case "expire" -> EXPIRE;
            case "failure" -> FAILURE;
            case "refund", "partial_refund" -> REFUND;
            default -> null;
        };
    }
}
