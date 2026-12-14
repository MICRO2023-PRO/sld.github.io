<?php
require_once __DIR__ . '/../app/dining.php';
$title = 'Kornerstone Order';

if ($post) {
    $token = diningOrderToken($_POST['receipt'] ?? null);
    if (!val('SELECT id FROM dining_orders WHERE receipt_token=?', [$token])) {
        $fulfillment = $_POST['fulfillment'] ?? 'pickup';
        ensure(in_array($fulfillment, ['pickup', 'room'], true), 'Choose pickup or room delivery.');
        $roomNumber = $fulfillment === 'room' ? field($_POST['room_number'] ?? '', 16) : null;
        run(
            'INSERT INTO dining_orders (receipt_token, guest_name, guest_phone, items, room_number)
             VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id=id',
            [
                $token,
                field($_POST['guest_name'] ?? ''),
                phoneInput($_POST['guest_phone'] ?? ''),
                json_encode(diningOrderItems($_POST['items'] ?? null), JSON_THROW_ON_ERROR),
                $roomNumber,
            ],
        );
    }
    $_SESSION['last_dining_order'] = $token;
    go($page, ['receipt' => $token]);
}

$token = diningOrderToken($_GET['receipt'] ?? null);
$order = one(
    'SELECT id, items, status, staff_note, room_number FROM dining_orders WHERE receipt_token=?',
    [$token],
);
if (!$order) {
    http_response_code(404);
    ensure(false, 'Order not found.');
}
$statusText = [
    'pending' => 'The hotel has received your order. Check this page for confirmation.',
    'confirmed' => $order['room_number'] === null
        ? 'The hotel confirmed your order for counter pickup.'
        : 'The hotel confirmed your order for room delivery.',
    'declined' => 'The hotel could not confirm this order.',
];
?>
<section class="wrap section receipt">
    <article class="panel pad stack">
        <h1>Kornerstone Order #<?= (int) $order['id'] ?></h1>
        <div><?= badge($order['status']) ?></div>
        <p><b><?= e(diningDestination($order['room_number'])) ?></b></p>
        <p><?= e($statusText[$order['status']]) ?></p>
        <?php if ($order['staff_note'] !== ''): ?>
            <p><b>Note from the hotel</b><br><?= e($order['staff_note']) ?></p>
        <?php endif; ?>
        <?php require __DIR__ . '/partials/dining-order-items.php'; ?>
        <div class="inline">
            <a class="btn" href="<?= e(url($page, ['receipt' => $token])) ?>">Refresh Status</a>
            <a class="link" href="?p=kornerstone">Back to Menu</a>
        </div>
    </article>
</section>
