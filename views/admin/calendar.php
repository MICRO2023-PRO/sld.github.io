<?php
$title = 'Calendar';
$mode = $_GET['mode'] ?? 'week';
ensure(in_array($mode, ['day', 'week', 'month'], true));
$date = dateInput($_GET['date'] ?? today());
$start = $mode === 'month' ? substr($date, 0, 7) . '-01' : $date;
$end = shiftDate($start, "+1 $mode");
$days = [];
for ($d = $start; $d < $end; $d = shiftDate($d, '+1 day')) {
    $days[] = $d;
}
$events = rows(
    "SELECT r.*,x.room_id
     FROM reservations r
     JOIN reservation_rooms x ON r.id=x.reservation_id
     WHERE r.status<>'cancelled' AND r.arrival<? AND r.departure>=?
     ORDER BY r.arrival",
    [$end, $start],
);
$grid = [];
foreach ($events as $event) {
    $last = $event['checked_out_at']
        ? substr($event['checked_out_at'], 0, 10)
        : $event['departure'];
    foreach ($days as $day) {
        if ($day >= $event['arrival'] && $day < $last) {
            $grid[$event['room_id']][$day] = $event;
        }
    }
}
?>
<h1>Reservation Calendar</h1>
<div class="spread">
    <form class="inline calendar-controls" data-auto-filter>
        <?= hiddenFields(['p' => $page]) ?>
        <input aria-label="Start date" type="date" name="date" value="<?= $date ?>">
        <select aria-label="View" name="mode">
            <?= opts(['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'], $mode) ?>
        </select>
        <a class="btn light" href="?p=admin/calendar">Clear</a>
        <noscript><button>Show</button></noscript>
    </form>
    <div class="inline" data-filter-links>
        <?php foreach (['-1' => 'Previous', '+1' => 'Next'] as $n => $label): ?>
            <a
                class="btn light"
                href="<?= e(url($page, ['mode' => $mode, 'date' => shiftDate($start, "$n $mode")])) ?>"
            >
                <?= $label ?>
            </a>
        <?php endforeach; ?>
    </div>
</div>
<div class="inline">
    <?php foreach (
        ['available', 'pending', 'confirmed', 'checked-in', 'checked-out', 'maintenance']
        as $status
    ) {
        echo badge($status);
    }
    ?>
</div>
<div data-filter-results class="stack" aria-live="polite">
    <div class="table calendar">
        <table>
            <tr>
                <th>Room</th>
                <?php foreach ($days as $day): ?>
                    <th>
                        <a href="?p=admin/calendar&mode=day&date=<?= $day ?>"><?= nice($day, 'D, M j') ?></a>
                    </th>
                <?php endforeach; ?>
            </tr>
            <?php foreach (rows("SELECT * FROM rooms WHERE state<>'archived' ORDER BY number") as $b): ?>
                <tr>
                    <th><?= e($b['number']) ?> <?= $b['is_private'] ? badge('private') : '' ?></th>
                    <?php foreach ($days as $day):
                        $item = $grid[$b['id']][$day] ?? null;
                    ?>
                        <td>
                            <?php if ($item): ?>
                                <a href="?p=admin/reservations&id=<?= $item['id'] ?>">
                                    <?= badge($item['status']) ?>
                                    <br>
                                    <?= e($item['guest_name']) ?>
                                </a>
                            <?php else: ?>
                                <?php echo badge($b['state']); ?>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <h3>Arrivals &amp; Departures</h3>
    <div class="panel pad">
        <?php $count = 0; ?>
        <?php foreach ($days as $day): ?>
            <?php foreach ($events as $event): ?>
                <?php
                if ($event['arrival'] !== $day && $event['departure'] !== $day) {
                    continue;
                }
                $count++;
                $roomNumber = val('SELECT number FROM rooms WHERE id=?', [$event['room_id']]);
                ?>
                <div class="spread line">
                    <b><?= nice($day) ?> · <?= $event['arrival'] === $day ? 'Arrival' : 'Departure' ?></b>
                    <a href="?p=admin/reservations&id=<?= $event['id'] ?>">
                        <?= e($event['guest_name']) ?> · Room <?= e($roomNumber) ?>
                    </a>
                    <?= badge($event['status']) ?>
                </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
        <?php if (!$count): ?>
            <?= emptyState('No arrivals or departures.') ?>
        <?php endif; ?>
    </div>
</div>
