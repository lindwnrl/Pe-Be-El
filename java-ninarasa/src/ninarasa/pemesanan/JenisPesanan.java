package ninarasa.pemesanan;

/** Cara pesanan diambil: makan di tempat atau dibawa pulang. */
public enum JenisPesanan {
    DINE_IN("Dine-in"),
    TAKEAWAY("Takeaway");

    private final String label;

    JenisPesanan(String label) {
        this.label = label;
    }

    public String getLabel() {
        return label;
    }
}
