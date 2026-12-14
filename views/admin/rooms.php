<?php
require_once __DIR__ . '/../../app/rooms.php';
$title = 'Rooms';
if ($post) {
    roomAction($_POST);
    flash(
        match ($_POST['action'] ?? '') {
            'delete-category' => 'Room category deleted.',
            'delete' => 'Room deleted.',
            'archive' => 'Room archived. Booking history has been preserved.',
            'category-visibility' => 'Category visibility updated.',
            default => 'Inventory updated.',
        },
    );
    go($page);
}
$cats = array_column(rows('SELECT * FROM room_categories ORDER BY rate'), 'name', 'id');
$categoryPrivacy = array_column(
    rows('SELECT id,is_private FROM room_categories'),
    'is_private',
    'id',
);
?>
<div class="spread">
    <h1>Room Management</h1>
    <div class="inline">
        <a class="btn light" href="?p=admin/rooms&category=0">New Category</a>
        <a class="btn" href="?p=admin/rooms&room=0">Add Room</a>
    </div>
</div>
<?php if (isset($_GET['category'])):

    $id = numberInput($_GET['category'], 0);
    $c = $id ? category($id) : [];
    ?>
    <form method="post" class="panel pad stack" enctype="multipart/form-data">
        <?= csrf() . hiddenFields(['action' => 'category', 'id' => $id]) ?>
        <h3><?= $id ? 'Edit' : 'New' ?> Category</h3>
        <p>
            Rates, features and photos apply to all rooms in this category. Existing reservation prices are preserved.
        </p>
        <div class="pair">
            <?php foreach (
                [
                    'name' => 'Name',
                    'bed' => 'Bed type',
                    'capacity' => 'Guests per room',
                    'rate' => 'Nightly rate (₱)',
                ]
                as $k => $label
            ): ?>
                <label>
                    <?= $label ?>
                    <input required name="<?= $k ?>" value="<?= e($c[$k] ?? '') ?>">
                </label>
            <?php endforeach; ?>
        </div>
        <label>
            Category visibility
            <select name="is_private" aria-describedby="category-visibility-help">
                <?= opts([0 => 'Public', 1 => 'Private'], $c['is_private'] ?? 0) ?>
            </select>
        </label>
        <p id="category-visibility-help">Private categories hide all their rooms from guests and prevent new bookings. Existing reservations remain accessible. Public categories follow each room’s own visibility setting.</p>
        <label>
            Description
            <textarea name="description" required maxlength="2500"><?= e(
                $c['description'] ?? '',
            ) ?></textarea>
        </label>
        <h4>Amenities</h4>
        <div class="pair">
            <?php foreach (rows('SELECT * FROM amenities') as $a): ?>
                <label class="check">
                    <input
                        type="checkbox"
                        name="features[]"
                        value="<?= $a['id'] ?>"
                        <?= isset($c['amenities'][$a['id']]) ? 'checked' : '' ?>
                    >
                    <?= e($a['name']) ?>
                </label>
            <?php endforeach; ?>
        </div>
        <label>
            Add an amenity
            <input name="amenity" maxlength="60">
        </label>
        <div class="inline">
            <?php foreach (rows('SELECT * FROM room_images WHERE category_id=?', [$id]) as $img): ?>
                <div>
                    <img class="thumb" alt="" src="<?= e($img['path']) ?>">
                    <label class="check">
                        <input type="checkbox" name="remove[]" value="<?= $img['id'] ?>">
                        Remove
                    </label>
                </div>
            <?php endforeach; ?>
        </div>
        <label>
            Add cover image (JPEG, PNG, WebP, up to 14 megapixels and 5 MB)
            <input
                type="file"
                name="photo"
                accept="image/jpeg,image/png,image/webp"
                <?= $id ? '' : 'required' ?>
            >
        </label>
        <button>Save Category</button>
    </form>
    <?php if ($id): ?>
        <div class="panel pad stack">
            <h3>Delete Category</h3>
            <p>Unused categories can be deleted. Categories linked to rooms or guest reviews must be kept.</p>
            <?php categoryDeleteControl($id, $c['name'], 'edit'); ?>
        </div>
    <?php endif; ?>
<?php
elseif (isset($_GET['room'])):

    $id = numberInput($_GET['room'], 0);
    $b = one('SELECT * FROM rooms WHERE id=?', [$id]);
    ensure(!$id || $b);
    ?>
    <form method="post" class="panel pad stack">
        <?= csrf() . hiddenFields(['id' => $id]) ?>
        <h3><?= $id ? 'Edit' : 'New' ?> Room</h3>
        <label>
            Room number
            <input name="number" required maxlength="16" value="<?= e($b['number'] ?? '') ?>">
        </label>
        <label>
            Category
            <select name="category_id"><?= opts($cats, $b['category_id'] ?? '') ?></select>
        </label>
        <label>
            Inventory state
            <select name="state">
                <?= opts(
                    [
                        'available' => 'Available',
                        'maintenance' => 'Maintenance',
                        'archived' => 'Archived',
                    ],
                    $b['state'] ?? '',
                ) ?>
            </select>
        </label>
        <label>
            Room visibility
            <select name="is_private" aria-describedby="visibility-help">
                <?= opts([0 => 'Public', 1 => 'Private'], $b['is_private'] ?? 0) ?>
            </select>
        </label>
        <p id="visibility-help">
            Private rooms stay in staff inventory and are excluded from guest searches and new bookings.
            A private category also hides its public rooms. Existing reservations are unchanged.
        </p>
        <p>Occupied and reserved states follow reservations automatically.</p>
        <button name="action" value="room">Save Room</button>
    </form>
        <?php if ($id):

            $history = (bool) val('SELECT 1 FROM reservation_rooms WHERE room_id=?', [$id]);
            $active = (bool) val(
                "SELECT 1 FROM reservation_rooms x JOIN reservations r ON r.id=x.reservation_id WHERE x.room_id=? AND r.status IN ('pending','confirmed','checked-in')",
                [$id],
            );
            ?>
        <section class="panel pad stack">
            <h3>Remove Room</h3>
            <p><?= $history
                ? 'This room has booking history. Archive it to remove it from new bookings and the active inventory while preserving reservations and payments.'
                : 'This room has no booking history and can be permanently deleted.' ?></p>
            <?php if ($b['state'] === 'archived' && $history): ?>
                <p>This room is archived. To restore it, set Inventory state to Available and save the room.</p>
            <?php else: ?>
            <form method="post" class="stack">
            <?= csrf() . hiddenFields(['id' => $id, 'action' => $history ? 'archive' : 'delete']) ?>
            <button
                class="<?= $active ? '' : 'danger' ?>"
                <?= $active ? 'disabled aria-describedby="room-removal-help"' : '' ?>
                data-confirm="<?= $history ? 'Archive this room?' : 'Delete this room?' ?>"
                data-back="Keep Room"
                data-detail="<?= $history
                    ? 'This removes the room from new bookings. Reservation and payment records will be preserved.'
                    : 'This permanently removes the room from the hotel inventory.' ?>"
            >
                <?= $history ? 'Archive Room' : 'Delete Room' ?>
            </button>
            <?php if (
                $active
            ): ?><small id="room-removal-help">This room has an active reservation. Complete, cancel or reassign its active reservations before removing it.</small><?php endif; ?>
            </form>
            <?php endif; ?>
        </section>
        <?php
        endif; ?>
<?php
endif; ?>
<h3>Room Categories</h3>
<div class="cards">
    <?php foreach ($cats as $id => $name):
        $c = category($id); ?>
        <article class="panel pad stack">
        <a href="?p=admin/rooms&category=<?= $id ?>">
            <img class="cover" src="<?= e($c['image']) ?>" alt="">
            <?= e($name) ?> <?= icon('pencil') ?>
        </a>
        <p><?= money($c['rate']) ?> / night</p>
        <form method="post" class="stack">
            <?= csrf() . hiddenFields(['action' => 'category-visibility', 'id' => $id]) ?>
            <label>
                Category visibility
                <select name="is_private" aria-label="<?= e($name) ?> category visibility">
                    <?= opts([0 => 'Public', 1 => 'Private'], $c['is_private']) ?>
                </select>
            </label>
            <button class="light">Save Visibility</button>
        </form>
        <?php categoryDeleteControl($id, $name); ?>
        </article>
    <?php
    endforeach; ?>
</div>
<div class="spread">
    <h3><?= isset($_GET['archived']) ? 'All Room Inventory' : 'Active Room Inventory' ?></h3>
    <a class="btn light" href="<?= isset($_GET['archived'])
        ? '?p=admin/rooms'
        : '?p=admin/rooms&archived=1' ?>"><?= isset($_GET['archived'])
    ? 'Hide Archived Rooms'
    : 'Show Archived Rooms' ?></a>
</div>
<div class="table">
    <table>
        <tr>
            <th>Number</th>
            <th>Category</th>
            <th>Today</th>
            <th>Visibility</th>
            <th></th>
        </tr>
        <?php foreach (
            rows(
                'SELECT * FROM rooms' .
                    (isset($_GET['archived']) ? '' : " WHERE state<>'archived'") .
                    ' ORDER BY number',
            )
            as $b
        ): ?>
            <tr>
                <td><?= e($b['number']) ?></td>
                <td><?= e($cats[$b['category_id']]) ?></td>
                <td><?= badge(roomState($b, today())) ?></td>
                <td><?= $categoryPrivacy[$b['category_id']]
                    ? badge('private') . ' <small>Category</small>'
                    : ($b['is_private']
                        ? badge('private')
                        : 'Public') ?></td>
                <td>
                    <a href="?p=admin/rooms&room=<?= $b['id'] ?>">Edit Room</a>
                </td>
            </tr>
        <?php endforeach; ?>
    </table>
</div>
