<?php
/**
 * Minimal SMTP mailer (no Composer needed). Sends a real email from the server.
 * send_mail() returns [true, ''] on success or [false, 'reason'] on failure.
 */
function mail_config(): array {
    $file = __DIR__ . '/../config/mail.php';
    return is_file($file) ? (array)(require $file) : [];
}

function mail_is_configured(): bool {
    $c = mail_config();
    return !empty($c['host']) && !empty($c['username']) && !empty($c['password']);
}

function smtp_read($fp): string {
    $data = '';
    while (($line = fgets($fp, 515)) !== false) {
        $data .= $line;
        if (strlen($line) < 4 || $line[3] === ' ') break;
    }
    return $data;
}

function smtp_cmd($fp, string $cmd, array $okCodes): string {
    if ($cmd !== '') fwrite($fp, $cmd . "\r\n");
    $resp = smtp_read($fp);
    if (!in_array((int)substr($resp, 0, 3), $okCodes, true)) throw new RuntimeException(trim($resp) ?: 'No response from mail server');
    return $resp;
}

function mail_header_clean(string $s): string { return trim(preg_replace('/[\r\n]+/', ' ', $s)); }
function mail_encode_header(string $s): string { return preg_match('/[^\x20-\x7e]/', $s) ? '=?UTF-8?B?' . base64_encode($s) . '?=' : $s; }

function send_mail(string $to, string $subject, string $body, string $senderName = '', string $replyTo = ''): array {
    $c = mail_config();
    if (!mail_is_configured()) return [false, 'Email is not set up yet. Ask the admin to fill in config/mail.php (SMTP host, username and password).'];
    $fromEmail = ($c['from_email'] ?? '') ?: $c['username'];
    $fromName = mail_header_clean(($senderName !== '' ? $senderName . ' via ' : '') . ($c['from_name'] ?? 'FieldPulse CRM'));
    $enc = strtolower((string)($c['encryption'] ?? ''));
    $host = (string)$c['host']; $port = (int)($c['port'] ?? 587); $timeout = (int)($c['timeout'] ?? 15);
    $fp = null;
    try {
        $errno = 0; $errstr = '';
        $fp = @stream_socket_client(($enc === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, $timeout);
        if (!$fp) throw new RuntimeException("Could not connect to mail server ($errstr)");
        stream_set_timeout($fp, $timeout);
        smtp_cmd($fp, '', [220]);
        $ehlo = 'EHLO ' . (preg_replace('/[^a-z0-9.\-]/i', '', $_SERVER['SERVER_NAME'] ?? '') ?: 'localhost');
        smtp_cmd($fp, $ehlo, [250]);
        if ($enc === 'tls') {
            smtp_cmd($fp, 'STARTTLS', [220]);
            if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) throw new RuntimeException('Could not start a secure (TLS) connection');
            smtp_cmd($fp, $ehlo, [250]);
        }
        smtp_cmd($fp, 'AUTH LOGIN', [334]);
        smtp_cmd($fp, base64_encode((string)$c['username']), [334]);
        smtp_cmd($fp, base64_encode((string)$c['password']), [235]);
        smtp_cmd($fp, 'MAIL FROM:<' . $fromEmail . '>', [250]);
        smtp_cmd($fp, 'RCPT TO:<' . $to . '>', [250, 251]);
        smtp_cmd($fp, 'DATA', [354]);
        $host2 = substr(strrchr($fromEmail, '@') ?: '@localhost', 1);
        $h = [
            'Date: ' . date('r'),
            'From: ' . mail_encode_header($fromName) . ' <' . $fromEmail . '>',
            'To: <' . $to . '>',
            'Subject: ' . mail_encode_header(mail_header_clean($subject)),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $host2 . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) $h[] = 'Reply-To: <' . $replyTo . '>';
        $msg = implode("\r\n", $h) . "\r\n\r\n" . chunk_split(base64_encode(str_replace(["\r\n", "\r"], "\n", $body)), 76, "\r\n");
        fwrite($fp, $msg . "\r\n.\r\n");
        $resp = smtp_read($fp);
        if ((int)substr($resp, 0, 3) !== 250) throw new RuntimeException(trim($resp) ?: 'Mail server rejected the message');
        @fwrite($fp, "QUIT\r\n"); @fclose($fp);
        return [true, ''];
    } catch (Throwable $e) {
        if (is_resource($fp)) { @fwrite($fp, "QUIT\r\n"); @fclose($fp); }
        $m = $e->getMessage();
        if (stripos($m, 'Username and Password not accepted') !== false || strpos($m, '535') === 0) $m = 'Mail login was refused. Check the username and app password in config/mail.php.';
        return [false, $m];
    }
}
