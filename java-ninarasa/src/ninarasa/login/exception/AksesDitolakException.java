package ninarasa.login.exception;

/** Pelaku tidak punya peran yang cukup untuk aksi ini. */
public class AksesDitolakException extends LoginException {

    public AksesDitolakException(String pesan) {
        super(pesan);
    }
}
