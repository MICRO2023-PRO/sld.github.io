<?php
const METHODS = ['Pay at hotel', 'Bank transfer'];
function guestInfo(array $data): array
{
    return [
        'name' => field($data['name'] ?? ''),
        'email' => emailInput($data['email'] ?? ''),
        'phone' => phoneInput($data['phone'] ?? ''),
        'requests' => field($data['requests'] ?? '', 1000, false),
    ];
}

function nights($s): int
{
    return (new DateTimeImmutable($s['arrival']))->diff(
        new DateTimeImmutable($s['departure']),
    )->days;
}

function checkBookingDetails(array $c, array $s): array
{
    $available = count(freeRooms($c['id'], $s));
    $people = $s['people'];
    $qty = $s['qty'];
    $capacity = $c['capacity'];
    $minimum = (int) ceil($people / $capacity);
    $issues = [];
    if ($qty < $minimum) {
        $issues[] =
            'Each room fits up to ' .
            quantity($capacity, 'guest') .
            '. For ' .
            quantity($people, 'guest') .
            ', choose at least ' .
            quantity($minimum, 'room') .
            '.';
    }
    if (!$available) {
        $issues[] =
            'No rooms of this type are available for the full stay. Try different dates or another room type.';
    } elseif ($available < $qty) {
        $issues[] =
            'Only ' .
            quantity($available, 'room') .
            ($available === 1 ? ' is' : ' are') .
            ' available for the full stay. Choose another room type or change your dates.';
    } elseif ($minimum > min($available, 10)) {
        $issues[] =
            'This group needs more rooms than can be booked for these dates. Try another room type or contact the hotel.';
    }

    // Suggest a valid room count for the actual party. Never silently change guests or charges.
    $maxRooms = min($available, 10);
    $suggested = $issues && $minimum <= $maxRooms ? max($minimum, min($qty, $maxRooms)) : null;
    return ['issues' => $issues, 'suggested' => $suggested, 'available' => $available];
}

function checkoutChoices(array $c, array $s, array $check, bool $chooseRoom): array
{
    $choices = $chooseRoom ? rows(
        "SELECT c.id,c.name,c.capacity,c.rate,
        COALESCE((SELECT path FROM room_images WHERE category_id=c.id ORDER BY id DESC LIMIT 1),'assets/images/entrance.jpg') image
        FROM room_categories c WHERE c.is_private=0 AND EXISTS (
            SELECT 1 FROM rooms b WHERE b.category_id=c.id AND b.is_private=0
            AND (b.state='available' OR (c.id=? AND b.state='maintenance'))
        ) ORDER BY c.rate,c.id",
        [$c['id']],
    ) : [$c];
    foreach ($choices as &$option) {
        $available =
            $option['id'] == $c['id'] ? $check['available'] : count(freeRooms($option['id'], $s));
        $option['availability'] =
            $available < $s['qty']
                ? $available . ' available'
                : ($s['people'] > $s['qty'] * $option['capacity']
                    ? 'More rooms needed'
                    : 'Available');
    }
    return $choices;
}

function quoteStay($c, $s): array
{
    $hotel = hotel();
    $promo = val(
        'SELECT MAX(discount_pct) FROM promotions WHERE min_nights<=? AND valid_until>=?',
        [nights($s), $s['arrival']],
    );
    // Work in centavos and integer basis points, rounding each line once.
    $base = (int) round($c['rate'] * 100) * nights($s) * $s['qty'];
    $pct = fn($amount, $rate) => intdiv($amount * (int) round((float) $rate * 100) + 5000, 10000);
    $saving = $pct($base, $promo);
    $tax = $pct($base - $saving, $hotel['tax_pct']);
    $fee = $pct($base - $saving, $hotel['fee_pct']);
    $total = $base - $saving + $tax + $fee;
    ensure($total < 1000000000000, 'Contact the hotel for a group quotation.');
    return [
        'subtotal' => $base / 100,
        'discount' => $saving / 100,
        'tax' => $tax / 100,
        'fee' => $fee / 100,
        'total' => $total / 100,
    ];
}
// Split the final price in centavos, rounding half a centavo up.
function depositSplit($total): array
{
    $cents = (int) round((float) $total * 100);
    $deposit = min($cents, max(1, intdiv($cents + 5, 10)));
    return [
        number_format($deposit / 100, 2, '.', ''),
        number_format(($cents - $deposit) / 100, 2, '.', ''),
    ];
}

function awaitingDeposit($r): bool
{
    return $r['submitted_dp'] !== null && $r['verified_dp'] === null;
}

function paymentLabel($r): string
{
    if ($r['payment_status'] !== 'pending') {
        return $r['payment_status'];
    }
    if ($r['verified_dp'] !== null) {
        return 'deposit paid';
    }
    if (awaitingDeposit($r) && $r['status'] === 'cancelled') {
        return 'unverified';
    }
    return awaitingDeposit($r) ? 'deposit pending' : 'pending';
}

function breakdown($q, bool $estimate = false): void
{
    foreach (
        [
            'subtotal' => 'Subtotal',
            'discount' => 'Stay discount',
            'tax' => 'Tax',
            'fee' => 'Service fee',
            'total' => $estimate ? 'Estimated total' : 'Total',
        ]
        as $k => $label
    ) {
        if ($k === 'discount' && !$q[$k]) {
            continue;
        }
        echo '<div class="spread line ' .
            $k .
            '"><span>' .
            $label .
            '</span><b>' .
            ($k === 'discount' ? '−' : '') .
            money($q[$k]) .
            '</b></div>';
    }
    [$deposit, $balance] = depositSplit($q['total']);
    if (!isset($q['payment_status'])) {
        echo '<div class="deposit-box"><div class="spread"><b>10% down payment</b><b>' .
            money($deposit) .
            '</b></div><div class="spread"><span>Balance after deposit</span><span>' .
            money($balance) .
            '</span></div></div>';
    } elseif ($q['verified_dp'] !== null || awaitingDeposit($q)) {
        $paid = $q['verified_dp'] !== null;
        $label = $paid ? '10% down payment verified' : '10% down payment awaiting verification';
        if (!$paid && $q['status'] === 'cancelled') {
            $label = 'Cancelled · Deposit unverified';
        }
        if ($q['payment_status'] === 'refunded') {
            $label = '10% down payment refunded';
        }
        $due =
            $q['status'] === 'cancelled' ||
            in_array($q['payment_status'], ['paid', 'refunded'], true)
                ? 0
                : $balance;
        echo '<div class="deposit-box"><div class="spread"><b>' .
            $label .
            '</b><b>' .
            money($deposit) .
            '</b></div><div class="spread"><span>' .
            ($paid ? 'Remaining balance' : 'Balance after deposit') .
            '</span><span>' .
            money($due) .
            '</span></div></div>';
    }
}

function notifyGuest($guestId, $message): void
{
    if (hotel()['notify']) {
        run(
            'INSERT INTO notifications(user_id,body) SELECT user_id,?
             FROM guests
             WHERE id=? AND user_id IS NOT NULL',
            [$message, $guestId],
        );
    }
}

function allocate($id, $c, $s, $rooms): void
{
    ensure(
        count($rooms) >= $s['qty'] && $s['people'] <= $s['qty'] * $c['capacity'],
        'These rooms are no longer available. Please select another stay.',
    );
    foreach (array_slice($rooms, 0, $s['qty']) as $room) {
        run('INSERT INTO reservation_rooms VALUES(?,?,?,?)', [
            $id,
            $room['id'],
            $c['name'],
            $c['rate'],
        ]);
        $values = [];
        for ($d = $s['arrival']; $d < $s['departure']; $d = shiftDate($d, '+1 day')) {
            array_push($values, $room['id'], $d, $id);
        }
        run(
            'INSERT INTO room_nights VALUES ' . implode(',', array_fill(0, nights($s), '(?,?,?)')),
            $values,
        );
    }
}

function paymentEvent($payment, $status, $amount, $evidence = ''): void
{
    run('INSERT INTO payment_events(payment_id,status,amount,evidence,actor) VALUES(?,?,?,?,?)', [
        $payment,
        $status,
        $amount,
        $evidence,
        $_SESSION['uid'] ?? null,
    ]);
}

function bookingGuest($id, $lock = false): array
{
    $guest = one(
        'SELECT id AS guest_id,name,email,phone FROM guests WHERE id=?' .
            ($lock ? ' FOR UPDATE' : ''),
        [$id],
    );
    ensure($guest, 'Guest profile not found. Select another guest.');
    return $guest;
}

function reserve($user, $draft): int
{
    $s = stay($draft);
    $g = guestInfo($draft);
    $method = $draft['method'];
    requireRole($user, ['customer', 'admin', 'staff']);
    ensure(in_array($method, METHODS, true));
    $manual = $user['role'] !== 'customer';
    $receipt = field($draft['receipt'] ?? '', 100, false);
    ensure($receipt !== '', 'Enter the receipt reference for the 10% down payment.');
    ensure(
        !$manual || !empty($draft['verified_dp']),
        'Verify the 10% down payment before confirming.',
    );
    $guestId = $manual ? $draft['guest_id'] ?? null : $user['guest_id'];
    ensure($manual || $guestId, 'A guest profile is required.');
    $c = category($draft['id']);
    ensure(fits($c, $s), 'No longer available for these dates.');
    $q = quoteStay($c, $s);
    ensure($q === $draft['quote'], 'Prices changed. Please review the stay again.');
    return transaction(function () use ($manual, $guestId, $c, $s, $g, $method, $q, $receipt) {
        $c = category($c['id'], true);
        $rooms = freeRooms($c['id'], $s, 0, true);
        ensure($q === quoteStay($c, $s), 'Prices changed. Please review the stay again.');
        $ref = 'AGH-' . date('Y') . '-' . strtoupper(bin2hex(random_bytes(5)));
        $gid = $guestId;
        if (!$manual) {
            run("UPDATE guests SET phone=? WHERE id=? AND phone=''", [$g['phone'], $gid]);
        } elseif ($gid) {
            $profile = bookingGuest($gid, true);
            ensure(
                strtolower($profile['email']) === $g['email'],
                'Guest email changed. Select the profile again.',
            );
        } else {
            run('INSERT INTO guests(user_id,name,email,phone) VALUES(NULL,?,?,?)', [
                $g['name'],
                $g['email'],
                $g['phone'],
            ]);
            $gid = db()->lastInsertId();
        }
        run(
            'INSERT INTO reservations(reference,guest_id,guest_name,email,phone,requests,arrival,departure,people,subtotal,discount,tax,fee,total,status)
             VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [
                $ref,
                $gid,
                ...array_values($g),
                $s['arrival'],
                $s['departure'],
                $s['people'],
                ...array_values($q),
                $manual ? 'confirmed' : 'pending',
            ],
        );
        $id = (int) db()->lastInsertId();
        allocate($id, $c, $s, $rooms);
        run("INSERT INTO payments(reservation_id,amount,method,status) VALUES(?,?,?,'pending')", [
            $id,
            $q['total'],
            $method,
        ]);
        [$deposit] = depositSplit($q['total']);
        paymentEvent(
            db()->lastInsertId(),
            $manual ? 'deposit' : 'deposit submitted',
            $deposit,
            $receipt,
        );
        notifyGuest(
            $gid,
            $manual
                ? "Reservation $ref confirmed. Down payment received."
                : "Reservation $ref received. Awaiting down payment verification.",
        );
        audit($manual ? 'reservation.manual' : 'reservation.created', $ref);
        return $id;
    });
}
const RES_SQL = "SELECT r.*,p.id payment_id,p.method,p.status payment_status,p.paid_at,p.refunded_at,i.id invoice_id,i.issued_at,
 (SELECT MAX(amount) FROM payment_events WHERE payment_id=p.id AND status='deposit submitted') submitted_dp,
 (SELECT MAX(amount) FROM payment_events WHERE payment_id=p.id AND status='deposit') verified_dp,
 (SELECT GROUP_CONCAT(b.number ORDER BY b.number SEPARATOR ', ') FROM reservation_rooms x JOIN rooms b ON b.id=x.room_id WHERE x.reservation_id=r.id) numbers,
 (SELECT MIN(x.room_name) FROM reservation_rooms x WHERE x.reservation_id=r.id) room_name,
 (SELECT MIN(x.rate) FROM reservation_rooms x WHERE x.reservation_id=r.id) rate,
 (SELECT COUNT(*) FROM reservation_rooms x WHERE x.reservation_id=r.id) qty,
 (SELECT MIN(b.category_id) FROM reservation_rooms x JOIN rooms b ON b.id=x.room_id WHERE x.reservation_id=r.id) category_id
 FROM reservations r JOIN payments p ON p.reservation_id=r.id LEFT JOIN invoices i ON i.payment_id=p.id ";
function reservation($id, $user): array
{
    requireRole($user, ['customer', 'staff', 'admin']);
    $r = one(
        RES_SQL . ' WHERE r.id=?' . ($user['role'] === 'customer' ? ' AND r.guest_id=?' : ''),
        $user['role'] === 'customer' ? [$id, $user['guest_id']] : [$id],
    );
    if (!$r) {
        http_response_code(404);
        throw new InputError('Reservation not found.');
    }
    return $r;
}

function stayText($r): string
{
    return nice($r['arrival']) .
        ' – ' .
        nice($r['departure']) .
        ' · ' .
        quantity(nights($r), 'night') .
        ' · ' .
        quantity($r['qty'], 'room') .
        ' · ' .
        quantity($r['people'], 'guest');
}

function staySummary($r): void
{
    require __DIR__ . '/../views/partials/reservation-summary.php';
}
