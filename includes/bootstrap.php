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
