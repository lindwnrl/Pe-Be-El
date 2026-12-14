package ninarasa.login.exception;

/** Kesalahan umum modul login dan akun. */
public class LoginException extends Exception {

    public LoginException(String pesan) {
        super(pesan);
    }
}
