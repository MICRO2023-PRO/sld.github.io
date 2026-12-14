<?php
const STATES = ['pending', 'confirmed', 'checked-in', 'checked-out', 'cancelled'];
const TRANSITIONS = [
    'pending' => ['confirmed', 'cancelled'],
    'confirmed' => ['checked-in', 'cancelled'],
    'checked-in' => ['checked-out'],
    'checked-out' => [],
    'cancelled' => [],
];
const PAYMENT_STATES = ['unpaid', 'pending', 'paid', 'refunded'];
const PAY_NEXT = [
    'unpaid' => ['pending', 'paid'],
    'pending' => ['unpaid', 'paid'],
    'paid' => ['refunded'],
    'refunded' => [],
];
// The amount on a payment is the full stay. Events record only the money changing hands.
function paymentActions($r): array
{
    if ($r['payment_status'] === 'refunded') {
        return [];
    }
    if ($r['payment_status'] === 'paid') {
        if (
            $r['verified_dp'] !== null &&
            !in_array($r['status'], ['cancelled', 'checked-out'], true)
        ) {
            return [];
        }
        return ['refunded' => $r['total']];
    }
    if ($r['status'] === 'cancelled') {
        return $r['verified_dp'] !== null ? ['refunded' => $r['verified_dp']] : [];
    }
    if (awaitingDeposit($r)) {
        return ['deposit' => $r['submitted_dp']];
    }
    if ($r['verified_dp'] !== null) {
        return ['paid' => depositSplit($r['total'])[1]];
    }
    return array_fill_keys(PAY_NEXT[$r['payment_status']], $r['total']);
}

function changeStatus($r, $target): void
{
    ensure(
        in_array($target, TRANSITIONS[$r['status']], true),
        'Invalid reservation status change.',
    );
    if (in_array($target, ['confirmed', 'checked-in'], true)) {
        ensure(!awaitingDeposit($r), 'Verify the 10% down payment in Payment Details first.');
    }
    $timestamp = '';
    if ($target === 'checked-in') {
        ensure(
            $r['arrival'] <= today() && today() < $r['departure'],
            'Check-in must be during the reservation.',
        );
        ensure(
            !val(
                "SELECT 1
                 FROM reservation_rooms a
                 JOIN reservation_rooms b ON a.room_id=b.room_id
                 JOIN reservations r ON r.id=b.reservation_id
                 WHERE a.reservation_id=? AND r.status='checked-in' FOR UPDATE",
                [$r['id']],
            ),
            'Check out the previous guest first.',
        );
        $timestamp = ',checked_in_at=NOW()';
    }
    if ($target === 'checked-out') {
        ensure($r['payment_status'] === 'paid', 'Record payment before checkout.');
        $timestamp = ',checked_out_at=NOW()';
    }
    if (in_array($target, ['cancelled', 'checked-out'], true)) {
        run('DELETE FROM room_nights WHERE reservation_id=?', [$r['id']]);
    }
    run("UPDATE reservations SET status=? $timestamp WHERE id=?", [$target, $r['id']]);
    if ($target !== 'confirmed') {
        run(
            "UPDATE cancellation_requests
             SET status=IF(kind='cancellation' AND ?='cancelled','accepted','declined')
             WHERE reservation_id=? AND status='open'",
            [$target, $r['id']],
        );
    }
}

function editReservation($r, $data): void
{
    ensure(
        in_array($r['status'], ['pending', 'confirmed'], true),
        'This stay can no longer be edited.',
    );
    $g = guestInfo($data);
    $s = stay($data);
    $id = numberInput($data['category_id'] ?? 0);
    $changed =
        $id != $r['category_id'] ||
        $s['arrival'] !== $r['arrival'] ||
        $s['departure'] !== $r['departure'] ||
        $s['qty'] != $r['qty'];
    $c = category($id, true);
    ensure($s['people'] <= $s['qty'] * $c['capacity'], 'Room capacity exceeded.');
    if ($changed) {
        ensure(
            in_array($r['payment_status'], ['unpaid', 'pending'], true),
            'Paid stays cannot be repriced.',
        );
        $free = freeRooms($id, $s, $r['id'], true);
        $q = quoteStay($c, $s);
        if ($r['submitted_dp'] !== null || $r['verified_dp'] !== null) {
            ensure(
                (float) $q['total'] === (float) $r['total'],
                'A deposit is attached. Changes must keep the same total. Settle the existing booking before rebooking at a different price.',
            );
        }
        run('DELETE FROM room_nights WHERE reservation_id=?', [$r['id']]);
        run('DELETE FROM reservation_rooms WHERE reservation_id=?', [$r['id']]);
        allocate($r['id'], $c, $s, $free);
        run(
            'UPDATE reservations SET arrival=?,departure=?,subtotal=?,discount=?,tax=?,fee=?,total=? WHERE id=?',
            [$s['arrival'], $s['departure'], ...array_values($q), $r['id']],
        );
        run('UPDATE payments SET amount=? WHERE id=?', [$q['total'], $r['payment_id']]);
        paymentEvent(
            $r['payment_id'],
            $r['payment_status'],
            $q['total'],
            'Repriced after stay change',
        );
    }
    run('UPDATE reservations SET guest_name=?,email=?,phone=?,requests=?,people=? WHERE id=?', [
        ...array_values($g),
        $s['people'],
        $r['id'],
    ]);
    if (isset($data['approve'])) {
        run(
            "UPDATE cancellation_requests
             SET status='accepted'
             WHERE reservation_id=? AND kind='modification' AND status='open'",
            [$r['id']],
        );
    }
}

function manageReservation($id, $user, $data): void
{
    transaction(function () use ($id, $user, $data) {
        run('SELECT id FROM reservations WHERE id=? FOR UPDATE', [$id]);
        $r = reservation($id, $user);
        $action = $data['action'] ?? '';
        if ($action === 'edit') {
            editReservation($r, $data);
            $message = 'updated';
        } elseif ($action === 'decline') {
            ensure(
                run(
                    "UPDATE cancellation_requests SET status='declined' WHERE reservation_id=? AND status='open'",
                    [$id],
                )->rowCount() === 1,
            );
            $message = 'request declined';
        } else {
            changeStatus($r, $action);
            $message = $action;
        }
        notifyGuest($r['guest_id'], $r['reference'] . ' · ' . $message);
        audit(
            'reservation.' . $action,
            json_encode([
                'ref' => $r['reference'],
                'old' => [$r['arrival'], $r['departure'], $r['numbers'], $r['total']],
                'new' => array_intersect_key(
                    reservation($id, $user),
                    array_flip(['arrival', 'departure', 'numbers', 'total']),
                ),
            ]),
        );
    });
}

function verifyPayment($id, $user, $data): void
{
    transaction(function () use ($id, $user, $data) {
        run('SELECT id FROM reservations WHERE id=? FOR UPDATE', [$id]);
        $r = reservation($id, $user);
        $next = $data['status'] ?? '';
        $actions = paymentActions($r);
        ensure(is_string($next) && isset($actions[$next]), 'Invalid payment change.');
        $amount = $actions[$next];
        $evidence = field($data['evidence'] ?? '', 160);
        ensure(
            isset($data['verified']) && (string) ($data['amount'] ?? '') === (string) $amount,
            'Verify the current amount and status first.',
        );
        $set = match ($next) {
            'paid' => ',paid_at=NOW()',
            'refunded' => ',refunded_at=NOW()',
            default => '',
        };
        if ($next !== 'deposit') {
            run("UPDATE payments SET status=? $set WHERE id=?", [$next, $r['payment_id']]);
        }
        paymentEvent($r['payment_id'], $next, $amount, $evidence);
        if ($next === 'paid') {
            run('INSERT INTO invoices(payment_id) VALUES(?)', [$r['payment_id']]);
        }
        notifyGuest(
            $r['guest_id'],
            $r['reference'] .
                ' · ' .
                ($next === 'deposit' ? 'Down payment verified' : 'Payment ' . $next) .
                ' · ' .
                money($amount),
        );
        audit('payment.' . $next, $r['reference']);
    });
}

function reservationList($payment = false): array
{
    $search = field($_GET['search'] ?? '', 100, false);
    $state = field($_GET['status'] ?? '', 20, false);
    $pay = field($_GET['pay'] ?? '', 20, false);
    $args = array_fill(0, 3, '%' . $search . '%');
    $where = ' WHERE (r.reference LIKE ? OR r.guest_name LIKE ? OR r.email LIKE ?)';
    if ($state) {
        $where .= ' AND r.status=?';
        $args[] = $state;
    }
    if (in_array($pay, ['deposit pending', 'deposit paid'], true)) {
        $where .=
            " AND p.status='pending' AND " .
            ($pay === 'deposit pending' ? 'NOT ' : '') .
            "EXISTS(SELECT 1 FROM payment_events e WHERE e.payment_id=p.id AND e.status='deposit')";
        if ($pay === 'deposit pending') {
            $where .=
                " AND r.status<>'cancelled' AND EXISTS(SELECT 1 FROM payment_events e WHERE e.payment_id=p.id AND e.status='deposit submitted')";
        }
    } elseif ($pay) {
        $where .= ' AND p.status=?';
        $args[] = $pay;
    }
    if (isset($_GET['open'])) {
        $where .=
            " AND EXISTS(SELECT id FROM cancellation_requests cr WHERE cr.reservation_id=r.id AND cr.status='open')";
    }
    $choices = fn($arr) => array_combine($arr, array_map('ucfirst', $arr));
    require __DIR__ . '/../views/partials/reservation-filters.php';
    return rows(RES_SQL . $where . ' ORDER BY r.id DESC', $args);
}

function roomState($room, $date): string
{
    if ($room['state'] !== 'available') {
        return $room['state'];
    }
    if (
        $date === today() &&
        val(
            "SELECT r.id
             FROM reservation_rooms x
             JOIN reservations r ON r.id=x.reservation_id
             WHERE x.room_id=? AND r.status='checked-in'",
            [$room['id']],
        )
    ) {
        return 'occupied';
    }
    return val('SELECT reservation_id FROM room_nights WHERE room_id=? AND night=?', [
        $room['id'],
        $date,
    ])
        ? 'reserved'
        : 'available';
}
