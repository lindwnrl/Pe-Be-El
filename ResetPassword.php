<?php
declare(strict_types=1);

/**
 * Retirement stub.
 *
 * Recovery is no longer a link: the visitor receives a six-digit code and enters
 * it on ForgotPassword.php. Any URL from an older build therefore has nothing to
 * resolve, so say so once and send the visitor where they can act.
 *
 * Kept in the router whitelist so a stale address explains itself instead of
 * returning a bare 404.
 */

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/session-boot.php';

nina_flash_set('Cara atur ulang password sudah berubah: sekarang memakai kode 6 digit, bukan tautan.');

header('Location: /ForgotPassword.php', true, 302);
exit;
