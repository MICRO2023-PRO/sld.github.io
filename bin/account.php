<?php
if (PHP_SAPI !== 'cli') {
    exit();
}
require __DIR__ . '/../app/common.php';
require __DIR__ . '/../app/auth.php';
try {
    $email = emailInput($argv[2] ?? '');
    if (($argv[1] ?? '') === 'init') {
        $temporary = bin2hex(random_bytes(14));
        account(
            $argv[3] ?? 'Hotel Administrator',
            $email,
            newHash($temporary, $temporary),
            'admin',
            'Administrator',
        );
        echo "First administrator created. Save this generated password privately and change it in Settings:\n$temporary\n";
    } elseif ($argv[1] === 'reset') {
        $token = resetToken($email);
        ensure($token, 'No active account.');
        echo envValue('APP_URL', 'http://127.0.0.1:8769/') .
            url('auth/reset', ['token' => $token]) .
            PHP_EOL;
    } else {
        throw new InputError('Use init or reset followed by an email address.');
    }
} catch (InputError $ex) {
    fwrite(STDERR, $ex->getMessage() . PHP_EOL);
    exit(1);
}
