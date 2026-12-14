package ninarasa.pembayaran;

/**
 * Notifikasi webhook Midtrans.
 *
 * grossAmount disimpan sebagai String, bukan angka, karena tanda tangan
 * dihitung dari teks yang dikirim Midtrans ("45000.00").
 */
public class NotifikasiPembayaran {
    private final String orderId;
    private final String statusCode;
    private final String grossAmount;
    private final String transactionStatus;
    private final String fraudStatus;
    private final String paymentType;
    private final String transactionId;
    private final String signatureKey;

    public NotifikasiPembayaran(String orderId, String statusCode, String grossAmount,
                                String transactionStatus, String fraudStatus,
                                String paymentType, String transactionId, String signatureKey) {
        this.orderId = orderId;
        this.statusCode = statusCode;
        this.grossAmount = grossAmount;
        this.transactionStatus = transactionStatus;
        this.fraudStatus = fraudStatus;
        this.paymentType = paymentType;
        this.transactionId = transactionId;
        this.signatureKey = signatureKey;
    }

    public String getOrderId() {
        return orderId;
    }

    public String getStatusCode() {
        return statusCode;
    }

    public String getGrossAmount() {
        return grossAmount;
    }

    public String getTransactionStatus() {
        return transactionStatus;
    }

    public String getFraudStatus() {
        return fraudStatus;
    }

    public String getPaymentType() {
        return paymentType;
    }

    public String getTransactionId() {
        return transactionId;
    }

    public String getSignatureKey() {
        return signatureKey;
    }
}
