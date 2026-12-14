package ninarasa.login;

import java.nio.charset.StandardCharsets;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.security.SecureRandom;
import java.util.Base64;

/**
 * Hash password sederhana: SHA-256 dengan salt per akun.
 *
 * <p>Di PHP hashing terjadi di PostgreSQL lewat pgcrypto (bcrypt). Di Java
 * murni kita memakai MessageDigest; yang penting adalah password asli tidak
 * pernah disimpan dan verifikasi memakai perbandingan waktu-konstan.</p>
 */
public final class Password {

    private static final SecureRandom ACAK = new SecureRandom();

    private Password() {
    }

    public static String hash(String password) {
        byte[] salt = new byte[16];
        ACAK.nextBytes(salt);
        return Base64.getEncoder().encodeToString(salt) + "$" + sha256(salt, password);
    }

    public static boolean cocok(String password, String tersimpan) {
        if (password == null || tersimpan == null) {
            return false;
        }

        String[] bagian = tersimpan.split("\\$", 2);
        if (bagian.length != 2) {
            return false;
        }

        byte[] salt;
        try {
            salt = Base64.getDecoder().decode(bagian[0]);
        } catch (IllegalArgumentException e) {
            return false;
        }

        byte[] dihitung = sha256(salt, password).getBytes(StandardCharsets.UTF_8);
        byte[] disimpan = bagian[1].getBytes(StandardCharsets.UTF_8);
        return MessageDigest.isEqual(dihitung, disimpan);
    }

    private static String sha256(byte[] salt, String password) {
        try {
            MessageDigest md = MessageDigest.getInstance("SHA-256");
            md.update(salt);
            byte[] hasil = md.digest(password.getBytes(StandardCharsets.UTF_8));

            StringBuilder hex = new StringBuilder(hasil.length * 2);
            for (byte b : hasil) {
                hex.append(String.format("%02x", b & 0xff));
            }
            return hex.toString();
        } catch (NoSuchAlgorithmException e) {
            throw new IllegalStateException(e);
        }
    }
}
