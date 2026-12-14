package ninarasa.login;

/** Akun staf yang lagi-lagi bisa masuk ke halaman admin. */
public class Admin extends Akun {

    public Admin(int id, String username, String password) {
        super(id, username, password);
    }

    @Override
    public String peran() {
        return "admin";
    }

    @Override
    public int minimalPanjangPassword() {
        return 8;
    }
}
