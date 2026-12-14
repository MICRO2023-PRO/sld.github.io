<?php
require_once __DIR__ . '/../../app/signup.php';
// Discard unfinished steps from the previous registration flow.
unset($_SESSION['signup'], $_SESSION['signup_resend']);
if ($post) {
    try {
        createGuestAccount($_POST);
        flash('Your account is ready. Please sign in.');
        go('auth/login');
    } catch (InputError $ex) {
        $error = $ex->getMessage();
    }
}
$value = static fn($key) => e(is_string($_POST[$key] ?? null) ? $_POST[$key] : '');
?>
<section class="auth panel pad">
    <?= brand() ?>
    <h1 id="auth-title">Create Account</h1>
    <p>Join <?= e($h['name']) ?> and manage your stays.</p>
    <?php if (isset($error)): ?>
        <p class="notice bad" role="alert"><?= e($error) ?></p>
    <?php endif; ?>
    <form method="post" class="stack">
        <?= csrf() ?>
        <label>
            Full name
            <input name="name" required maxlength="100" autocomplete="name" value="<?= $value(
                'name',
            ) ?>">
        </label>
        <label>
            Email
            <input type="email" name="email" required maxlength="190" autocomplete="email" value="<?= $value(
                'email',
            ) ?>">
        </label>
        <label>
            Password
            <input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password" aria-describedby="password-help">
        </label>
        <small id="password-help">Use at least 12 characters.</small>
        <label>
            Confirm password
            <input type="password" name="confirm" required minlength="12" maxlength="72" autocomplete="new-password">
        </label>
        <details>
            <summary>Hotel and privacy policies</summary>
            <p><?= e(
                $h['policy'] . ' ' . $h['cancellation'],
            ) ?> We store contact information to manage stays and payment records.</p>
        </details>
        <label class="check">
            <input type="checkbox" name="agree" required <?= isset($_POST['agree'])
                ? 'checked'
                : '' ?>>
            I agree to these policies.
        </label>
        <button type="submit">Create Account</button>
        <div class="center">
            Already have an account? <a href="?p=auth/login">Sign In</a>
        </div>
    </form>
</section>
