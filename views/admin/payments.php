<?php
$title = 'Payments';
if (!isset($_GET['id'])) {
    echo '<h1>Payments</h1>';
    $records = reservationList(true);
    echo '<div data-filter-results aria-live="polite">';
    historyTable($records, true, true);
    echo '</div>';
    return;
}
$id = numberInput($_GET['id']);
if ($post) {
    verifyPayment($id, $user, $_POST);
    flash('Payment record updated.');
    go($page, ['id' => $id]);
}
$r = reservation($id, $user);
$actions = paymentActions($r);
?>
<a href="?p=admin/payments">← All payments</a>
<h1><?= e($r['reference']) ?></h1>
<section class="panel pad">
    <?php staySummary($r); ?>
    <a href="?p=admin/reservations&id=<?= $id ?>">View Reservation</a>
    <?php if ($r['invoice_id']): ?>
        ·
        <a href="?p=confirmation&invoice=1&id=<?= $id ?>">View & Print Invoice</a>
    <?php endif; ?>
</section>
<?php if ($actions):
    $amount = reset($actions);
    $next = array_keys($actions);
    $label = match ($next[0]) {
        'deposit' => 'Verify 10% Down Payment',
        'paid' => 'Record Remaining Balance',
        'refunded' => 'Record Refund',
        default => 'Record Status',
    };
?>
    <form
        method="post"
        class="stack panel pad"
        data-confirm="<?= e($label) ?>?"
        data-detail="This records <?= money($amount) ?> in the hotel’s records. It won’t charge or refund the guest."
    >
        <?= csrf() . hiddenFields(['amount' => $amount]) ?>
        <h3>Manual Verification</h3>
        <p>
            Verify <?= money($amount) ?> outside the website first. Check the reference against your payment records and make sure it hasn’t been used before.
        </p>
        <?php if (count($next) === 1):
            echo hiddenFields(['status' => $next[0]]);
        else:
        ?>
            <label>
                New status
                <select name="status"><?= opts(array_combine($next, array_map('ucfirst', $next)), '') ?></select>
            </label>
        <?php endif; ?>
        <label>
            Receipt reference or verification note
            <input name="evidence" maxlength="160" required placeholder="Never enter bank or card details">
        </label>
        <label class="check">
            <input type="checkbox" name="verified" required>
            I verified this status for <?= money($amount) ?>.
        </label>
        <button><?= e($label) ?></button>
    </form>
<?php endif; ?>
<h3>Transaction History</h3>
<?php foreach (
    rows(
        'SELECT x.*,u.name
         FROM payment_events x
         LEFT
         JOIN users u ON u.id=x.actor
         WHERE payment_id=?
         ORDER BY x.id DESC',
        [$r['payment_id']],
    )
    as $event
):
?>
    <div class="panel pad">
        <div class="spread">
            <?= badge($event['status']) ?> <?= money($event['amount']) ?> <?= nice($event['created_at'], 'M j, Y g:i A') ?>
        </div>
        <?= e($event['name'] . ' · ' . $event['evidence']) ?>
    </div>
<?php endforeach; ?>
