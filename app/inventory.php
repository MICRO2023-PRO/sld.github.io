<?php
function stay(array $src, bool $allowPast = false): array
{
    $in = dateInput($src['arrival'] ?? shiftDate(today(), '+2 days'));
    $out = dateInput($src['departure'] ?? shiftDate($in, '+1 day'));
    ensure(
        ($allowPast || $in >= today()) && $out > $in && $out <= shiftDate($in, '+90 days'),
        'Select a stay of 1–90 nights with a valid arrival date.',
    );
    $people = numberInput($src['people'] ?? 1, 1, 120);
    $qty = numberInput($src['qty'] ?? 1, 1, 10);
    return ['arrival' => $in, 'departure' => $out, 'people' => $people, 'qty' => $qty];
}

function category($id, $lock = false): array
{
    $c = one('SELECT * FROM room_categories WHERE id=?' . ($lock ? ' FOR UPDATE' : ''), [$id]);
    ensure($c, 'Room category not found.');
    $c['images'] = array_column(
        rows('SELECT path FROM room_images WHERE category_id=? ORDER BY id DESC', [$id]),
        'path',
    );
    $c['image'] = $c['images'][0] ?? 'assets/images/entrance.jpg';
    $c['amenities'] = array_column(
        rows(
            'SELECT a.*
             FROM amenities a
             JOIN room_amenities ra ON a.id=ra.amenity_id
             WHERE category_id=?
             ORDER BY a.id',
            [$id],
        ),
        'name',
        'id',
    );
    return $c;
}

// Guest links and saved checkout drafts must respect changes made after the page loaded.
function requireListedCategory(int $id): void
{
    if (
        !val(
            "SELECT 1 FROM rooms b JOIN room_categories c ON c.id=b.category_id
         WHERE b.category_id=? AND c.is_private=0 AND b.is_private=0 AND b.state<>'archived' LIMIT 1",
            [$id],
        )
    ) {
        http_response_code(404);
        throw new InputError('This room type is no longer listed. Please choose another room.');
    }
}

function freeRooms($id, $s, $except = 0, $lock = false): array
{
    return rows(
        "SELECT b.* FROM rooms b WHERE b.category_id=? AND b.state='available' AND b.is_private=0
        AND EXISTS (SELECT 1 FROM room_categories c WHERE c.id=b.category_id AND c.is_private=0)
        AND NOT EXISTS (SELECT 1 FROM reservation_rooms x JOIN reservations r ON r.id=x.reservation_id
          WHERE x.room_id=b.id AND r.id<>? AND r.status IN ('pending','confirmed','checked-in')
          AND r.arrival<? AND r.departure>?) ORDER BY b.id" . ($lock ? ' FOR UPDATE' : ''),
        [$id, $except, $s['departure'], $s['arrival']],
    );
}

function fits($c, $s): bool
{
    return $c['capacity'] * $s['qty'] >= $s['people'] &&
        count(freeRooms($c['id'], $s)) >= $s['qty'];
}

// A later stay can first gain space on the day an existing booking ends.
function nextAvailableStay(array $c, array $s): ?array
{
    if ($s['people'] > $s['qty'] * $c['capacity']) {
        return null;
    }
    $departures = rows(
        "SELECT DISTINCT r.departure FROM reservations r
        JOIN reservation_rooms x ON x.reservation_id=r.id JOIN rooms b ON b.id=x.room_id
        WHERE b.category_id=? AND b.state='available' AND b.is_private=0
        AND r.status IN ('pending','confirmed','checked-in')
        AND r.departure>? AND r.departure<=? ORDER BY r.departure",
        [$c['id'], $s['arrival'], shiftDate($s['arrival'], '+90 days')],
    );
    $duration = nights($s);
    foreach ($departures as $row) {
        $candidate =
            [
                'arrival' => $row['departure'],
                'departure' => shiftDate($row['departure'], "+$duration days"),
            ] + $s;
        if (fits($c, $candidate)) {
            return $candidate;
        }
    }
    return null;
}

function searchFields($s): void
{
    foreach (
        [
            'arrival' => ['Check-in', 'calendar-days'],
            'departure' => ['Check-out', 'calendar-days'],
            'people' => ['Guests', 'users'],
            'qty' => ['Rooms', 'bed-double'],
        ]
        as $k => [$label, $symbol]
    ) {
        echo '<label class="picker">' . icon($symbol) . '<span>' . $label;
        if (in_array($k, ['arrival', 'departure'])) {
            $min = $k === 'arrival' ? today() : shiftDate($s['arrival'], '+1 day');
            echo '<strong>' .
                nice($s[$k]) .
                '</strong><input required type="date" name="' .
                $k .
                '" min="' .
                $min .
                '" value="' .
                $s[$k] .
                '">';
        } else {
            $options = [];
            for ($i = 1; $i <= ($k === 'people' ? 120 : 10); $i++) {
                $options[$i] = $i . ' ' . rtrim($label, 's') . ($i > 1 ? 's' : '');
            }
            echo '<strong>' .
                e($options[$s[$k]]) .
                '</strong><select name="' .
                $k .
                '">' .
                opts($options, $s[$k]) .
                '</select>';
        }
        echo '</span>' . icon('chevron-down') . '</label>';
    }
}

function searchBar($s, $destination = 'rooms'): void
{
    require __DIR__ . '/../views/partials/search-bar.php';
}

function specs($c): string
{
    return '<div class="specs"><span>' .
        icon('users') .
        'Up to ' .
        quantity($c['capacity'], 'guest') .
        '</span><span>' .
        icon('bed-double') .
        e($c['bed']) .
        '</span></div>';
}
