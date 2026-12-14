<?php
$title = 'Payment History';
echo '<h1>Payment History</h1>';
historyTable(
    rows(RES_SQL . ' WHERE guest_id=? ORDER BY r.created_at DESC', [$user['guest_id']]),
    false,
    true,
);
