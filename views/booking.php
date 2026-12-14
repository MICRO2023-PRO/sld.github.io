<?php
$title = 'Reserve your stay';
if (isset($_GET['new']) || isset($_GET['guest_id'])) {
    requireRole($user, ['admin', 'staff']);
}
if (!$user) {
    $categoryId = numberInput($_GET['id'] ?? 0);
    requireListedCategory($categoryId);
    $_SESSION['resume'] = ['id' => $categoryId] + stay($_GET);
    flash('Sign in or create an account to continue your reservation.');
    go('auth/login');
}
requireRole($user, ['customer', 'admin', 'staff']);
$manual = $user['role'] !== 'customer';
if ($manual) {
    $title = 'Create Reservation';
}
if (!$post && (isset($_GET['id']) || isset($_GET['new']))) {
    $initial = $_GET;
    if (isset($_GET['new'])) {
        $initial += [
            'arrival' => today(),
            'departure' => shiftDate(today(), '+1 day'),
            'people' => 1,
        ];
        $initial['id'] = val(
            "SELECT c.id
             FROM room_categories c
             JOIN rooms b ON b.category_id=c.id
             WHERE b.state='available' AND b.is_private=0 AND c.is_private=0
             ORDER BY c.rate,c.id LIMIT 1",
        );
        ensure($initial['id'], 'Add an available public room before creating a reservation.');
    }
    requireListedCategory(numberInput($initial['id']));
    $profile =
        $manual && isset($_GET['guest_id']) ? bookingGuest(numberInput($_GET['guest_id'])) : [];
    $_SESSION['draft'] =
        [
            'id' => numberInput($initial['id']),
            'step' => 1,
            'chooseRoom' => isset($_GET['new']),
            'nonce' => bin2hex(random_bytes(16)),
            'owner' => $user['id'],
            'role' => $user['role'],
        ] +
        stay($initial) +
        $profile;
    go('booking');
}
$d = $_SESSION['draft'] ?? null;
ensure(
    $d && ($d['owner'] ?? null) === $user['id'] && $d['role'] === $user['role'],
    'Choose a room to start your booking.',
);
$step = $d['step'];
$chooseRoom = $manual && ($d['chooseRoom'] ?? false);
$fixedRoom = $step === 1 && !$chooseRoom;
if (!$post && isset($_GET['quote'])) {
    ensure($step === 1);
    try {
        $categoryId = numberInput($_GET['category_id'] ?? $d['id']);
        ensure($chooseRoom || $categoryId === (int) $d['id'], 'Room selection changed. Reopen checkout.');
        requireListedCategory($categoryId);
        $c = category($categoryId);
        $selection = stay($_GET);
        $check = checkBookingDetails($c, $selection);
        $choices = checkoutChoices($c, $selection, $check, $chooseRoom);
        if ($check['issues']) {
            http_response_code(422);
        }
        include __DIR__ . '/stay-summary.php';
    } catch (InputError $ex) {
        ob_clean();
        http_response_code(422);
        echo '<div class="stay-warning">' . e($ex->getMessage()) . '</div>';
    }
    header('X-Booking-Quote: 1');
    ob_end_flush();
    exit();
}
requireListedCategory($d['id']);
$c = category($d['id']);
if ($post) {
    ensure(
        hash_equals($d['nonce'], field($_POST['nonce'] ?? '')),
        'This step has expired. Reopen checkout.',
    );
    if ($manual && $step === 2 && isset($_POST['profile'])) {
        $profile = $_POST['profile'] === 'new' ? [] : bookingGuest(numberInput($_POST['profile']));
        unset($d['guest_id'], $d['name'], $d['email'], $d['phone'], $d['requests']);
        $_SESSION['draft'] = ['nonce' => bin2hex(random_bytes(16))] + $profile + $d;
        go('booking');
    }
    if (isset($_POST['back'])) {
        $step = max(1, $step - 1);
    } else {
        switch ($step) {
            case 1:
                $categoryId = numberInput($_POST['category_id'] ?? $d['id']);
                if ($chooseRoom) {
                    requireListedCategory($categoryId);
                    $c = category($categoryId);
                } else {
                    ensure($categoryId === (int) $d['id'], 'Room selection changed. Reopen checkout.');
                }
                $d = ['id' => $c['id']] + stay($_POST) + $d;
                $check = checkBookingDetails($c, $d);
                break;
            case 2:
                $d = guestInfo($_POST) + $d;
                break;
            case 3:
                ensure(in_array($_POST['method'] ?? '', METHODS, true));
                $d['method'] = $_POST['method'];
                break;
            case 4:
                ensure(isset($_POST['agree']), 'Please accept the booking policies.');
                $d['receipt'] = $_POST['receipt'] ?? '';
                $d['verified_dp'] = $manual && isset($_POST['verified_dp']);
                $id = reserve($user, $d);
                unset($_SESSION['draft']);
                if ($manual) {
                    flash('Reservation confirmed. Verify payment separately in Payment Details.');
                }
                go($manual ? 'admin/reservations' : 'confirmation', ['id' => $id]);
        }
        if (empty($check['issues'])) {
            $step++;
        } else {
            http_response_code(422);
        }
    }
    if (empty($check['issues'])) {
        $_SESSION['draft'] = ['step' => $step, 'nonce' => bin2hex(random_bytes(16))] + $d;
        go('booking');
    }
}
if ($step === 1) {
    $check ??= checkBookingDetails($c, $d);
    $selection = stay($d);
    $choices = checkoutChoices($c, $selection, $check, $chooseRoom);
} else {
    $quote = quoteStay($c, $d);
    if ($step === 4) {
        $_SESSION['draft']['quote'] = $quote;
    }
}
$steps = [1 => 'Booking Details', 'Guest Information', 'Payment Method', 'Review & Deposit'];
$defaults = $manual ? ['name' => '', 'email' => '', 'phone' => ''] : $user;
?>
<section class="checkout wrap section<?= $fixedRoom ? ' booking-details' : '' ?>">
    <?php if ($manual): ?>
        <div class="spread">
            <h1>Create Reservation</h1>
            <a class="btn light" href="?p=admin/reservations">All Reservations</a>
        </div>
        <p>
            <?= isset($d['guest_id'])
                ? 'Existing guest · ' . e($d['name']) . ' · ' . e($d['email'])
                : ($step === 1
                    ? 'Select an existing guest or add a new one in Guest Information.'
                    : 'New guest profile') ?>
        </p>
    <?php endif; ?>
    <div class="panel pad">
        <div class="steps">
            <?php foreach ($steps as $n => $label): ?>
                <div <?= $step === $n ? 'aria-current="step"' : '' ?> class="<?= $step >= $n ? 'done' : '' ?>">
                    <b><?= $n ?></b>
                    <?= $label ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($fixedRoom): ?>
            <h2>Booking Details</h2>
        <?php else: ?>
            <h2><?= $step ?>. <?= $steps[$step] ?></h2>
        <?php endif; ?>
        <?php if ($manual && $step === 2) {
            include __DIR__ . '/admin/booking-guest.php';
        } ?>
        <form method="post" class="stack">
            <?= csrf() . hiddenFields(['nonce' => $d['nonce']]) ?>
            <?php if ($step === 1): ?>
                <?php if ($fixedRoom): ?>
                    <input type="hidden" name="category_id" value="<?= $c['id'] ?>">
                    <div class="booking-room">
                        <img src="<?= e($c['image']) ?>" alt="" decoding="async">
                        <div>
                            <h3><?= e($c['name']) ?></h3>
                            <?= specs($c) ?>
                            <p><b><?= money($c['rate']) ?></b> per room / night</p>
                            <span data-stock="<?= $c['id'] ?>" data-ready="<?= $check['issues'] ? 'no' : 'yes' ?>">
                                <?= e($choices[0]['availability']) ?>
                            </span>
                        </div>
                    </div>
                    <h3 class="stay-heading">Your stay</h3>
                <?php else: ?>
                    <b>Select Your Stay</b>
                <?php endif; ?>
                <div class="pair">
                    <?php searchFields($d); ?>
                </div>
            <?php elseif ($step === 2): ?>
                <div class="pair">
                    <label>
                        Guest name
                        <input
                            name="name"
                            required
                            maxlength="100"
                            value="<?= e($d['name'] ?? $defaults['name']) ?>"
                        >
                    </label>
                    <label>
                        Email
                        <input
                            name="email"
                            type="email"
                            required
                            maxlength="190"
                            value="<?= e($d['email'] ?? $defaults['email']) ?>"
                            <?= $manual && isset($d['guest_id']) ? 'readonly' : '' ?>
                        >
                    </label>
                    <label>
                        Contact number
                        <input
                            name="phone"
                            type="tel"
                            required
                            maxlength="30"
                            value="<?= e($d['phone'] ?? $defaults['phone']) ?>"
                        >
                    </label>
                    <label>
                        Special requests
                        <textarea name="requests" maxlength="1000"><?= e(
                            $d['requests'] ?? '',
                        ) ?></textarea>
                    </label>
                </div>
            <?php elseif ($step === 3): ?>
                <p>
                    Both methods require a 10% down payment now. Pay directly at reception or contact
                    <?= e($h['phone']) ?> for bank transfer instructions.
                    Keep the receipt reference for the next step.
                </p>
                <?php foreach (METHODS as $m): ?>
                    <label class="check panel pad">
                        <input
                            required
                            type="radio"
                            name="method"
                            value="<?= $m ?>"
                            <?= ($d['method'] ?? METHODS[0]) === $m ? 'checked' : '' ?>
                        >
                        <?= $m ?>
                    </label>
                <?php endforeach; ?>
            <?php else: ?>
                <div>
                    <b><?= e($d['name']) ?></b>
                    · <?= e($d['phone']) ?> · <?= e($d['email']) ?>
                    <p><?= e($d['requests']) ?></p>
                    <?= e($d['method']) ?>
                </div>
                <section class="deposit-box stack">
                    <h3>10% down payment · <?= money(depositSplit($quote['total'])[0]) ?></h3>
                    <span>
                        <?= $d['method'] === 'Pay at hotel'
                            ? 'Pay the deposit at hotel reception.'
                            : 'Contact ' . e($h['phone']) . ' for bank transfer instructions.' ?>
                        Payments are handled outside this website. Enter only the receipt reference.
                        Never enter card or account details.
                    </span>
                    <label>
                        Deposit receipt or transfer reference
                        <input name="receipt" required maxlength="100" pattern=".*\S.*" autocomplete="off">
                    </label>
                    <?php if ($manual): ?>
                        <label class="check">
                            <input type="checkbox" name="verified_dp" required>
                            I verified receipt of this deposit against the hotel’s payment records.
                        </label>
                    <?php else: ?>
                        <span>The hotel will verify the deposit before confirming your reservation.</span>
                    <?php endif; ?>
                </section>
                <p><?= e($h['policy'] . ' ' . $h['cancellation']) ?></p>
                <label class="check">
                    <input type="checkbox" name="agree" required>
                    <?= $manual
                        ? 'I reviewed the stay and policies with the guest. This will confirm the reservation.'
                        : 'I agree to the booking and cancellation policies.' ?>
                </label>
            <?php endif; ?>
            <div class="pair booking-overview">
                <?php if ($step === 1 && $chooseRoom): ?>
                    <div role="radiogroup" aria-labelledby="room-heading">
                        <h3 id="room-heading">Choose a room</h3>
                        <div class="room-choices">
                            <?php foreach ($choices as $option): ?>
                                <label class="stay-option">
                                    <img src="<?= e($option['image']) ?>" alt="">
                                    <span>
                                        <b><?= e($option['name']) ?></b>
                                        <span><?= money($option['rate']) ?> / night</span>
                                        <small>Up to <?= quantity(
                                            $option['capacity'],
                                            'guest',
                                        ) ?> per room</small>
                                        <small
                                            data-stock="<?= $option['id'] ?>"
                                            data-ready="<?= $option['availability'] === 'Available'
                                                ? 'yes'
                                                : 'no' ?>"
                                        >
                                            <?= e($option['availability']) ?>
                                        </small>
                                    </span>
                                    <input
                                        type="radio"
                                        name="category_id"
                                        value="<?= $option['id'] ?>"
                                        <?= $option['id'] == $c['id'] ? 'checked' : '' ?>
                                        required
                                    >
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php elseif ($step !== 1): ?>
                    <div>
                        <h3>Selected Room</h3>
                        <img class="thumb" src="<?= e($c['image']) ?>" alt="">
                        <b><?= e($c['name']) ?></b>
                        <p>
                            <?= money($c['rate']) ?> per room / night
                            <br>
                            <small>Up to <?= quantity($c['capacity'], 'guest') ?> per room</small>
                        </p>
                    </div>
                <?php endif; ?>
                <div class="booking-summary">
                    <h3>Stay Summary</h3>
                    <?php if ($step === 1): ?>
                        <div id="quote" aria-live="polite" aria-atomic="true">
                            <?php include __DIR__ . '/stay-summary.php'; ?>
                        </div>
                    <?php else: ?>
                        <small><?= stayText($d) ?></small>
                        <?php breakdown($quote); ?>
                    <?php endif; ?>
                </div>
            </div>
            <div class="spread booking-actions">
                <?php if ($step === 1): ?>
                    <a class="btn light" data-stay-back href="<?= e(
                        url('rooms', $selection),
                    ) ?>">Back</a>
                <?php else: ?>
                    <button type="submit" class="light" name="back" formnovalidate>Back</button>
                <?php endif; ?>
                <button
                    type="submit"
                    data-continue
                    <?= $step === 1 && $check['issues'] ? 'disabled' : '' ?>
                >
                    <?= $step === 4
                        ? ($manual
                            ? 'Confirm Reservation'
                            : 'Submit for Verification')
                        : 'Continue to ' . $steps[$step + 1] ?>
                    <?= icon('arrow-right') ?>
                </button>
            </div>
        </form>
    </div>
</section>
