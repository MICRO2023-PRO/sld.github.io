<?php
$title = 'Dashboard';
$gid = $user['guest_id'];
$upcoming = rows(
    RES_SQL .
        " WHERE guest_id=? AND r.status IN ('pending','confirmed','checked-in') ORDER BY arrival",
    [$gid],
);
$past = val("SELECT COUNT(*) FROM reservations WHERE guest_id=? AND status='checked-out'", [$gid]);
$spent = val(
    "SELECT SUM(IF(e.status='refunded',-e.amount,e.amount))
     FROM payments p
     JOIN payment_events e ON e.payment_id=p.id
     JOIN reservations r ON r.id=p.reservation_id
     WHERE guest_id=? AND e.status IN ('deposit','paid','refunded')",
    [$gid],
);
?>
<h1>
    Good <?= date('G') < 12 ? 'morning' : (date('G') < 18 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', $user['name'])[0]) ?>!
</h1>
<p>Manage your reservations, profile, and stay with us.</p>
<?php metrics([
    'Upcoming' => [count($upcoming) . ' reservations', 'bed-double'],
    'Past Stays' => [$past . ' stays', 'calendar-check'],
    'Total Spent' => [money($spent), 'wallet'],
]);
?>
<div class="spread">
    <h3>Upcoming Reservations</h3>
    <a href="?p=customer/reservations">View All</a>
</div>
<?php if (!$upcoming): ?>
    <div class="panel pad center">
        <?= emptyState('No upcoming reservations.') ?>
        <a class="btn" href="?p=rooms">Browse Rooms</a>
    </div>
<?php endif; ?>
<?php foreach (array_slice($upcoming, 0, 3) as $r): ?>
    <div class="panel pad spread">
        <div>
            <img class="thumb" alt="" src="<?= e(category($r['category_id'])['image']) ?>">
            <small><?= e($r['reference']) ?></small>
            <h3><?= e($r['room_name']) ?></h3>
            <?= nice($r['arrival']) ?> – <?= nice($r['departure']) ?>
        </div>
        <div>
            <b><?= money($r['total']) ?></b>
            <?= badge(paymentLabel($r)) ?>
            <a class="link" href="?p=customer/reservations&id=<?= $r['id'] ?>">
                Manage Booking <?= icon('arrow-right') ?>
            </a>
        </div>
    </div>
<?php endforeach; ?>
<article class="panel pad">
    <div class="spread">
        <h3>Recent Activity</h3>
        <a href="?p=customer/notifications">View All</a>
    </div>
    <?php activity($user['id'], 4); ?>
</article>
