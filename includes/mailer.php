<?php
declare(strict_types=1);

/**
 * Outgoing mail for the password reset flow.
 *
 * Three transports, chosen by which variables are set:
 *
 *   smtp  SMTP_HOST + SMTP_USER + SMTP_PASS. A real mailbox — Gmail, Outlook,
 *         a hosting provider's mail server. Works without a domain of your own,
 *         which is what makes it the right default for a single-shop install.
 *   http  MAIL_API_KEY set (no SMTP_HOST). POSTs to an HTTPS mail API.
 *   log   nothing configured. Writes to a file. Never runs in production.
 *
 * Raw SMTP is viable here because this app is not on a serverless host: it
 * needs an outbound port and a TLS handshake, both of which a normal host
 * provides. STARTTLS on port 587 and implicit TLS on 465 are both supported.
 */

/** Read an env var without emitting a warning when it is absent. */
function nina_mail_env(string $key): ?string
{
    $value = getenv($key);

    return $value === false || $value === '' ? null : $value;
}

/**
 * True when the app is running as a real deployment.
 *
 * Compared case-insensitively on purpose: a deployment configured with
 * `APP_ENV=Production` used to keep the log transport active, which wrote
 * plaintext reset tokens to the function's temp filesystem while reporting that
 * the mail had been sent.
 */
function nina_is_production(): bool
{
    $env = nina_mail_env('APP_ENV');

    return $env !== null && strtolower(trim($env)) === 'production';
}

/**
 * Base URL for links in emails.
 *
 * Comes from APP_URL. Only outside production may it fall back to the request
 * host — trusting Host/X-Forwarded-Host in production is how reset links get
 * pointed at an attacker's domain.
 */
function nina_app_url(): ?string
{
    $configured = nina_mail_env('APP_URL');

    if ($configured !== null) {
        return rtrim($configured, '/');
    }

    if (nina_is_production()) {
        return null;
    }

    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? ''));

    if ($host === '') {
        return null;
    }

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    return ($https ? 'https' : 'http') . '://' . $host;
}

/**
 * Which transport to use.
 *
 * SMTP counts as configured only when host, user and password are all present.
 * A half-filled `.env` (host typed in, app password not yet pasted) therefore
 * falls through to the log transport instead of breaking every reset request —
 * the moment the last value is added, real mail starts flowing.
 */
function nina_mail_transport(): string
{
    $smtpComplete = nina_mail_env('SMTP_HOST') !== null
        && nina_mail_env('SMTP_USER') !== null
        && nina_mail_env('SMTP_PASS') !== null;

    if ($smtpComplete) {
        return 'smtp';
    }

    return nina_mail_env('MAIL_API_KEY') !== null ? 'http' : 'log';
}

/** Absolute path of the log-transport mailbox. */
function nina_mail_log_path(): string
{
    return nina_mail_env('MAIL_LOG_FILE') ?? sys_get_temp_dir() . '/nina-rasa-mail.log';
}

/** Sender address. Must be verified with the provider in production. */
function nina_mail_from(): string
{
    return nina_mail_env('MAIL_FROM') ?? 'Nina Rasa <no-reply@nina-rasa.local>';
}

/**
 * Send one plain-text message.
 *
 * @return bool true when the transport accepted it
 */
function nina_send_mail(string $to, string $subject, string $body): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log('mailer: refusing to send to an invalid address');

        return false;
    }

    if (nina_mail_transport() === 'smtp') {
        return nina_send_mail_smtp($to, $subject, $body);
    }

    if (nina_mail_transport() === 'log') {
        if (nina_is_production()) {
            // Never pretend mail went out from a real deployment.
            error_log('mailer: no MAIL_API_KEY configured; reset mail not sent');

            return false;
        }

        $record = sprintf(
            "==== %s ====\nTo: %s\nFrom: %s\nSubject: %s\n\n%s\n\n",
            date('c'),
            $to,
            nina_mail_from(),
            $subject,
            $body
        );

        $written = @file_put_contents(nina_mail_log_path(), $record, FILE_APPEND);

        if ($written === false) {
            error_log('mailer: could not write to ' . nina_mail_log_path());

            return false;
        }

        return true;
    }

    return nina_send_mail_http($to, $subject, $body);
}

/**
 * SMTP settings, resolved from the environment.
 *
 * SMTP_FROM is optional: it defaults to SMTP_USER, because Gmail (and most
 * providers) refuse to send as an address that is not the authenticated
 * mailbox. Set it only when sending from a verified alias.
 *
 * @return array{host:string,port:int,user:?string,pass:?string,secure:string,timeout:int,from:string,from_name:string}
 */
function nina_smtp_config(): array
{
    $host   = (string) nina_mail_env('SMTP_HOST');
    $port   = (int) (nina_mail_env('SMTP_PORT') ?? 587);
    $user   = nina_mail_env('SMTP_USER');
    $secure = strtolower(nina_mail_env('SMTP_SECURE') ?? 'tls'); // tls | ssl | none

    $configured = nina_mail_env('SMTP_FROM');
    $from       = $configured ?? (string) $user;
    $fromName   = 'Nina Rasa';

    // "Name <addr>" form: keep the name, send from the address.
    if (preg_match('/^(.*)<([^>]+)>\s*$/', $from, $m)) {
        $fromName = trim($m[1], " \t\"'") !== '' ? trim($m[1], " \t\"'") : $fromName;
        $from     = trim($m[2]);
    }

    return [
        'host'      => $host,
        'port'      => $port,
        'user'      => $user,
        'pass'      => nina_mail_env('SMTP_PASS'),
        'secure'    => $secure,
        'timeout'   => (int) (nina_mail_env('SMTP_TIMEOUT') ?? 15),
        'from'      => $from,
        'from_name' => $fromName,
    ];
}

/** Read one SMTP reply, following `250-` continuation lines. */
function nina_smtp_read($fp): array
{
    $lines = [];

    while (($line = fgets($fp, 1024)) !== false) {
        $line    = rtrim($line, "\r\n");
        $lines[] = $line;

        // The final line of a reply has a space after the code, not a hyphen.
        if (preg_match('/^\d{3}(?: |$)/', $line)) {
            break;
        }
    }

    $last = $lines === [] ? '' : end($lines);

    return [
        'code' => (int) substr($last, 0, 3),
        'text' => implode(' / ', $lines),
    ];
}

/**
 * Send a command and require one of the expected reply codes.
 *
 * @param array<int,int> $expect
 */
function nina_smtp_cmd($fp, string $command, array $expect, string $label): array
{
    if ($command !== '') {
        fwrite($fp, $command . "\r\n");
    }

    $reply = nina_smtp_read($fp);

    if (!in_array($reply['code'], $expect, true)) {
        throw new RuntimeException(sprintf('%s: expected %s, got %d (%s)', $label, implode('/', $expect), $reply['code'], $reply['text']));
    }

    return $reply;
}

/** Encode a header value that may contain non-ASCII characters. */
function nina_mail_header(string $value): string
{
    if (preg_match('/^[\x20-\x7E]*$/', $value)) {
        return $value;
    }

    return '=?UTF-8?B?' . base64_encode($value) . '?=';
}

/** The bare address inside a "Name <addr>" string. */
function nina_mail_address(string $value): string
{
    if (preg_match('/<([^>]+)>/', $value, $m)) {
        return trim($m[1]);
    }

    return trim($value);
}

/**
 * Deliver over SMTP, with STARTTLS and AUTH when configured.
 *
 * Written against the protocol rather than a library: this project has no
 * Composer dependencies, and the subset needed here (EHLO, STARTTLS, AUTH LOGIN,
 * MAIL/RCPT/DATA) is small enough to keep readable.
 */
function nina_send_mail_smtp(string $to, string $subject, string $body): bool
{
    $cfg = nina_smtp_config();

    if ($cfg['host'] === '') {
        error_log('mailer: SMTP_HOST is empty');

        return false;
    }

    // Without credentials most servers reject the message after connecting, and
    // the reply ("530 Authentication required") does not say which variable is
    // missing. Name it here instead.
    if ($cfg['user'] === null || $cfg['pass'] === null) {
        error_log('mailer: SMTP_HOST is set but SMTP_USER / SMTP_PASS are not; refusing to send');

        return false;
    }

    // Implicit TLS (port 465) wraps the socket from the start; port 587 upgrades
    // with STARTTLS. "none" exists for a local relay and is never the default.
    $scheme   = $cfg['secure'] === 'ssl' ? 'ssl://' : 'tcp://';
    $remote   = $scheme . $cfg['host'] . ':' . $cfg['port'];
    $errno    = 0;
    $errstr   = '';
    $fp       = @stream_socket_client($remote, $errno, $errstr, $cfg['timeout']);

    if ($fp === false) {
        error_log(sprintf('mailer: cannot reach %s (%d: %s)', $remote, $errno, $errstr));

        return false;
    }

    stream_set_timeout($fp, $cfg['timeout']);

    $hostname = parse_url(nina_app_url() ?? 'http://localhost', PHP_URL_HOST) ?: 'localhost';

    try {
        nina_smtp_cmd($fp, '', [220], 'greeting');
        nina_smtp_cmd($fp, 'EHLO ' . $hostname, [250], 'EHLO');

        if ($cfg['secure'] === 'tls') {
            nina_smtp_cmd($fp, 'STARTTLS', [220], 'STARTTLS');

            $ok = stream_socket_enable_crypto(
                $fp,
                true,
                STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT
            );

            if ($ok !== true) {
                throw new RuntimeException('STARTTLS: the TLS handshake failed');
            }

            // The capability list is reset by the upgrade; ask again.
            nina_smtp_cmd($fp, 'EHLO ' . $hostname, [250], 'EHLO after STARTTLS');
        }

        if ($cfg['user'] !== null && $cfg['pass'] !== null) {
            nina_smtp_cmd($fp, 'AUTH LOGIN', [334], 'AUTH LOGIN');
            nina_smtp_cmd($fp, base64_encode($cfg['user']), [334], 'AUTH username');
            nina_smtp_cmd($fp, base64_encode($cfg['pass']), [235], 'AUTH password');
        }

        nina_smtp_cmd($fp, 'MAIL FROM:<' . nina_mail_address($cfg['from']) . '>', [250], 'MAIL FROM');
        nina_smtp_cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251], 'RCPT TO');
        nina_smtp_cmd($fp, 'DATA', [354], 'DATA');

        fwrite($fp, nina_smtp_message($cfg, $to, $subject, $body));
        nina_smtp_cmd($fp, '', [250], 'message body');

        // QUIT is a courtesy; a failure here does not undo the delivery.
        @fwrite($fp, "QUIT\r\n");
        @fclose($fp);
    } catch (RuntimeException $e) {
        error_log('mailer: ' . $e->getMessage());
        @fclose($fp);

        return false;
    }

    return true;
}

/**
 * The full DATA payload: headers, blank line, body, terminator.
 *
 * The body is base64 so no line can begin with a dot (which SMTP would treat as
 * the end of data) and no line can exceed the 998-character limit.
 */
function nina_smtp_message(array $cfg, string $to, string $subject, string $body): string
{
    $domain = parse_url(nina_app_url() ?? 'http://localhost', PHP_URL_HOST) ?: 'localhost';
    $from   = nina_mail_address($cfg['from']);

    $headers = [
        'Date: ' . date('r'),
        'From: ' . nina_mail_header($cfg['from_name']) . ' <' . $from . '>',
        'To: <' . $to . '>',
        'Subject: ' . nina_mail_header($subject),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];

    $encoded = rtrim(chunk_split(base64_encode($body), 76, "\r\n"), "\r\n");

    return implode("\r\n", $headers) . "\r\n\r\n" . $encoded . "\r\n.\r\n";
}

/** POST the message to the configured HTTPS provider. */
function nina_send_mail_http(string $to, string $subject, string $body): bool
{
    $key = nina_mail_env('MAIL_API_KEY');

    if ($key === null) {
        return false;
    }

    $payload = json_encode([
        'from'    => nina_mail_from(),
        'to'      => [$to],
        'subject' => $subject,
        'text'    => $body,
    ], JSON_UNESCAPED_UNICODE);

    if ($payload === false) {
        error_log('mailer: could not encode the message');

        return false;
    }

    $endpoint = nina_mail_env('MAIL_ENDPOINT') ?? 'https://api.resend.com/emails';

    if (!function_exists('curl_init')) {
        error_log('mailer: the curl extension is not available; cannot reach the provider');

        return false;
    }

    $curl = curl_init($endpoint);

    curl_setopt_array($curl, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $key,
            'Content-Type: application/json',
        ],
    ]);

    $response = curl_exec($curl);
    $status   = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error    = curl_error($curl);

    curl_close($curl);

    if ($response === false || $status < 200 || $status >= 300) {
        error_log(sprintf('mailer: provider rejected the message (status %d, %s)', $status, $error));

        return false;
    }

    return true;
}

/**
 * The reset message.
 *
 * Plain text, code on its own line, no URL. There is deliberately nothing to
 * click: a mail scanner that fetches links cannot accidentally consume the code,
 * and nothing about the recovery ends up in an access log.
 */
function nina_reset_code_mail_body(string $username, string $code, int $ttlMinutes): string
{
    return "Halo {$username},\n\n"
        . "Kode untuk mengatur ulang password akun Nina Rasa Anda:\n\n"
        . "    {$code}\n\n"
        . "Kode ini berlaku {$ttlMinutes} menit dan hanya bisa dipakai sekali.\n"
        . "Masukkan kode tersebut di halaman Lupa Password, lalu buat password baru.\n\n"
        . "Kalau Anda tidak meminta ini, abaikan email ini — password lama tetap berlaku.\n\n"
        . "Salam,\nNina Rasa";
}

/** The "your password changed" notice. */
function nina_password_changed_mail_body(string $username): string
{
    return "Halo {$username},\n\n"
        . "Password akun Nina Rasa Anda baru saja diubah, dan semua sesi yang masih\n"
        . "terbuka dengan password lama sudah diakhiri.\n\n"
        . "Kalau Anda yang melakukannya, tidak ada yang perlu dikerjakan.\n\n"
        . "Kalau bukan Anda, segera minta tautan reset baru dan hubungi kami.\n\n"
        . "Salam,\nNina Rasa";
}

/** The reset message body. Kept here so both transports send the same text. */
function nina_reset_mail_body(string $username, string $link): string
{
    return "Halo {$username},\n\n"
        . "Kami menerima permintaan untuk mengatur ulang password akun Nina Rasa Anda.\n\n"
        . "Buka tautan berikut untuk membuat password baru (berlaku 1 jam):\n\n"
        . "{$link}\n\n"
        . "Kalau Anda tidak meminta ini, abaikan email ini — password lama tetap berlaku.\n\n"
        . "Salam,\nNina Rasa";
}
