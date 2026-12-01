<?php
declare(strict_types=1);

/**
 * Session- and role-based access helpers.
 *
 * Role is read exclusively from the server-side session, which api/login.php
 * populates after verifying credentials. Never trust a request parameter.
 */

require_once __DIR__ . '/session-boot.php';

/** Start the PHP session once. */
function auth_start(): void
{
    start_session();
}

/**
 * Drop the identity from the session but keep the session itself.
 *
 * The session is kept — not destroyed — so a queued flash message still reaches
 * the next page. The id is rotated so the old one cannot be reused.
 */
function auth_forget(string $reason = ''): void
{
    auth_start();

    $flash = $_SESSION['flash'] ?? null;

    $_SESSION = [];

    if ($flash !== null) {
        $_SESSION['flash'] = $flash;
    }

    if ($reason !== '') {
        $_SESSION['flash'] = $reason;
    }

    session_regenerate_id(true);
}

/**
 * True when this session was opened with the account's current password.
 *
 * `akun.pw_version` is bumped whenever credentials change, so a reset revokes
 * every session that was signed in with the old password. Compared once per
 * request; a database outage leaves the session alone rather than logging
 * everybody out.
 */
function auth_session_current(): bool
{
    static $current = null;

    if ($current !== null) {
        return $current;
    }

    $akunId  = (int) ($_SESSION['akun_id'] ?? 0);
    $version = (int) ($_SESSION['pw_version'] ?? 0);

    try {
        require_once __DIR__ . '/../api/db.php';

        $stmt = db()->prepare('SELECT pw_version FROM akun WHERE akun_id = :id');
        $stmt->execute([':id' => $akunId]);
        $row = $stmt->fetch();

        // No row: the account was deleted out from under the session.
        $current = $row !== false && (int) $row['pw_version'] === $version;
    } catch (Throwable $e) {
        error_log('auth: could not verify the session generation: ' . $e->getMessage());

        // Fail open. A database blip must not sign every visitor out.
        $current = true;
    }

    return $current;
}

/**
 * Current authenticated user, or null.
 *
 * Null when the session is absent, or when it predates the account's current
 * password (see auth_session_current()).
 *
 * @return array{akun_id:int, username:string, role:string}|null
 */
function auth_user(): ?array
{
    auth_start();

    if (empty($_SESSION['akun_id'])) {
        return null;
    }

    if (!auth_session_current()) {
        auth_forget('Sesi Anda sudah berakhir karena password akun diubah. Silakan masuk kembali.');

        return null;
    }

    return [
        'akun_id'  => (int) $_SESSION['akun_id'],
        'username' => (string) ($_SESSION['username'] ?? ''),
        'role'     => (string) ($_SESSION['role'] ?? ''),
    ];
}

/** True when the current session belongs to an admin. */
function auth_is_admin(): bool
{
    $user = auth_user();
    return $user !== null && $user['role'] === 'admin';
}

/** True when the current session belongs to the owner. */
function auth_is_owner(): bool
{
    $user = auth_user();
    return $user !== null && $user['role'] === 'owner';
}

/** True for any role allowed to see operational data (admin or owner). */
function auth_is_staff(): bool
{
    $user = auth_user();
    return $user !== null && in_array($user['role'], ['admin', 'owner'], true);
}

/**
 * True when the signed-in account has filled every profile field the app
 * requires. Read from the server session, which api/login.php and
 * api/profile.php keep in step with the `pelanggan` row.
 */
function auth_profile_complete(): bool
{
    if (auth_user() === null) {
        return false;
    }

    foreach (['nama', 'no_hp', 'email', 'jenis_kelamin', 'tanggal_lahir'] as $field) {
        if (trim((string) ($_SESSION[$field] ?? '')) === '') {
            return false;
        }
    }

    return true;
}

/**
 * Where this account belongs after signing in.
 *
 * Staff wait for a complete profile before their console; customers go straight
 * to the menu once their profile is filled.
 */
function auth_landing_page(): string
{
    $user = auth_user();

    if ($user === null) {
        return '/Dashboard.php';
    }

    if ($user['role'] === 'admin' || $user['role'] === 'owner') {
        $console = $user['role'] === 'admin' ? '/Admin.php' : '/Owner.php';
        return auth_profile_complete() ? $console : '/Profile.php';
    }

    return auth_profile_complete() ? '/Menu.php' : '/Profile.php';
}

/** Requirement check for a page: send anonymous visitors to the login form. */
function require_login_page(): void
{
    if (auth_user() !== null) {
        return;
    }

    nina_flash_set_if_empty('Silakan masuk ke akun Anda terlebih dahulu.');
    header('Location: /Login.php', true, 302);
    exit;
}

/** Requirement check for a page: signed-in visitors skip the auth screens. */
function require_guest_page(): void
{
    if (auth_user() === null) {
        return;
    }

    header('Location: ' . auth_landing_page(), true, 302);
    exit;
}

/** Requirement check for a page: a complete profile, otherwise Profile.php. */
function require_complete_profile_page(): void
{
    require_login_page();

    if (auth_profile_complete()) {
        return;
    }

    nina_flash_set('Silakan lengkapi profil Anda terlebih dahulu sebelum melanjutkan.');
    header('Location: /Profile.php', true, 302);
    exit;
}

/**
 * Guard for JSON endpoints: emit 401/403 and stop when not an admin.
 * Requires api/db.php (for json_response) to be loaded first.
 */
function require_admin(): void
{
    $user = auth_user();

    if ($user === null) {
        json_response(['ok' => false, 'error' => 'Login diperlukan.'], 401);
    }

    if ($user['role'] !== 'admin') {
        json_response(['ok' => false, 'error' => 'Akses ditolak.'], 403);
    }
}

/** Guard for HTML pages: admins only. Signed-in others go to their own home. */
function require_admin_page(): void
{
    if (auth_is_admin()) {
        return;
    }

    if (auth_user() === null) {
        nina_flash_set_if_empty('Silakan masuk ke akun Anda terlebih dahulu.');
        header('Location: /Login.php', true, 302);
        exit;
    }

    header('Location: ' . auth_landing_page(), true, 302);
    exit;
}

/**
 * Guard for JSON endpoints that admins and the owner may both use
 * (sales reports). 401 when anonymous, 403 for everyone else.
 */
function require_staff(): void
{
    $user = auth_user();

    if ($user === null) {
        json_response(['ok' => false, 'error' => 'Login diperlukan.'], 401);
    }

    if (!in_array($user['role'], ['admin', 'owner'], true)) {
        json_response(['ok' => false, 'error' => 'Akses ditolak.'], 403);
    }
}

/** Guard for JSON endpoints: owner only. */
function require_owner(): void
{
    $user = auth_user();

    if ($user === null) {
        json_response(['ok' => false, 'error' => 'Login diperlukan.'], 401);
    }

    if ($user['role'] !== 'owner') {
        json_response(['ok' => false, 'error' => 'Akses ditolak.'], 403);
    }
}

/** Guard for HTML pages: owners only. Signed-in others go to their own home. */
function require_owner_page(): void
{
    if (auth_is_owner()) {
        return;
    }

    if (auth_user() === null) {
        nina_flash_set_if_empty('Silakan masuk ke akun Anda terlebih dahulu.');
        header('Location: /Login.php', true, 302);
        exit;
    }

    header('Location: ' . auth_landing_page(), true, 302);
    exit;
}