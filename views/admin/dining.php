<?php
require_once __DIR__ . '/../../app/dining.php';
$title = 'Dining Orders';
if ($post) {
    $id = numberInput($_POST['id'] ?? 0);
    $status = $_POST['status'] ?? '';
    ensure(in_array($status, ['confirmed', 'declined'], true), 'Choose how to respond to the order.');
    transaction(function () use ($id, $status) {
        $updated = run(
            "UPDATE dining_orders SET status=?, staff_note=?, reviewed_at=NOW() WHERE id=? AND status='pending'",
            [$status, field($_POST['note'] ?? '', 250, false), $id],
        );
        ensure($updated->rowCount() === 1, 'This order has already been reviewed or no longer exists.');
        audit('dining.' . $status, (string) $id);
    });
    flash('Order ' . $status . '.');
    go($page);
}

$pending = rows("SELECT id, guest_name, guest_phone, items, status, created_at, room_number
    FROM dining_orders WHERE status='pending' ORDER BY id LIMIT 100");
$recent = rows("SELECT id, guest_name, guest_phone, items, status, staff_note, room_number
    FROM dining_orders WHERE status<>'pending' ORDER BY reviewed_at DESC, id DESC LIMIT 30");
?>
<h1>Dining Orders</h1>
<h2>Awaiting Review</h2>
<?php if (!$pending): ?>
    <?= emptyState('No dining orders awaiting review.') ?>
<?php endif; ?>
<?php foreach ($pending as $order): ?>
    <article class="panel pad stack">
        <h3>Order #<?= (int) $order['id'] ?> · <?= e($order['guest_name']) ?></h3>
        <p><?= e($order['guest_phone']) ?> · <?= e(date('M j, g:i A', strtotime($order['created_at']))) ?></p>
        <p><b><?= e(diningDestination($order['room_number'])) ?></b></p>
        <?php require __DIR__ . '/../partials/dining-order-items.php'; ?>
        <form method="post" class="stack">
            <?= csrf() . hiddenFields(['id' => $order['id']]) ?>
            <label>
                Note to guest
                <input name="note" maxlength="250" placeholder="Pickup or delivery time, or reason for declining">
            </label>
            <div class="inline">
                <button name="status" value="confirmed">Confirm Order</button>
                <button class="light" name="status" value="declined">Decline</button>
            </div>
        </form>
    </article>
<?php endforeach; ?>
<?php if ($recent): ?>
    <h2>Recently Reviewed</h2>
    <?php foreach ($recent as $order): ?>
        <details class="panel pad">
            <summary>Order #<?= (int) $order['id'] ?> · <?= e($order['guest_name']) ?> <?= badge($order['status']) ?></summary>
            <p><?= e($order['guest_phone']) ?></p>
            <p><b><?= e(diningDestination($order['room_number'])) ?></b></p>
            <?php require __DIR__ . '/../partials/dining-order-items.php'; ?>
            <?php if ($order['staff_note'] !== ''): ?><p><?= e($order['staff_note']) ?></p><?php endif; ?>
        </details>
    <?php endforeach; ?>
<?php endif; ?>
