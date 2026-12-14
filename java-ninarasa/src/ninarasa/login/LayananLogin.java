package ninarasa.login;

import java.nio.charset.StandardCharsets;
import java.time.LocalDate;
import java.time.format.DateTimeParseException;
import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

import ninarasa.login.exception.AksesDitolakException;
import ninarasa.login.exception.LoginException;
import ninarasa.login.exception.PasswordLemahException;
import ninarasa.login.exception.UsernameTerpakaiException;

/**
 * Modul login: pendaftaran, autentikasi, manajemen akun staf, dan profil.
 */
public class LayananLogin {

    private static final String POLA_USERNAME = "^[A-Za-z0-9._-]+$";
    private static final int PANJANG_PASSWORD_MAKS = 72;

    private final Map<String, Akun> semuaAkun = new LinkedHashMap<>();
    private int nomorAkun = 1;

    /**
     * Membuat owner pertama. Di aplikasi PHP ini setara dengan INSERT SQL
     * manual, karena tidak ada halaman yang boleh membuat owner pertama.
     */
    public Owner ciptakanOwnerPertama(String username, String password) throws LoginException {
        for (Akun akun : semuaAkun.values()) {
            if (akun instanceof Owner) {
                throw new LoginException("Owner pertama sudah ada.");
            }
        }

        username = rapikan(username);
        validasiUsername(username);
        validasiPassword(password, 8);
        pastikanUsernameBaru(username);

        Owner owner = new Owner(nomorAkun++, username, password);
        semuaAkun.put(username, owner);
        return owner;
    }

    /** Pendaftaran mandiri pelanggan baru. */
    public Pelanggan daftar(String username, String password) throws LoginException {
        username = rapikan(username);
        validasiUsername(username);
        validasiPassword(password, 6);
        pastikanUsernameBaru(username);

        Pelanggan pelanggan = new Pelanggan(nomorAkun++, username, password);
        semuaAkun.put(username, pelanggan);
        return pelanggan;
    }

    /** Login dengan username atau email. */
    public Akun login(String identifier, String password) throws LoginException {
        Akun akun = cariAkun(identifier);
        if (akun == null || !akun.cocokPassword(password)) {
            throw new LoginException("Username atau password salah.");
        }
        return akun;
    }

    /** Owner membuat akun admin. Hanya owner yang boleh. */
    public Admin buatAdmin(Akun pelaku, String username, String password, String email) throws LoginException {
        return (Admin) buatStaf(pelaku, username, password, email, "admin");
    }

    /** Owner membuat akun owner lain. */
    public Owner buatOwner(Akun pelaku, String username, String password, String email) throws LoginException {
        return (Owner) buatStaf(pelaku, username, password, email, "owner");
    }

    private Akun buatStaf(Akun pelaku, String username, String password, String email, String peran)
            throws LoginException {
        if (!(pelaku instanceof Owner)) {
            throw new AksesDitolakException("Hanya owner yang dapat membuat akun staf.");
        }

        username = rapikan(username);
        validasiUsername(username);
        validasiPassword(password, 8);
        pastikanUsernameBaru(username);
        validasiEmail(email, null);

        Akun akun;
        if ("admin".equals(peran)) {
            akun = new Admin(nomorAkun++, username, password);
        } else {
            akun = new Owner(nomorAkun++, username, password);
        }

        akun.getProfil().setEmail(email.trim());
        semuaAkun.put(username, akun);
        return akun;
    }

    /** Melengkapi profil; wajib sebelum pelanggan bisa memesan. */
    public void lengkapiProfil(Akun akun, String nama, String noHp, String email,
                               String jenisKelamin, String tanggalLahir) throws LoginException {
        if (akun == null) {
            throw new LoginException("Akun tidak dikenal.");
        }

        String namaBersih = rapikan(nama);
        String hpBersih = rapikan(noHp);
        String tglBersih = rapikan(tanggalLahir);

        if (namaBersih.isEmpty()) {
            throw new LoginException("Nama wajib diisi.");
        }
        if (hpBersih.isEmpty()) {
            throw new LoginException("Nomor HP wajib diisi.");
        }

        validasiEmail(email, akun);

        if (!"laki-laki".equals(jenisKelamin) && !"perempuan".equals(jenisKelamin)) {
            throw new LoginException("Jenis kelamin tidak valid.");
        }

        try {
            LocalDate.parse(tglBersih);
        } catch (DateTimeParseException e) {
            throw new LoginException("Format tanggal lahir tidak valid (YYYY-MM-DD).");
        }

        akun.getProfil().ubah(namaBersih, hpBersih, email.trim(), jenisKelamin, tglBersih);
    }

    public Akun cariAkun(String identifier) {
        if (identifier == null) {
            return null;
        }

        Akun lewatUsername = semuaAkun.get(identifier.trim());
        if (lewatUsername != null) {
            return lewatUsername;
        }

        Akun ketemu = null;
        for (Akun akun : semuaAkun.values()) {
            if (identifier.trim().equalsIgnoreCase(akun.getProfil().getEmail())
                    && !akun.getProfil().getEmail().isBlank()) {
                if (ketemu != null) {
                    return null; // lebih dari satu akun memakai email ini: ambigu
                }
                ketemu = akun;
            }
        }
        return ketemu;
    }

    public List<Akun> semuaAkun() {
        return new ArrayList<>(semuaAkun.values());
    }

    private void validasiUsername(String username) throws LoginException {
        if (username.isEmpty()) {
            throw new LoginException("Username wajib diisi.");
        }
        if (username.length() < 3) {
            throw new LoginException("Username minimal 3 karakter.");
        }
        if (username.length() > 50) {
            throw new LoginException("Username maksimal 50 karakter.");
        }
        if (!username.matches(POLA_USERNAME)) {
            throw new LoginException(
                    "Username hanya boleh huruf, angka, titik, garis bawah, dan strip.");
        }
    }

    private void validasiPassword(String password, int minimal) throws PasswordLemahException {
        if (password == null || password.isEmpty()) {
            throw new PasswordLemahException("Password wajib diisi.");
        }
        if (password.length() < minimal) {
            throw new PasswordLemahException("Password minimal " + minimal + " karakter.");
        }
        if (password.getBytes(StandardCharsets.UTF_8).length > PANJANG_PASSWORD_MAKS) {
            throw new PasswordLemahException("Password maksimal " + PANJANG_PASSWORD_MAKS + " byte.");
        }
    }

    private void pastikanUsernameBaru(String username) throws UsernameTerpakaiException {
        if (semuaAkun.containsKey(username)) {
            throw new UsernameTerpakaiException(
                    "Username sudah terdaftar. Silakan gunakan username lain.");
        }
    }

    private void validasiEmail(String email, Akun kecuali) throws LoginException {
        String bersih = rapikan(email);
        if (bersih.isEmpty()) {
            throw new LoginException(
                    "Email wajib diisi — tanpanya akun ini tidak bisa mengatur ulang password.");
        }
        if (!bersih.matches("^[^@\\s]+@[^@\\s]+\\.[^@\\s]+$")) {
            throw new LoginException("Format email tidak valid.");
        }

        for (Akun akun : semuaAkun.values()) {
            if (akun == kecuali) {
                continue;
            }
            if (bersih.equalsIgnoreCase(akun.getProfil().getEmail())
                    && !akun.getProfil().getEmail().isBlank()) {
                throw new LoginException("Email ini sudah dipakai akun lain.");
            }
        }
    }

    private static String rapikan(String teks) {
        return teks == null ? "" : teks.trim();
    }
}
