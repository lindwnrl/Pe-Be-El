package ninarasa.login;

/** Profil dasar pelanggan dan staf, sama seperti tabel pelanggan di PHP. */
public class Profil {
    protected String nama = "";
    protected String noHp = "";
    protected String email = "";
    protected String jenisKelamin = "";
    protected String tanggalLahir = "";

    public boolean lengkap() {
        return !nama.isBlank()
                && !noHp.isBlank()
                && !email.isBlank()
                && !jenisKelamin.isBlank()
                && !tanggalLahir.isBlank();
    }

    public void ubah(String nama, String noHp, String email, String jenisKelamin, String tanggalLahir) {
        this.nama = nama == null ? "" : nama.trim();
        this.noHp = noHp == null ? "" : noHp.trim();
        this.email = email == null ? "" : email.trim();
        this.jenisKelamin = jenisKelamin == null ? "" : jenisKelamin.trim();
        this.tanggalLahir = tanggalLahir == null ? "" : tanggalLahir.trim();
    }

    public String getNama() {
        return nama;
    }

    public String getNoHp() {
        return noHp;
    }

    public String getEmail() {
        return email;
    }

    public void setEmail(String email) {
        this.email = email == null ? "" : email.trim();
    }

    public String getJenisKelamin() {
        return jenisKelamin;
    }

    public String getTanggalLahir() {
        return tanggalLahir;
    }
}
