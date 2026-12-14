package ninarasa.login.exception;

/** Password tidak memenuhi aturan minimal. */
public class PasswordLemahException extends LoginException {

    public PasswordLemahException(String pesan) {
        super(pesan);
    }
}
