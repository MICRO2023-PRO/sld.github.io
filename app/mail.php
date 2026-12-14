<?php
// Keep each installation's sender outside public/ and separate from test databases.
function senderPath(): string
{
    return __DIR__ .
        '/../storage/sender-' .
        substr(hash('sha256', envValue('DB_NAME', 'hotel_reservation_system')), 0, 12) .
        '.php';
}

function gmailSender(): ?array
{
    $path = senderPath();
    if (!is_file($path)) {
        return null;
    }
    $data = json_decode(
        substr((string) file_get_contents($path), strlen("<?php exit; ?>\n")),
        true,
    );
    return isset($data['email'], $data['password']) ? $data : null;
}

function mailReady(): bool
{
    return gmailSender() !== null || envValue('MAIL_ENABLED') === '1';
}

function smtpDeliver(array $sender, string $to, string $subject, string $body): bool
{
    if (
        !function_exists('curl_init') ||
        !filter_var($to, FILTER_VALIDATE_EMAIL) ||
        !filter_var($sender['email'], FILTER_VALIDATE_EMAIL) ||
        preg_match('/[\r\n]/', $subject . $to . $sender['email'])
    ) {
        return false;
    }
    $from = $sender['email'];
    $headers = [
        'Date: ' . date(DATE_RFC2822),
        'From: ' .
        mb_encode_mimeheader(str_replace(["\r", "\n"], '', hotel()['name']), 'UTF-8', 'B') .
        " <$from>",
        "To: <$to>",
        "Subject: $subject",
        'Message-ID: <' . bin2hex(random_bytes(16)) . '@gmail.com>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: base64',
    ];
    $message = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($body));
    $offset = 0;
    $curl = curl_init('smtp://smtp.gmail.com:587');
    try {
        $bundle = ini_get('curl.cainfo');
        if ($bundle && !curl_setopt($curl, CURLOPT_CAINFO, $bundle)) {
            return false;
        }
        $configured = curl_setopt_array($curl, [
            CURLOPT_USE_SSL => CURLUSESSL_ALL,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERNAME => $from,
            CURLOPT_PASSWORD => $sender['password'],
            CURLOPT_MAIL_FROM => "<$from>",
            CURLOPT_MAIL_RCPT => ["<$to>"],
            CURLOPT_UPLOAD => true,
            CURLOPT_INFILESIZE => strlen($message),
            CURLOPT_READFUNCTION => static function ($handle, $stream, $length) use (
                $message,
                &$offset,
            ) {
                $chunk = substr($message, $offset, $length);
                $offset += strlen($chunk);
                return $chunk;
            },
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 20,
        ]);
        return $configured &&
            curl_exec($curl) !== false &&
            curl_getinfo($curl, CURLINFO_RESPONSE_CODE) === 250;
    } finally {
        unset($curl);
    }
}

function hotelMail(string $to, string $subject, string $body): bool
{
    $sender = gmailSender();
    if ($sender) {
        return smtpDeliver($sender, $to, $subject, $body);
    }
    return envValue('MAIL_ENABLED') === '1' && @mail($to, $subject, $body);
}

function localMailSetup(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

function configureSender(array $user, array $data): void
{
    requireRole($user, ['admin']);
    ensure(localMailSetup(), 'Connect Gmail from the hotel server using localhost.');
    rateLimit('mail-setup', 5);
    ensure(
        is_string($data['current'] ?? null) &&
            password_verify(
                $data['current'],
                val('SELECT password_hash FROM users WHERE id=?', [$user['id']]),
            ),
        'Check your hotel admin password.',
    );
    $path = senderPath();
    if (isset($data['disconnect'])) {
        ensure(is_file($path) && unlink($path), 'Could not disconnect the sender.');
        return;
    }
    $email = emailInput($data['sender'] ?? '');
    $password = str_replace(' ', '', field($data['app_password'] ?? '', 32));
    ensure(
        str_ends_with($email, '@gmail.com') && preg_match('/^[a-zA-Z0-9]{16}$/D', $password),
        'Enter a Gmail address and a 16-character Google App Password.',
    );
    $sender = compact('email', 'password');
    ensure(
        smtpDeliver(
            $sender,
            $email,
            hotel()['name'] . ' email connection test',
            'This Gmail address is being connected to ' .
                hotel()['name'] .
                ' for password reset emails.',
        ),
        'Gmail did not accept the test message. Check the App Password and network connection. The previous settings were kept.',
    );
    $temp = tempnam(dirname($path), 'sender-');
    ensure($temp !== false, 'Cannot write to local storage.');
    try {
        chmod($temp, 0600);
        $content = "<?php exit; ?>\n" . json_encode($sender, JSON_THROW_ON_ERROR);
        ensure(
            file_put_contents($temp, $content, LOCK_EX) === strlen($content) &&
                rename($temp, $path),
            'Unable to save the sender locally.',
        );
    } finally {
        if (is_file($temp)) {
            unlink($temp);
        }
    }
}
