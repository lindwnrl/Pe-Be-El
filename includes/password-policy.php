<?php
declare(strict_types=1);

/**
 * One password policy, used everywhere a password is set.
 *
 * Registration, staff creation and password reset all go through this, so the
 * rules cannot drift apart. They already had: staff accounts required 8
 * characters, but the reset form accepted 6 — which let an admin's password be
 * walked back down to the customer policy.
 *
 * The 72-byte ceiling is bcrypt's own limit, not a preference. Past that point
 * the hash ignores the rest of the input, so two different long passwords would
 * authenticate interchangeably.
 */

const NINA_PASSWORD_MAX_BYTES = 72;
const NINA_PASSWORD_MIN_USER = 6;
const NINA_PASSWORD_MIN_STAFF = 8;

/** Shortest password allowed for a role. */
function nina_password_min_length(string $role): int
{
    return in_array($role, ['admin', 'owner'], true)
        ? NINA_PASSWORD_MIN_STAFF
        : NINA_PASSWORD_MIN_USER;
}

/**
 * Validate a password for a role.
 *
 * @return string|null human-readable error, or null when acceptable
 */
function nina_password_error(string $password, string $role): ?string
{
    $min = nina_password_min_length($role);

    if ($password === '') {
        return 'Password wajib diisi.';
    }

    if (strlen($password) < $min) {
        return 'Password minimal ' . $min . ' karakter.';
    }

    if (strlen($password) > NINA_PASSWORD_MAX_BYTES) {
        return 'Password maksimal ' . NINA_PASSWORD_MAX_BYTES . ' karakter.';
    }

    return null;
}
