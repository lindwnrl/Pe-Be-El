package ninarasa.login;

/** Akun pemilik kedai: satu-satunya peran yang boleh membuat akun staf. */
public class Owner extends Akun {

    public Owner(int id, String username, String password) {
        super(id, username, password);
    }

    @Override
    public String peran() {
        return "owner";
    }

    @Override
    public int minimalPanjangPassword() {
        return 8;
    }
}
