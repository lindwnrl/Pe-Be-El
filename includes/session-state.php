<?php
declare(strict_types=1);

/**
 * Server-rendered session state for the browser.
 *
 * The pages used to keep a second copy of "am I logged in / is my profile
 * complete / which table did I book" in sessionStorage. That copy started empty
 * in every new tab and drifted from the PHP session, so the UI and the server
 * could disagree. Now the only writer of that state is PHP: every page embeds
 * the result here as `window.__NINA__`, and assets/js/session.js only reads it.
 */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/reservation.php';
require_once __DIR__ . '/../api/db.php';

/**
 * @return array{
 *   loggedIn:bool,
 *   profileComplete:bool,
 *   user:array{username:string,role:string,nama:string,email:string,no_hp:string,jenis_kelamin:string,tanggal_lahir:string},
 *   seat:array{reservasi_id:int,table_id:string,capacity:int,guests:int,date:string,time:string,status:string,expires_at:?string}|null,
 *   flash:string|null
 * }
 */
function nina_session_state(): array
{
    start_session();

    $user = auth_user();
    $seat = null;

    if ($user !== null) {
        try {
            $seat = nina_active_reservation(db(), (int) ($_SESSION['pelanggan_id'] ?? 0));
        } catch (Throwable $e) {
            // A dead database must not take the whole page down; the seat simply
            // reads as absent and the booking endpoint still validates it.
            error_log('session-state: ' . $e->getMessage());
        }
    }

    return [
        'loggedIn'        => $user !== null,
        'profileComplete' => auth_profile_complete(),
        'user'            => [
            'username'      => (string) ($_SESSION['username'] ?? ''),
            'role'          => (string) ($_SESSION['role'] ?? ''),
            'nama'          => (string) ($_SESSION['nama'] ?? ''),
            'email'         => (string) ($_SESSION['email'] ?? ''),
            'no_hp'         => (string) ($_SESSION['no_hp'] ?? ''),
            'jenis_kelamin' => (string) ($_SESSION['jenis_kelamin'] ?? ''),
            'tanggal_lahir' => (string) ($_SESSION['tanggal_lahir'] ?? ''),
        ],
        'seat'            => $seat,
        'flash'           => nina_flash_take(),
    ];
}

/**
 * Print the state as a script. Call once per page, before any page script that
 * reads session helpers.
 *
 * @param array|null $state Result of nina_session_state() when the page already
 *                          built it (avoids a second reservation lookup).
 */
function nina_session_state_script(?array $state = null): void
{
    $json = json_encode(
        $state ?? nina_session_state(),
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );

    echo '<script>window.__NINA__ = ' . $json . ';</script>' . "\n";
}
