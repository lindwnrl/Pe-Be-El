package ninarasa.reservasi;

import java.time.Instant;
import java.time.LocalDate;
import java.time.LocalTime;

import ninarasa.login.Pelanggan;

/** Satu baris reservasi meja. Selama statusnya AKTIF, meja itu milik pelanggan ini. */
public class Reservasi {

    private final int id;
    private final Meja meja;
    private final Pelanggan pelanggan;
    private String namaPemesan;
    private int jumlahOrang;
    private LocalDate tanggal;
    private LocalTime waktu;
    private StatusReservasi status;
    private Instant dirilisPada;

    public Reservasi(int id, Meja meja, Pelanggan pelanggan, String namaPemesan,
                     int jumlahOrang, LocalDate tanggal, LocalTime waktu) {
        this.id = id;
        this.meja = meja;
        this.pelanggan = pelanggan;
        this.namaPemesan = namaPemesan;
        this.jumlahOrang = jumlahOrang;
        this.tanggal = tanggal;
        this.waktu = waktu;
        this.status = StatusReservasi.AKTIF;
    }

    /** Booking ulang meja yang sama: rinciannya diperbarui, bukan baris baru. */
    public void ubah(String namaPemesan, int jumlahOrang, LocalDate tanggal, LocalTime waktu) {
        this.namaPemesan = namaPemesan;
        this.jumlahOrang = jumlahOrang;
        this.tanggal = tanggal;
        this.waktu = waktu;
    }

    /** Melepas meja. Tidak melakukan apa-apa bila sudah dilepas sebelumnya. */
    public void lepas() {
        if (status == StatusReservasi.AKTIF) {
            status = StatusReservasi.SELESAI;
            dirilisPada = Instant.now();
        }
    }

    public boolean aktif() {
        return status == StatusReservasi.AKTIF;
    }

    public int getId() {
        return id;
    }

    public Meja getMeja() {
        return meja;
    }

    public Pelanggan getPelanggan() {
        return pelanggan;
    }

    public String getNamaPemesan() {
        return namaPemesan;
    }

    public int getJumlahOrang() {
        return jumlahOrang;
    }

    public LocalDate getTanggal() {
        return tanggal;
    }

    public LocalTime getWaktu() {
        return waktu;
    }

    public StatusReservasi getStatus() {
        return status;
    }

    public Instant getDirilisPada() {
        return dirilisPada;
    }
}
