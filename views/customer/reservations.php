<?php
$title = 'My Reservations';
if (isset($_GET['id'])) {

    $r = reservation(numberInput($_GET['id']), $user);
    $eligible = in_array($r['status'], ['pending', 'confirmed'], true);
    if ($post) {
        ensure($eligible);
        $kind = $_POST['kind'] ?? '';
        ensure(in_array($kind, ['cancellation', 'modification'], true));
        transaction(function () use ($r, $kind) {
            ensure(
                in_array(
                    val('SELECT status FROM reservations WHERE id=? FOR UPDATE', [$r['id']]),
                    ['pending', 'confirmed'],
                    true,
                ),
            );
            ensure(
                !val(
                    "SELECT id FROM cancellation_requests WHERE reservation_id=? AND status='open'",
                    [$r['id']],
                ),
                'A request is already open.',
            );
            run('INSERT INTO cancellation_requests(reservation_id,kind,details) VALUES(?,?,?)', [
                $r['id'],
                $kind,
                field($_POST['details'] ?? '', 1000),
            ]);
            notifyGuest(
                $r['guest_id'],
                "Your $kind request for " . $r['reference'] . ' is under review.',
            );
            audit('request.' . $kind, $r['reference']);
        });
        flash('Request submitted for hotel review.');
        go($page, ['id' => $r['id']]);
    }
?>
<a href="?p=customer/reservations">← All reservations</a>
<h1><?= e($r['reference']) ?></h1>
<article class="panel pad">
    <?php staySummary($r); ?>
    <a class="btn light" href="?p=confirmation&id=<?= $r['id'] ?>">View Confirmation</a>
</article>
<?php
    $open = false;
    foreach (
        rows('SELECT * FROM cancellation_requests WHERE reservation_id=? ORDER BY id DESC', [
            $r['id'],
        ])
        as $req
    ):
        $open = $open || $req['status'] === 'open';
?>
    <article class="panel pad">
        <?= e(ucfirst($req['kind'])) ?> <?= badge($req['status']) ?>
        <p><?= e($req['details']) ?></p>
    </article>
<?php endforeach; ?>
<?php if ($eligible && !$open): ?>
    <form
        method="post"
        class="panel pad stack"
        data-confirm="Submit this request?"
        data-back="Keep Editing"
        data-detail="The hotel will review your request. Your reservation stays the same until approval."
    >
        <?= csrf() ?>
        <h3>Request a Change</h3>
        <p><?= e($h['cancellation']) ?></p>
        <label>
            Request type
            <select name="kind">
                <option value="modification">Modify reservation</option>
                <option value="cancellation">Cancel reservation</option>
            </select>
        </label>
        <label>
            Details or reason
            <textarea name="details" required maxlength="1000"></textarea>
        </label>
        <button>Submit Request</button>
    </form>
<?php endif;
} else {
    echo '<h1>My Reservations</h1><h3>Upcoming & Current</h3>';
    historyTable(
        rows(
            RES_SQL .
                " WHERE guest_id=? AND r.status IN ('pending','confirmed','checked-in') ORDER BY arrival",
            [$user['guest_id']],
        ),
    );
    echo '<h3>Previous & Cancelled</h3>';
    historyTable(
        rows(
            RES_SQL .
                " WHERE guest_id=? AND r.status IN ('checked-out','cancelled') ORDER BY arrival DESC",
            [$user['guest_id']],
        ),
    );
}
