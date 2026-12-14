package ninarasa.pemesanan;

/** Siklus hidup pesanan, sama dengan status_pesanan di PHP. */
public enum StatusPesanan {
    MENUNGGU_PEMBAYARAN("Menunggu pembayaran"),
    DIBAYAR("Dibayar"),
    SELESAI("Selesai"),
    GAGAL("Gagal"),
    DIBATALKAN("Dibatalkan");

    private final String label;

    StatusPesanan(String label) {
        this.label = label;
    }

    public String label() {
        return label;
    }

    /** Apakah pesanan boleh berpindah ke tujuan? */
    public boolean bolehBerubahKe(StatusPesanan tujuan) {
        if (tujuan == null || tujuan == this) {
            return false;
        }
        return switch (this) {
            case MENUNGGU_PEMBAYARAN -> tujuan == DIBAYAR || tujuan == GAGAL || tujuan == DIBATALKAN;
            case DIBAYAR -> tujuan == SELESAI || tujuan == DIBATALKAN;
            case SELESAI, GAGAL, DIBATALKAN -> false;
        };
    }
}
