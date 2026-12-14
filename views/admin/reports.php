<?php
require_once __DIR__ . '/../../app/reports.php';
$title = 'Reports & Analytics';
$from = dateInput(
    $_GET['from'] ?? date('Y-m-01', strtotime('-5 months', strtotime(date('Y-m-01')))),
);
$to = dateInput($_GET['to'] ?? today());
ensure(
    $to >= $from && $to <= shiftDate($from, '+5 years'),
    'Choose a reporting window up to five years.',
);
[$months, $performance, $payments] = analytics($from, $to);
$used = array_sum(array_column($performance, 'occupied_nights'));
$days = nights(['arrival' => $from, 'departure' => $to]) + 1;
$inventory = val("SELECT COUNT(*) FROM rooms WHERE state='available'");
$percent = round(($used / max(1, $days * $inventory)) * 100, 2) . '%';
$groups = [
    'Occupancy' => [
        ['From', 'Through', 'Occupied nights', 'Current rooms', 'Occupancy'],
        [[$from, $to, $used, $inventory, $percent]],
    ],
    'Monthly Trends' => [
        ['Month', 'Bookings', 'Collected (PHP)', 'Refunded (PHP)', 'Net (PHP)'],
        $months,
    ],
    'Room Performance' => [
        ['Category', 'Room', 'Current state', 'Stays', 'Occupied nights', 'Base value (PHP)'],
        $performance,
    ],
    'Payment Events' => [['Status', 'Method', 'Events', 'Amount (PHP)'], $payments],
];
if (isset($_GET['csv'])) {
    exportReports($groups);
}
?>
<div class="spread">
    <h1>Reports &amp; Analytics</h1>
    <a data-filter-link class="btn" href="<?= e(url($page, compact('from', 'to') + ['csv' => 1])) ?>">
        <?= icon('download') ?>Export CSV
    </a>
</div>
<form class="inline filters" data-auto-filter>
    <?= hiddenFields([ 'p' => $page, ]) ?>
    <label>
        From
        <input name="from" type="date" value="<?= $from ?>" required>
    </label>
    <label>
        Through
        <input name="to" type="date" value="<?= $to ?>" required>
    </label>
    <a class="btn light" href="?p=admin/reports">Clear</a>
    <noscript><button>Apply Dates</button></noscript>
</form>
<div data-filter-results class="stack" aria-live="polite">
    <?php metrics([
        'Net revenue' => [money(array_sum(array_column($months, 4))), 'wallet'],
        'Bookings created' => [array_sum(array_column($months, 1)), 'calendar-days'],
        'Occupancy' => [$percent, 'bed-double'],
    ]);
    ?>
    <p>
        Occupancy uses actual stays against today's sellable inventory over the selected dates. Room value
        excludes discounts, taxes and fees. Payment events count each recorded status change separately.
    </p>
    <?php foreach ($groups as $label => [$cols, $data]) {
        echo '<h3>' . e($label) . '</h3>';
        if ($data) {
            reportTable($cols, $data);
        } else {
            echo emptyState('No records in this period.');
        }
    }
    ?>
</div>
