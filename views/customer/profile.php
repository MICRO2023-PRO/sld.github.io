<?php
$title = 'Personal Profile';
if ($post) {
    $name = field($_POST['name'] ?? '');
    $phone = phoneInput($_POST['phone'] ?? '');
    transaction(function () use ($user, $name, $phone) {
        run('UPDATE users SET name=? WHERE id=?', [$name, $user['id']]);
        run('UPDATE guests SET name=?,phone=? WHERE user_id=?', [$name, $phone, $user['id']]);
        audit('profile.updated', (string) $user['id']);
    });
    flash('Profile updated.');
    go($page);
}
?>
<h1><?= $title ?></h1>
<form class="panel pad stack" method="post">
    <?= csrf() ?>
    <label>
        Full name
        <input name="name" required maxlength="100" value="<?= e($user['name']) ?>">
    </label>
    <label>
        Email used for sign-in
        <input readonly value="<?= e($user['email']) ?>">
    </label>
    <label>
        Phone
        <input type="tel" name="phone" maxlength="30" required value="<?= e($user['phone']) ?>">
    </label>
    <button>Save Profile</button>
</form>
