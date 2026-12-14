<?php
require_once __DIR__ . '/../../app/rooms.php';
$title = 'Settings';
if ($user['role'] === 'staff') {
    echo '<h1>My Account</h1>';
    passwordForm($user);
    return;
}
if ($post && !isset($_POST['changePassword'])) {
    $action = $_POST['action'] ?? '';
    if ($action === 'sender') {
        configureSender($user, $_POST);
        audit('settings.sender', isset($_POST['disconnect']) ? 'disconnected' : 'connected');
        flash(
            isset($_POST['disconnect'])
                ? 'Gmail disconnected.'
                : 'Gmail connected. Verification emails will send automatically.',
        );
        go($page);
    } elseif ($action === 'hotel') {
        run(
            'UPDATE hotel_settings
             SET name=?,phone=?,email=?,address=?,policy=?,cancellation=?,tax_pct=?,fee_pct=?,notify=?
             WHERE id=1',
            [
                field($_POST['name'] ?? ''),
                phoneInput($_POST['phone'] ?? ''),
                emailInput($_POST['email'] ?? ''),
                field($_POST['address'] ?? '', 250),
                field($_POST['policy'] ?? '', 2000),
                field($_POST['cancellation'] ?? '', 2000),
                decimalInput($_POST['tax_pct'] ?? '', 100),
                decimalInput($_POST['fee_pct'] ?? '', 100),
                (int) isset($_POST['notify']),
            ],
        );
    } elseif ($action === 'staff') {
        account(
            $_POST['name'] ?? '',
            $_POST['email'] ?? '',
            newHash($_POST['password'] ?? '', $_POST['confirm'] ?? ''),
            'staff',
            $_POST['title'] ?? '',
        );
    } elseif ($action === 'toggle') {
        ensure(
            run(
                "UPDATE users u
                 JOIN user_roles ur ON u.id=ur.user_id
                 JOIN roles r ON r.id=ur.role_id
                 SET u.active=1-u.active,u.version=u.version+1
                 WHERE u.id=? AND r.name='staff'",
                [numberInput($_POST['id'] ?? 0)],
            )->rowCount() === 1,
        );
    } else {
        ensure(false);
    }
    audit('settings.' . $action, (string) ($_POST['id'] ?? ''));
    flash('Settings updated.');
    go($page);
}
?>
<h1>Settings</h1>
<form class="stack panel pad" method="post">
    <?= csrf() ?>
    <h3>Hotel Information</h3>
    <div class="pair">
        <?php foreach (
            [
                'name' => 'Hotel name',
                'address' => 'Address',
                'email' => 'Email',
                'phone' => 'Phone',
                'tax_pct' => 'Tax (%)',
                'fee_pct' => 'Service fee (%)',
            ]
            as $k => $label
        ):
        ?>
            <label>
                <?= $label ?>
                <input name="<?= $k ?>" required value="<?= e($h[$k]) ?>">
            </label>
        <?php endforeach; ?>
    </div>
    <?php foreach (['policy' => 'Booking policy', 'cancellation' => 'Cancellation policy'] as $k => $label): ?>
        <label>
            <?= $label ?>
            <textarea name="<?= $k ?>" required rows="3"><?= e($h[$k]) ?></textarea>
        </label>
    <?php endforeach; ?>
    <label class="check">
        <input name="notify" type="checkbox" <?= $h['notify'] ? 'checked' : '' ?>>
        Enable in-app guest notifications
    </label>
    <button name="action" value="hotel">Save Settings</button>
</form>
<article class="panel pad">
    <h3>Staff Accounts</h3>
    <?php foreach (
        rows('SELECT u.*,s.title FROM staff s JOIN users u ON u.id=s.user_id WHERE u.id<>?', [
            $user['id'],
        ])
        as $staff
    ):
    ?>
        <form method="post" class="spread line">
            <?= csrf() . hiddenFields(['id' => $staff['id']]) ?>
            <?= e($staff['name'] . ' · ' . $staff['email'] . ' · ' . $staff['title']) ?>
            <button
                class="light"
                name="action"
                value="toggle"
                data-confirm="<?= $staff['active'] ? 'Deactivate' : 'Activate' ?> staff access?"
                data-detail="<?= e($staff['name']) ?> will <?= $staff['active'] ? 'lose' : 'regain' ?> access to the staff portal."
                <?= $staff['active'] ? 'data-danger' : '' ?>
            >
                <?= $staff['active'] ? 'Deactivate' : 'Activate' ?>
            </button>
        </form>
    <?php endforeach; ?>
    <form method="post" class="stack">
        <?= csrf() ?>
        <div class="pair">
            <?php foreach (
                [
                    'name' => 'Full name',
                    'title' => 'Job title',
                    'email' => 'Email',
                    'password' => 'Initial password',
                    'confirm' => 'Confirm password',
                ]
                as $k => $label
            ):
            ?>
                <label>
                    <?= $label ?>
                    <input
                        name="<?= $k ?>"
                        type="<?= in_array($k, ['password', 'confirm']) ? 'password' : 'text' ?>"
                        required
                    >
                </label>
            <?php endforeach; ?>
        </div>
        <button name="action" value="staff">Create Staff Account</button>
    </form>
</article>
<?php passwordForm($user); ?>
