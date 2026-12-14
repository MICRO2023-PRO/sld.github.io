<?php
if (PHP_SAPI !== 'cli' || !preg_match('/^aurelia_test_[a-f0-9]{10}$/D', getenv('DB_NAME'))) {
    exit(2);
}
require __DIR__ . '/../app/common.php';
require __DIR__ . '/../app/inventory.php';
require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/booking.php';
$user = one(
    "SELECT g.user_id id,g.id guest_id,'customer' role FROM guests g WHERE user_id IS NOT NULL",
);
$_SESSION['uid'] = $user['id'];
$draft = [
    'id' => 3,
    'name' => 'QA Race',
    'email' => 'stay@example.org',
    'phone' => '09001234567',
    'requests' => '',
    'arrival' => shiftDate(today(), '+100 days'),
    'departure' => shiftDate(today(), '+102 days'),
    'qty' => 3,
    'people' => 5,
    'method' => 'Bank transfer',
];
$draft['receipt'] = 'QA-RACE';
$draft['quote'] = quoteStay(category(3), $draft);
echo "ready\n";
fgets(STDIN);
try {
    reserve($user, $draft);
    echo "reserved\n";
} catch (InputError $e) {
    echo "unavailable\n";
}
