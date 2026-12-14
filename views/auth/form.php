<?php
$action = substr($page, 5);
$title = [
    'login' => 'Sign In',
    'register' => 'Create Account',
    'forgot' => 'Forgot Password',
    'reset' => 'Reset Password',
    'logout' => 'Sign Out',
][$action];
if ($action === 'logout') {
    ensure($post);
    signOut();
}
if ($user) {
    go(dashboard($user));
}
if ($action === 'register') {
    require __DIR__ . '/register.php';
    return;
}
$token = field($_GET['token'] ?? '', 64, false);
if ($post) {
    try {
        rateLimit('auth-' . $action, $action === 'forgot' ? 5 : 15);
        $email = $action === 'reset' ? '' : emailInput($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        if ($action === 'login') {
            $record = one('SELECT * FROM users WHERE email=? AND active=1', [$email]);
            ensure(
                is_string($password) &&
                    password_verify(
                        $password,
                        $record['password_hash'] ??
                            '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.',
                    ) &&
                    $record,
                'Invalid email or password.',
            );
            session_regenerate_id(true);
            $resume = $_SESSION['resume'] ?? null;
            $_SESSION = [
                'uid' => $record['id'],
                'version' => $record['version'],
                'csrf' => bin2hex(random_bytes(32)),
            ];
            $user = currentUser();
            if ($resume && $user['role'] === 'customer') {
                go('booking', $resume);
            }
            go(dashboard($user));
        } elseif ($action === 'forgot') {
            if (!mailReady()) {
                flash(
                    'Email delivery is offline. Contact the hotel to request a private reset link.',
                    true,
                );
                go('auth/forgot');
            }
            if ($key = resetToken($email)) {
                $base = envValue('APP_URL');
                if (!$base && localMailSetup()) {
                    $scheme = empty($_SERVER['HTTPS']) ? 'http' : 'https';
                    $base =
                        $scheme .
                        '://localhost:' .
                        (int) $_SERVER['SERVER_PORT'] .
                        explode('?', $_SERVER['REQUEST_URI'], 2)[0];
                }
                $base = preg_replace('~/index\.(?:html|php)$~i', '/', $base);
                $link = rtrim($base, '/') . '/' . url('auth/reset', ['token' => $key]);
                if (
                    !$base ||
                    !hotelMail(
                        $email,
                        'Password reset',
                        "Use this link within 30 minutes:\n" . $link,
                    )
                ) {
                    error_log('Reset email transport failed. Check APP_URL and sender settings.');
                }
            }
            flash('If the account exists, check your inbox for reset instructions.');
        } else {
            resetPassword($token, newHash($password, $_POST['confirm'] ?? ''));
            flash('Password reset. Sign in with your new password.');
        }
        go('auth/login');
    } catch (InputError $ex) {
        $error = $ex->getMessage();
    }
}
?>
<section class="auth panel pad">
    <?= brand() ?>
    <h1 id="auth-title"><?= e($title) ?></h1>
    <p>
        <?= match ($action) {
            'login' => 'Welcome back! Please sign in to your account.',
            'forgot' => 'Enter your account email to request a reset link.',
            default => 'Choose a new password for your account.',
        } ?>
    </p>
    <?php if (isset($error)): ?>
        <p class="bad notice" role="alert">
            <?= icon('circle-alert') ?>
            <span><?= e($error) ?></span>
        </p>
    <?php endif; ?>
    <?php if ($action === 'login' && isset($_SESSION['flash'])):

        [$message, $bad] = $_SESSION['flash'];
        unset($_SESSION['flash']);
        ?>
        <p class="notice <?= $bad ? 'bad' : '' ?>" role="status"><?= e($message) ?></p>
    <?php
    endif; ?>
    <form method="post" class="stack">
        <?= csrf() ?>
        <?php if ($action !== 'reset'): ?>
            <label>
                Email
                <input name="email" type="email" required maxlength="190" autocomplete="email">
            </label>
        <?php endif; ?>
        <?php if ($action !== 'forgot'): ?>
            <label>
                Password
                <input
                    type="password"
                    name="password"
                    required
                    maxlength="72"
                    autocomplete="<?= $action === 'login' ? 'current-password' : 'new-password' ?>"
                >
            </label>
            <?php if ($action !== 'login'): ?>
                <small>Use 12 to 72 bytes.</small>
                <label>
                    Confirm password
                    <input
                        type="password"
                        name="confirm"
                        required
                        autocomplete="new-password"
                        maxlength="72"
                    >
                </label>
            <?php else: ?>
                <a href="?p=auth/forgot">Forgot Password?</a>
            <?php endif; ?>
        <?php endif; ?>
        <button><?= $action === 'forgot' ? 'Request reset link' : $title ?></button>
        <?php if ($action === 'login'): ?>
            <div class="center">
                New to <?= e($h['name']) ?>?
                <a href="?p=auth/register">Create Account</a>
            </div>
        <?php else: ?>
            <a class="center" href="?p=auth/login">Back to Sign In</a>
        <?php endif; ?>
    </form>
</section>
