<?php
declare(strict_types=1);

/**
 * Per-request bootstrap: environment, then timezone.
 *
 * Loaded by api/db.php (every endpoint) and includes/session-boot.php (every
 * page), so both sides of the application agree before anything reads a clock.
 *
 * Why the timezone is set here rather than left to php.ini: a `TIMESTAMP`
 * without time zone inherits its meaning from the session zone, and PHP's
 * default is UTC. Two processes disagreeing about "now" produced receipts that
 * printed "WIB" over UTC values. Pinning both sides makes the result independent
 * of the host's configuration.
 *
 * Deliberately self-contained: it must not depend on the mailer or the database,
 * because both include this file.
 */

require_once __DIR__ . '/env.php';

/** The zone the business runs in. Override with APP_TIMEZONE if it moves. */
function nina_timezone(): string
{
    $zone = getenv('APP_TIMEZONE');

    return $zone === false || $zone === '' ? 'Asia/Jakarta' : $zone;
}

// PHP's clock. Affects date(), DateTimeImmutable, and the mailer's Date header.
date_default_timezone_set(nina_timezone());

/**
 * What the application cannot run without.
 *
 * Key is the extension, value a function it must actually provide. Checking
 * the extension alone is not enough: a host can leave `mbstring` installed but
 * strip its functions with `disable_functions`, which fails identically.
 */
const NINA_REQUIRED_EXTENSIONS = [
    'pdo_pgsql' => '',
    'mbstring'  => 'mb_strlen',
];

/** Extensions only some mail transports use; absence is reported, never fatal. */
const NINA_OPTIONAL_EXTENSIONS = [
    'curl'    => 'curl_init',
    'openssl' => '',
];

/** True when the extension is loaded and its function is not disabled. */
function nina_extension_usable(string $extension, string $function = ''): bool
{
    if (!extension_loaded($extension)) {
        return false;
    }

    return $function === '' || function_exists($function);
}

/**
 * Which of the given extensions are unusable.
 *
 * @param  array<string,string> $extensions extension => required function
 * @return list<string>
 */
function nina_missing_extensions(array $extensions = NINA_REQUIRED_EXTENSIONS): array
{
    $missing = [];

    foreach ($extensions as $extension => $function) {
        if (!nina_extension_usable($extension, $function)) {
            $missing[] = $extension;
        }
    }

    return $missing;
}

/** True when the failing request is an API call, which must answer in JSON. */
function nina_wants_json_error(): bool
{
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);

    return str_starts_with($path, '/api/');
}

/**
 * Turn a PHP-level fatal into a response the caller can act on.
 *
 * A fatal — a missing extension, an uncaught Error, a parse failure — bypasses
 * every try/catch. With display_errors off it leaves a bare 500 and an empty
 * body, so the browser reports a generic failure and the real cause is
 * invisible. That is precisely how a host without `mbstring` looked like
 * "registration is broken": `mb_strlen()` died on line 45 of api/register.php,
 * the JSON body the page expected never arrived, and `.catch()` printed
 * "Pendaftaran gagal".
 *
 * The exception message goes to the error log, where it can be read in full;
 * the client gets a short sentence and the right content type. Nothing about
 * the server's internals is disclosed to a visitor.
 */
function nina_register_fatal_handler(): void
{
    static $registered = false;

    if ($registered) {
        return;
    }

    $registered = true;

    register_shutdown_function(static function (): void {
        $error = error_get_last();

        if ($error === null
            || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)
        ) {
            return;
        }

        error_log(sprintf(
            'nina: fatal %s in %s:%d',
            $error['message'],
            $error['file'],
            $error['line']
        ));

        // A response already on the wire cannot be given a status line, but it
        // can still be given a body: a blank page is the worst outcome.
        $json = nina_wants_json_error();

        $body = $json
            ? json_encode(
                ['ok' => false, 'error' => 'Kesalahan server. Silakan hubungi admin kedai.'],
                JSON_UNESCAPED_UNICODE
            )
            : '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8">'
                . '<title>500 - Nina Rasa</title></head><body>'
                . '<p>Terjadi kesalahan pada server. <a href="/Dashboard.php">Kembali ke beranda</a>.</p>'
                . '</body></html>';

        if (!headers_sent()) {
            http_response_code(500);
            header($json
                ? 'Content-Type: application/json; charset=utf-8'
                : 'Content-Type: text/html; charset=utf-8');
        }

        echo $body;
    });
}

nina_register_fatal_handler();
