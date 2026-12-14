package ninarasa.login.exception;

/** Username sudah dipakai akun lain. */
public class UsernameTerpakaiException extends LoginException {

    public UsernameTerpakaiException(String pesan) {
        super(pesan);
    }
}
