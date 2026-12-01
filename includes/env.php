<?php
declare(strict_types=1);

/**
 * Minimal .env loader.
 *
 * Reads KEY=VALUE lines from the repository root `.env` and puts them in the
 * environment, which is where every setting in this app is read from
 * (`getenv()`). A real environment variable always wins, so a deployed
 * configuration can never be overridden by a stray file.
 *
 * Deliberately not a general-purpose dotenv: no interpolation, no nested
 * variables, no `export` semantics beyond skipping the keyword. Quoted values
 * keep their contents verbatim, which is enough for passwords and URLs.
 *
 * `.env` is denied by `.htaccess`; never move it into a served directory.
 */
function nina_env_load(?string $path = null): void
{
    static $loaded = false;

    if ($loaded) {
        return;
    }

    $loaded = true;

    $path = $path ?? dirname(__DIR__) . '/.env';

    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);

        if ($line === '' || $line[0] === '#') {
            continue;
        }

        if (!preg_match('/^(?:export\s+)?([A-Za-z_][A-Za-z0-9_]*)\s*=\s*(.*)$/', $line, $m)) {
            continue;
        }

        $key   = $m[1];
        $value = $m[2];

        // Strip one layer of matching quotes, keeping inner characters as typed.
        if (preg_match('/^"(.*)"$/s', $value, $q) || preg_match("/^'(.*)'$/s", $value, $q)) {
            $value = $q[1];
        }

        // A real environment variable wins — but only when it carries a value.
        // An empty variable is indistinguishable from an unset one, and letting
        // it win produced a silent failure: `SMTP_USER=` in the shell shadowed
        // the address in this file, so the app reported "mail not configured"
        // while a correct value sat right here.
        $existing = getenv($key);

        if ($existing !== false && $existing !== '') {
            continue;
        }

        putenv($key . '=' . $value);
        $_ENV[$key]    = $value;
        $_SERVER[$key] = $value;
    }
}

nina_env_load();
