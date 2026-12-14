package ninarasa.login;

/** Akun pelanggan biasa, dibuat lewat pendaftaran mandiri. */
public class Pelanggan extends Akun {

    public Pelanggan(int id, String username, String password) {
        super(id, username, password);
    }

    @Override
    public String peran() {
        return "pengguna";
    }

    @Override
    public int minimalPanjangPassword() {
        return 6;
    }
}
