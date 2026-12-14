<?php
require_once __DIR__ . '/../../app/reports.php';
$title = 'Hotel Overview';
$rooms = rows("SELECT b.*, (b.is_private OR c.is_private) AS is_private
    FROM rooms b JOIN room_categories c ON c.id=b.category_id WHERE b.state<>'archived'");
$states = array_count_values(
    array_map(function ($room) {
        $state = roomState($room, today());
        return $state === 'available' && $room['is_private'] ? 'private' : $state;
    }, $rooms),
);
$occupied = $states['occupied'] ?? 0;
$available = $states['available'] ?? 0;
$inventory = count($rooms) - ($states['maintenance'] ?? 0);
$revenue = val(
    "SELECT COALESCE(SUM(IF(status IN ('paid','deposit'),amount,IF(status='refunded',-amount,0))),0)
     FROM payment_events",
);
[$months] = analytics(date('Y-m-01', strtotime('-5 months', strtotime(date('Y-m-01')))), today());
?>
<div class="spread">
    <h1>Hotel Overview</h1>
    <div class="inline">
        <a href="?p=admin/calendar&mode=day"><?= nice(today(), 'l, F j, Y') ?> <?= icon(
     'calendar-days',
 ) ?></a>
        <a class="btn" href="?p=booking&new=1"><?= icon('calendar-plus') ?> Create Reservation</a>
    </div>
</div>
<?php metrics([
    'Total bookings' => [val('SELECT COUNT(*) FROM reservations'), 'calendar-check'],
    'Available rooms' => [$available, 'bed-double'],
    'Occupied rooms' => [$occupied, 'key-round'],
    'Net revenue' => [money($revenue), 'wallet'],
    "Today's check-ins" => [
        val("SELECT COUNT(*) FROM reservations WHERE arrival=CURDATE() AND status<>'cancelled'"),
        'log-in',
    ],
    "Today's check-outs" => [
        val("SELECT COUNT(*) FROM reservations WHERE departure=CURDATE() AND status<>'cancelled'"),
        'log-out',
    ],
    'Occupancy' => [round(($occupied / max(1, $inventory)) * 100, 1) . '%', 'chart-pie'],
    'Open requests' => [
        val("SELECT COUNT(*) FROM cancellation_requests WHERE status='open'"),
        'bell',
    ],
]); ?>
<a href="?p=admin/reservations&open=1">Review guest requests →</a>
<div class="pair">
    <?php
    trendChart('Revenue Collected', $months, 2);
    trendChart('Booking Trends', $months, 1);
    ?>
</div>
<h3>Room Categories</h3>
<?php reportTable(
    ['Category', 'Rooms', 'Sellable inventory', 'Rate (₱)'],
    rows(
        "SELECT c.name,COUNT(b.id),SUM(IF(b.state='available' AND b.is_private=0 AND c.is_private=0,1,0)),c.rate
         FROM room_categories c
         LEFT
         JOIN rooms b ON b.category_id=c.id
         GROUP BY c.id,c.name,c.rate,c.is_private",
    ),
); ?>
<div class="spread">
    <h3>Recent Reservations</h3>
    <a href="?p=admin/reservations">View All</a>
</div>
<?php historyTable(rows(RES_SQL . ' ORDER BY r.created_at DESC LIMIT 8'), true); ?>
