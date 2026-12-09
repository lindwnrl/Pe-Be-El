<?php
declare(strict_types=1);

require __DIR__ . '/db.php';
require __DIR__ . '/../includes/session-boot.php';
require __DIR__ . '/../includes/auth.php';

start_session();

/**
 * Gate on auth_user(), not on the raw session key.
 *
 * auth_user() also verifies the session was opened with the account's current
 * password, so a session revoked by a reset is refused here too — reading
 * $_SESSION directly bypassed that check.
 */
function require_login(): void
{
    if (auth_user() === null) {
        json_response(['ok' => false, 'error' => 'Login diperlukan.'], 401);
    }
}

function get_pelanggan_id(): int
{
    $id = $_SESSION['pelanggan_id'] ?? 0;
    if ($id <= 0) {
        json_response(['ok' => false, 'error' => 'Profil tidak ditemukan.'], 400);
    }
    return (int) $id;
}

function fetch_profile(int $pelanggan_id): ?array
{
    $stmt = db()->prepare(
        'SELECT pelanggan_id, nama, no_hp, email, jenis_kelamin, tanggal_lahir '
        . 'FROM pelanggan WHERE pelanggan_id = :id'
    );
    $stmt->execute([':id' => $pelanggan_id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function validate_profile(array $input): array
{
    $errors = [];

    $nama          = isset($input['nama']) ? trim((string) $input['nama']) : '';
    $no_hp         = isset($input['no_hp']) ? trim((string) $input['no_hp']) : '';
    $email         = isset($input['email']) ? trim((string) $input['email']) : '';
    $jenis_kelamin = isset($input['jenis_kelamin']) ? trim((string) $input['jenis_kelamin']) : '';
    $tanggal_lahir = isset($input['tanggal_lahir']) ? trim((string) $input['tanggal_lahir']) : '';

    if ($nama === '') {
        $errors[] = 'Nama wajib diisi.';
    }
    if ($no_hp === '') {
        $errors[] = 'No. telepon wajib diisi.';
    }
    if ($email === '') {
        $errors[] = 'Email wajib diisi.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Format email tidak valid.';
    }
    if ($jenis_kelamin === '') {
        $errors[] = 'Jenis kelamin wajib dipilih.';
    } elseif (!in_array($jenis_kelamin, ['laki-laki', 'perempuan'], true)) {
        $errors[] = 'Jenis kelamin tidak valid.';
    }
    if ($tanggal_lahir === '') {
        $errors[] = 'Tanggal lahir wajib diisi.';
    } elseif (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_lahir)) {
        $errors[] = 'Format tanggal lahir tidak valid (YYYY-MM-DD).';
    } else {
        // The regex alone accepts impossible dates such as 2026-02-31, which the
        // DATE column then rejects with SQLSTATE 22008 — a 500 instead of a 400.
        [$tahun, $bulan, $hari] = array_map('intval', explode('-', $tanggal_lahir));

        if (!checkdate($bulan, $hari, $tahun)) {
            $errors[] = 'Tanggal lahir tidak ada pada kalender.';
        } elseif ($tanggal_lahir > date('Y-m-d')) {
            // "Lahir" cannot be in the future. Compared as Y-m-d strings, which
            // sorts correctly for this fixed-width format.
            $errors[] = 'Tanggal lahir tidak boleh melewati hari ini.';
        }
    }

    return [
        'errors'        => $errors,
        'nama'          => $nama,
        'no_hp'         => $no_hp,
        'email'         => $email,
        'jenis_kelamin' => $jenis_kelamin,
        'tanggal_lahir' => $tanggal_lahir,
    ];
}

require_login();
$pelanggan_id = get_pelanggan_id();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $profile = fetch_profile($pelanggan_id);
    if ($profile === null) {
        json_response(['ok' => false, 'error' => 'Profil tidak ditemukan.'], 404);
    }
    json_response(['ok' => true, 'profile' => $profile]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_json_request();

    $input   = request_input();
    $validated = validate_profile($input);

    if ($validated['errors'] !== []) {
        json_response(['ok' => false, 'error' => implode(' ', $validated['errors'])], 400);
    }

    // One account per address: the reset flow resolves an email to exactly one
    // account, so a shared address would make it ambiguous and unusable for both.
    $stmt = db()->prepare(
        'SELECT 1 FROM pelanggan WHERE lower(email) = lower(:email) AND pelanggan_id <> :id'
    );
    $stmt->execute([':email' => $validated['email'], ':id' => $pelanggan_id]);

    if ($stmt->fetchColumn() !== false) {
        json_response([
            'ok'    => false,
            'error' => 'Email ini sudah dipakai akun lain. Gunakan alamat lain.',
        ], 409);
    }

    try {
        $stmt = db()->prepare(
            'UPDATE pelanggan '
            . 'SET nama = :nama, no_hp = :no_hp, email = :email, '
            . 'jenis_kelamin = :jenis_kelamin, tanggal_lahir = :tanggal_lahir '
            . 'WHERE pelanggan_id = :id'
        );
        $stmt->execute([
            ':nama'          => $validated['nama'],
            ':no_hp'         => $validated['no_hp'],
            ':email'         => $validated['email'],
            ':jenis_kelamin' => $validated['jenis_kelamin'],
            ':tanggal_lahir' => $validated['tanggal_lahir'],
            ':id'            => $pelanggan_id,
        ]);
    } catch (PDOException $e) {
        // 23505 = the unique index caught a race between the check and the write.
        if ($e->getCode() === '23505') {
            json_response([
                'ok'    => false,
                'error' => 'Email ini sudah dipakai akun lain. Gunakan alamat lain.',
            ], 409);
        }

        error_log('profile.php: ' . $e->getMessage());
        json_response(['ok' => false, 'error' => 'Gagal menyimpan profil. Silakan coba lagi.'], 500);
    }

    // Mirror the row into the session: page guards read the profile from there,
    // so a save must not leave the server thinking it is still incomplete.
    $_SESSION['nama']          = $validated['nama'];
    $_SESSION['no_hp']         = $validated['no_hp'];
    $_SESSION['email']         = $validated['email'];
    $_SESSION['jenis_kelamin'] = $validated['jenis_kelamin'];
    $_SESSION['tanggal_lahir'] = $validated['tanggal_lahir'];

    json_response([
        'ok'       => true,
        'redirect' => auth_landing_page(),
        'profile' => [
            'pelanggan_id'  => $pelanggan_id,
            'nama'          => $validated['nama'],
            'no_hp'         => $validated['no_hp'],
            'email'         => $validated['email'],
            'jenis_kelamin' => $validated['jenis_kelamin'],
            'tanggal_lahir' => $validated['tanggal_lahir'],
        ],
    ]);
}

json_response(['ok' => false, 'error' => 'Metode tidak diizinkan.'], 405);
