package ninarasa.login;

/** Induk semua akun. Peran ditentukan subclass, bukan dari input. */
public abstract class Akun {
    protected int id;
    protected String username;
    protected String passwordHash;
    protected Profil profil;

    protected Akun(int id, String username, String password) {
        this.id = id;
        this.username = username;
        this.passwordHash = Password.hash(password);
        this.profil = new Profil();
    }

    public abstract String peran();

    public abstract int minimalPanjangPassword();

    public boolean cocokPassword(String password) {
        return Password.cocok(password, passwordHash);
    }

    public boolean profilLengkap() {
        return profil.lengkap();
    }

    public int getId() {
        return id;
    }

    public String getUsername() {
        return username;
    }

    public Profil getProfil() {
        return profil;
    }
}
