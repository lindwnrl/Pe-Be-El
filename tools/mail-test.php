<?php
declare(strict_types=1);

/**
 * Send one test message and print exactly what the mail server said.
 *
 *   php tools/mail-test.php you@example.com
 *
 * Run this before trusting the reset flow: it exercises the same transport,
 * credentials and From address, and reports the SMTP reply verbatim instead of
 * swallowing it. A wrong app password shows up here as the server's own 535.
 *
 * Configuration comes from the environment (or a .env file if you have one):
 *
 *   SMTP_HOST    smtp.gmail.com
 *   SMTP_PORT    587                 (587 = STARTTLS, 465 = implicit TLS)
 *   SMTP_SECURE  tls                 (tls | ssl | none)
 *   SMTP_USER    you@gmail.com
 *   SMTP_PASS    your-app-password
 *   SMTP_FROM    optional; defaults to SMTP_USER
 *   APP_URL      http://localhost:8000
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/bootstrap.php';
require __DIR__ . '/../includes/mailer.php';

$to = $argv[1] ?? '';

if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php tools/mail-test.php you@example.com\n");
    exit(2);
}

// Report every error to the terminal rather than a log file nobody reads.
ini_set('log_errors', '1');
ini_set('error_log', 'php://stderr');
ini_set('display_errors', '1');

$transport = nina_mail_transport();
$config    = nina_smtp_config();

// Catch a half-filled setup before it turns into a confusing server reply.
$missing = [];

if (nina_mail_env('SMTP_HOST') !== null) {
    if ($config['user'] === null) { $missing[] = 'SMTP_USER'; }
    if ($config['pass'] === null) { $missing[] = 'SMTP_PASS'; }
} elseif (nina_mail_env('MAIL_API_KEY') !== null && nina_mail_env('MAIL_FROM') === null) {
    $missing[] = 'MAIL_FROM (a verified sender address)';
}

if ($missing !== []) {
    fwrite(STDERR, "SMTP is half-configured, so messages are being written to a file instead.\n");
    fwrite(STDERR, "Still missing:\n");
    foreach ($missing as $name) {
        fwrite(STDERR, "  - {$name}\n");
    }
    fwrite(STDERR, "\nFill them in .env (see .env.example) and run this again.\n");
    exit(2);
}

echo "transport : {$transport}\n";

if ($transport === 'smtp') {
    printf("server    : %s:%d (%s)\n", $config['host'], $config['port'], $config['secure']);
    printf("user      : %s\n", $config['user'] ?? '(none)');
    printf("from      : %s\n", $config['from']);
    printf("password  : %s\n", $config['pass'] === null ? '(none)' : str_repeat('*', min(8, strlen($config['pass']))));
} elseif ($transport === 'http') {
    echo "provider  : ", nina_mail_env('MAIL_ENDPOINT') ?? 'https://api.resend.com/emails', "\n";
    echo "from      : ", nina_mail_from(), "\n";
} else {
    echo "log file  : ", nina_mail_log_path(), "\n";
    echo "\nNothing is configured for delivery, so the message is written to the file\n";
    echo "above instead. To send real mail, set SMTP_HOST / SMTP_USER / SMTP_PASS\n";
    echo "in .env (see .env.example).\n";
}

if (nina_is_production()) {
    echo "\nAPP_ENV=production: the log transport will refuse to send.\n";
}

echo "\nSending to {$to} ...\n";

$ok = nina_send_mail(
    $to,
    'Tes email Nina Rasa',
    "Ini pesan uji dari aplikasi Nina Rasa.\n\n"
    . "Kalau Anda menerima email ini, pengaturan email sudah benar dan tautan\n"
    . "reset password akan sampai ke kotak masuk.\n"
);

if ($ok) {
    echo "\nOK — the transport accepted the message.\n";
    echo "Check the inbox (and the spam folder) for: Tes email Nina Rasa\n";
    exit(0);
}

echo "\nFAILED — the transport rejected the message. The reason is printed above.\n";
echo "\nCommon causes:\n";
echo "  535 Username and Password not accepted  -> wrong app password (not your normal Gmail password)\n";
echo "  534 Application-specific password        -> 2-Step Verification is off, or you used the account password\n";
echo "  cannot reach / connection timed out      -> wrong host or port, or the host blocks outbound SMTP\n";
echo "  550 Sender address rejected              -> SMTP_FROM is not the authenticated mailbox\n";
exit(1);
