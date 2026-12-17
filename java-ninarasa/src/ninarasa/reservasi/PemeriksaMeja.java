package ninarasa.reservasi;

import ninarasa.login.Pelanggan;

/**
 * Kontrak sempit untuk modul lain yang hanya perlu tahu meja aktif pelanggan.
 *
 * <p>Modul pemesanan memakai interface ini agar tidak bergantung pada
 * implementasi LayananReservasi secara langsung.</p>
 */
public interface PemeriksaMeja {

    Reservasi aktifUntuk(Pelanggan pelanggan);
}
