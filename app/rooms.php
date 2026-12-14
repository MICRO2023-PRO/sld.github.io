<?php
function decimalInput($value, $max = 99999999): string
{
    $v = field($value, 12);
    ensure(
        preg_match('/^\d+(\.\d{1,2})?$/D', $v) && $v <= $max,
        'Enter a valid amount with up to two decimal places.',
    );
    return $v;
}

function uploadPhoto($file): ?string
{
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    ensure(extension_loaded('gd'), 'Enable the PHP GD extension to upload photos.');
    ensure(
        $file['error'] === UPLOAD_ERR_OK &&
            $file['size'] <= 5000000 &&
            is_uploaded_file($file['tmp_name']),
        'Upload an image under 5 MB.',
    );
    $info = @getimagesize($file['tmp_name']);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    ensure(
        $info &&
            $info['mime'] === $mime &&
            in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true) &&
            $info[0] * $info[1] <= 14000000,
        'Use a JPEG, PNG or WebP up to 14 megapixels.',
    );
    $im = @imagecreatefromstring(file_get_contents($file['tmp_name']));
    ensure($im, 'Unable to read this photo.');
    $path = 'uploads/' . bin2hex(random_bytes(16)) . '.jpg';
    ensure(imagejpeg($im, __DIR__ . '/../public/' . $path, 90), 'Unable to store the photograph.');
    return $path;
}

function categoryDeletionReason(int $id): string
{
    if (val('SELECT 1 FROM rooms WHERE category_id=?', [$id])) {
        return 'Remove or reassign this category’s rooms first. Rooms with booking history must be kept and can be archived.';
    }
    if (val('SELECT 1 FROM reviews WHERE category_id=?', [$id])) {
        return 'This category has guest reviews and must be kept to preserve guest history.';
    }
    return '';
}
function categoryDeleteControl(int $id, string $name, string $context = 'card'): void
{
    $reason = categoryDeletionReason($id);
    $description = 'category-delete-reason-' . $context . '-' . $id;
    echo '<form method="post" class="stack">' .
        csrf() .
        hiddenFields(['action' => 'delete-category', 'id' => $id]);
    echo '<button class="' .
        ($reason ? '' : 'danger') .
        '" aria-label="' .
        e('Delete ' . $name . ' category') .
        '" ' .
        ($reason
            ? 'disabled aria-describedby="' . $description . '"'
            : 'data-back="Keep Category" data-detail="This permanently removes the category and its photo and amenity associations." data-confirm="' .
                e('Delete the ' . $name . ' category?') .
                '"') .
        '>' .
        icon('trash-2') .
        ' Delete Category</button>';
    if ($reason) {
        echo '<small id="' . $description . '">' . e($reason) . '</small>';
    }
    echo '</form>';
}
function roomAction($data): void
{
    $action = $data['action'] ?? '';
    $id = numberInput($data['id'] ?? 0, 0);
    transaction(function () use ($data, $action, $id) {
        if ($action === 'delete-category') {
            ensure($id > 0, 'Choose a room category to delete.');
            $category = one('SELECT id,name FROM room_categories WHERE id=? FOR UPDATE', [$id]);
            ensure($category, 'This room category no longer exists.');
            $reason = categoryDeletionReason($id);
            ensure($reason === '', $reason);
            // Foreign keys also protect concurrent room/review creation. Associated
            // image and amenity rows cascade, while shared image files stay intact.
            run('DELETE FROM room_categories WHERE id=?', [$id]);
        } elseif ($action === 'category-visibility') {
            ensure($id > 0, 'Choose a room category.');
            category($id, true);
            $private = numberInput($data['is_private'] ?? -1, 0, 1);
            run('UPDATE room_categories SET is_private=? WHERE id=?', [$private, $id]);
        } elseif ($action === 'category') {
            $rate = decimalInput($data['rate'] ?? '');
            ensure($rate > 0);
            $name = field($data['name'] ?? '', 80);
            ensure(
                !val('SELECT id FROM room_categories WHERE name=? AND id<>?', [$name, $id]),
                'This category name already exists.',
            );
            $args = [
                $name,
                field($data['description'] ?? '', 2500),
                numberInput($data['capacity'] ?? 0, 1, 12),
                field($data['bed'] ?? '', 60),
                $rate,
            ];
            if ($id) {
                $existing = category($id, true);
                $args[] = numberInput($data['is_private'] ?? $existing['is_private'], 0, 1);
                ensure(
                    !val(
                        "SELECT 1
                         FROM reservations r
                         JOIN reservation_rooms x ON x.reservation_id=r.id
                         JOIN rooms b ON b.id=x.room_id
                    WHERE b.category_id=? AND r.status IN ('pending','confirmed','checked-in') GROUP BY r.id,r.people HAVING r.people>COUNT(*)*?",
                        [$id, $args[2]],
                    ),
                    'Active reservations require a higher capacity.',
                );
                run(
                    'UPDATE room_categories SET name=?,description=?,capacity=?,bed=?,rate=?,is_private=? WHERE id=?',
                    [...$args, $id],
                );
            } else {
                $args[] = numberInput($data['is_private'] ?? 0, 0, 1);
                run(
                    'INSERT INTO room_categories(name,description,capacity,bed,rate,is_private) VALUES(?,?,?,?,?,?)',
                    $args,
                );
                $id = (int) db()->lastInsertId();
            }
            $features = (array) ($data['features'] ?? []);
            if ($new = field($data['amenity'] ?? '', 60, false)) {
                run('INSERT INTO amenities(name) VALUES(?) ON DUPLICATE KEY UPDATE name=name', [
                    $new,
                ]);
                $features[] = val('SELECT id FROM amenities WHERE name=?', [$new]);
            }
            run('DELETE FROM room_amenities WHERE category_id=?', [$id]);
            foreach (array_unique($features) as $a) {
                run('INSERT INTO room_amenities VALUES(?,?)', [$id, numberInput($a)]);
            }
            foreach ((array) ($data['remove'] ?? []) as $img) {
                run('DELETE FROM room_images WHERE id=? AND category_id=?', [
                    numberInput($img),
                    $id,
                ]);
            }
            if ($photo = uploadPhoto($_FILES['photo'] ?? null)) {
                run('INSERT INTO room_images(category_id,path) VALUES(?,?)', [$id, $photo]);
            }
            ensure(
                val('SELECT id FROM room_images WHERE category_id=?', [$id]),
                'Keep at least one room photo.',
            );
        } else {
            $room = $id ? one('SELECT * FROM rooms WHERE id=? FOR UPDATE', [$id]) : null;
            ensure(!$id || $room);
            $history = $id && val('SELECT 1 FROM reservation_rooms WHERE room_id=?', [$id]);
            if ($action === 'archive') {
                ensure($room, 'Choose a room to archive.');
                ensure(
                    !val(
                        "SELECT 1 FROM reservation_rooms x JOIN reservations r ON r.id=x.reservation_id WHERE x.room_id=? AND r.status IN ('pending','confirmed','checked-in')",
                        [$id],
                    ),
                    'This room has an active reservation. Complete, cancel or reassign its active reservations before archiving.',
                );
                run("UPDATE rooms SET state='archived' WHERE id=?", [$id]);
            } elseif ($action === 'delete') {
                ensure(
                    $room && !$history,
                    'Only rooms without booking history can be deleted. Archive this room instead.',
                );
                run('DELETE FROM rooms WHERE id=?', [$id]);
            } else {
                ensure($action === 'room');
                $number = field($data['number'] ?? '', 16);
                $cat = numberInput($data['category_id'] ?? 0);
                $state = $data['state'] ?? '';
                ensure(in_array($state, ['available', 'maintenance', 'archived'], true));
                $private = numberInput($data['is_private'] ?? ($room['is_private'] ?? 0), 0, 1);
                ensure(
                    !val('SELECT id FROM rooms WHERE number=? AND id<>?', [$number, $id]),
                    'This room number already exists.',
                );
                if ($history) {
                    ensure(
                        $number === $room['number'] && $cat === $room['category_id'],
                        'Keep historical numbers and categories. Archive and add a new room instead.',
                    );
                    ensure(
                        $state === 'available' ||
                            !val('SELECT 1 FROM room_nights WHERE room_id=?', [$id]),
                        'This room has an active reservation.',
                    );
                }
                if ($id) {
                    run('UPDATE rooms SET number=?,category_id=?,state=?,is_private=? WHERE id=?', [
                        $number,
                        $cat,
                        $state,
                        $private,
                        $id,
                    ]);
                } else {
                    run('INSERT INTO rooms(number,category_id,state,is_private) VALUES(?,?,?,?)', [
                        $number,
                        $cat,
                        $state,
                        $private,
                    ]);
                }
            }
        }
        audit('inventory.' . $action, (string) ($id ?: db()->lastInsertId()));
    });
}
