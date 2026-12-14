<?php
$title = 'Guests';
if (isset($_GET['id'])) {

    $id = numberInput($_GET['id']);
    $g = one('SELECT * FROM guests WHERE id=?', [$id]);
    ensure($g, 'Guest not found.');
    if ($post) {
        transaction(function () use ($g, $id) {
            $name = field($_POST['name'] ?? '');
            run('UPDATE guests SET name=?,email=?,phone=?,notes=? WHERE id=?', [
                $name,
                $g['user_id'] ? $g['email'] : emailInput($_POST['email'] ?? ''),
                phoneInput($_POST['phone'] ?? ''),
                field($_POST['notes'] ?? '', 1500, false),
                $id,
            ]);
            if ($g['user_id']) {
                run('UPDATE users SET name=? WHERE id=?', [$name, $g['user_id']]);
            }
            audit('guest.updated', (string) $id);
        });
        flash('Guest profile saved.');
        go($page, ['id' => $id]);
    }
?>
<a href="?p=admin/guests">← Guests</a>
<div class="spread">
    <h1><?= e($g['name']) ?></h1>
    <a class="btn" href="?p=booking&new=1&guest_id=<?= $id ?>">
        <?= icon('calendar-plus') ?> Create Reservation
    </a>
</div>
<form method="post" class="panel pad stack">
    <?= csrf() ?>
    <?php foreach (['name', 'phone', 'email'] as $k): ?>
        <label>
            <?= ucfirst($k) ?>
            <input
                required
                name="<?= $k ?>"
                value="<?= e($g[$k]) ?>"
                <?= $k === 'email' && $g['user_id'] ? 'readonly' : '' ?>
            >
        </label>
    <?php endforeach; ?>
    <label>
        Staff notes
        <textarea name="notes" maxlength="1500"><?= e($g['notes']) ?></textarea>
    </label>
    <button>Save Guest</button>
</form>
<h3>Reservation History</h3>
<?php
    historyTable(rows(RES_SQL . ' WHERE guest_id=? ORDER BY arrival DESC', [$id]), true);
    return;

}
$q = field($_GET['q'] ?? '', 100, false);
$guests = rows(
    'SELECT g.*,(SELECT COUNT(*)
     FROM reservations r
     WHERE r.guest_id=g.id) bookings
     FROM guests g
     WHERE g.name LIKE ? OR g.email LIKE ?
     ORDER BY name',
    ["%$q%", "%$q%"],
);
?>
<h1>Guests</h1>
<form class="inline filters" data-auto-filter>
    <input type="hidden" name="p" value="admin/guests">
    <label>
        Name or email
        <input type="search" maxlength="100" name="q" value="<?= e($q) ?>">
    </label>
    <a class="btn light" href="?p=admin/guests">Clear</a>
    <noscript><button>Search</button></noscript>
</form>
<div data-filter-results class="guest-results" aria-live="polite">
    <div class="table">
        <table>
            <tr>
                <th>Guest</th>
                <th>Email</th>
                <th>Contact</th>
                <th>Bookings</th>
            </tr>
            <?php foreach ($guests as $g): ?>
                <tr>
                    <td>
                        <a href="?p=admin/guests&id=<?= $g['id'] ?>"><?= e($g['name']) ?></a>
                    </td>
                    <td><?= e($g['email']) ?></td>
                    <td><?= e($g['phone']) ?></td>
                    <td><?= $g['bookings'] ?></td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php if (!$guests) {
        echo emptyState('No guests found.');
    }
    ?>
</div>
