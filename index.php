<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

auth_start();

// Guests land on the public landing page; signed-in users go to wherever their
// role and profile state belong.
$target = auth_user() === null ? '/Dashboard.php' : auth_landing_page();

header('Location: ' . $target, true, 302);
exit;
