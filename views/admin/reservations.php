<?php
$title = 'Reservations';
if (!isset($_GET['id'])) {
    echo '<div class="spread"><h1>Reservations</h1><a class="btn" href="?p=booking&new=1">' .
        icon('calendar-plus') .
        ' Create Reservation</a></div>';
    $records = reservationList();
    echo '<div data-filter-results aria-live="polite">';
    historyTable($records, true);
    echo '</div>';
    return;
}
$id = numberInput($_GET['id']);
if ($post) {
    manageReservation($id, $user, $_POST);
    flash('Reservation updated.');
    go($page, ['id' => $id]);
}
$r = reservation($id, $user);
?>
<a href="?p=admin/reservations">← Reservations</a>
<div class="spread">
    <h1><?= e($r['reference']) ?></h1>
    <a class="btn light" href="?p=admin/payments&id=<?= $id ?>">Payment Details</a>
</div>
<section class="panel pad">
    <?php staySummary($r); ?>
    <form class="inline" method="post">
        <?= csrf() ?>
        <?php if (awaitingDeposit($r) && $r['status'] === 'pending'): ?>
            <a class="btn" href="?p=admin/payments&id=<?= $id ?>">Verify Down Payment</a>
        <?php endif; ?>
        <?php foreach (TRANSITIONS[$r['status']] as $target):
            if ($target === 'confirmed' && awaitingDeposit($r)) {
                continue;
            }
            $label = [
                'confirmed' => 'Confirm Booking',
                'cancelled' => 'Cancel Booking',
                'checked-in' => 'Check In',
                'checked-out' => 'Check Out',
            ][$target];
            $detail = match ($target) {
                'cancelled' => 'Cancelling releases the reserved rooms. This booking cannot be reopened.',
                'confirmed' => 'The reservation will be marked as confirmed.',
                'checked-in' => 'The reservation will be marked as checked in.',
                'checked-out' => 'This ends the stay and releases the reserved rooms.',
            };
        ?>
            <button
                class="<?= $target === 'cancelled' ? 'danger' : '' ?>"
                name="action"
                value="<?= $target ?>"
                data-confirm="<?= $label ?>?"
                data-detail="<?= e($r['reference']) ?> · <?= e($detail) ?>"
                <?= $target === 'cancelled' ? 'data-back="Keep Booking"' : '' ?>
            >
                <?= $label ?>
            </button>
        <?php endforeach; ?>
        <a class="btn light" href="?p=confirmation&id=<?= $id ?>">Print Details</a>
    </form>
</section>
<?php
$mod = false;
foreach (
    rows('SELECT * FROM cancellation_requests WHERE reservation_id=? ORDER BY id DESC', [$id])
    as $req
):
?>
    <article class="panel pad">
        <div class="spread">
            <h3><?= e(ucfirst($req['kind'])) ?> Request</h3>
            <?= badge($req['status']) ?>
        </div>
        <p><?= e($req['details']) ?></p>
        <?php if ($req['status'] === 'open'):
            $mod = $req['kind'] === 'modification';
        ?>
            <p>
                <?= $mod ? 'Save the requested edits below to approve.' : 'Use Cancel Booking above to approve.' ?>
            </p>
            <form method="post">
                <?= csrf() ?>
                <button
                    class="light"
                    name="action"
                    value="decline"
                    data-confirm="Decline this request?"
                    data-danger
                    data-detail="The request will be closed. The reservation will stay unchanged."
                >
                    Decline Request
                </button>
            </form>
        <?php endif; ?>
    </article>
<?php endforeach; ?>
<?php if (in_array($r['status'], ['pending', 'confirmed'], true)): ?>
    <form
        method="post"
        class="panel stack pad"
        data-confirm="Save reservation changes?"
        data-back="Keep Editing"
        data-detail="Changing dates, room type or quantity may update the price and room assignment."
    >
        <?= csrf() ?>
        <h3>Edit Reservation</h3>
        <p>
            <?= $r['submitted_dp'] !== null || $r['verified_dp'] !== null
                ? 'A deposit is attached. Changes to this stay must keep the total price unchanged.'
                : 'Changes to dates, room type or quantity recalculate unpaid stays at current rates and reassign room numbers.' ?>
        </p>
        <div class="pair">
            <?php foreach (
                [
                    'guest_name' => 'Guest name',
                    'email' => 'Email',
                    'phone' => 'Phone',
                    'arrival' => 'Check-in',
                    'departure' => 'Check-out',
                    'people' => 'Guests',
                    'qty' => 'Rooms',
                ]
                as $k => $label
            ):
            ?>
                <label>
                    <?= $label ?>
                    <input
                        name="<?= $k === 'guest_name' ? 'name' : $k ?>"
                        type="<?= match ($k) {
                        'arrival', 'departure' => 'date',
                        'people', 'qty' => 'number',
                        'email' => 'email',
                        default => 'text',
                    } ?>"
                        required
                        value="<?= e($r[$k]) ?>"
                    >
                </label>
            <?php endforeach; ?>
            <label>
                Room type
                <select name="category_id">
                    <?= opts(array_column(rows('SELECT * FROM room_categories'), 'name', 'id'), $r['category_id']) ?>
                </select>
            </label>
        </div>
        <label>
            Special requests
            <textarea name="requests" maxlength="1000"><?= e($r['requests']) ?></textarea>
        </label>
        <?php if ($mod): ?>
            <label class="check">
                <input name="approve" type="checkbox">
                Approve the open modification request with these changes
            </label>
        <?php endif; ?>
        <button name="action" value="edit">Save Reservation</button>
    </form>
<?php endif; ?>
