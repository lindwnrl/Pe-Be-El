package ninarasa.pembayaran;

import java.math.BigDecimal;

import ninarasa.pembayaran.exception.GatewayException;

/**
 * Kontrak ke penyedia pembayaran (Midtrans Snap).
 *
 * Domain tidak tahu HTTP atau kunci API; ia hanya tahu antarmuka ini. Implementasi
 * sungguhan ada di MidtransSimulasi (untuk demo ini tanpa jaringan).
 */
public interface GatewayPembayaran {

    TransaksiSnap buatTransaksi(String orderId, BigDecimal jumlah, String deskripsi)
            throws GatewayException;
}
