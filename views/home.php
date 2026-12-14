<?php
// Render each database-backed section once, including behind the account dialogs.
$filterStay = $page === 'home' && isset($_GET['arrival']);
$s = stay($filterStay ? $_GET : []);
ob_start();
searchBar($s, 'home');
$homeSlots = [
    '<!-- search-bar -->' => ob_get_clean(),
    'href="?p=rooms"' => 'href="' . e(url('rooms', $s)) . '"',
];

$featured = rows(
    "SELECT DISTINCT b.category_id FROM rooms b JOIN room_categories c ON c.id=b.category_id
     WHERE b.state='available' AND b.is_private=0 AND c.is_private=0 ORDER BY b.category_id",
);
$shown = 0;
ob_start();
foreach ($featured as $row):

    $c = category($row['category_id']);
    if ($filterStay && !fits($c, $s)) {
        continue;
    }
    $shown++;
    ?>
    <a class="roomcard panel" href="<?= e(url('details', ['id' => $c['id']] + $s)) ?>">
        <span class="room-photo">
            <img src="<?= e($c['image']) ?>" alt="">
        </span>
        <div>
            <h3><?= e($c['name']) ?></h3>
            <?= specs($c) ?>
            <div class="spread">
                <span>
                    From
                    <b class="price"><?= money($c['rate']) ?></b>
                    / night
                </span>
                <span class="square"><?= icon('chevron-right') ?></span>
            </div>
        </div>
    </a>
<?php if ($shown === 3) {
    break;
}
endforeach;
if (!$shown) {
    echo emptyState('No rooms match this stay. Try different dates or guest numbers.');
}
$homeSlots['<!-- featured-rooms -->'] = ob_get_clean();

$offers = rows('SELECT * FROM promotions WHERE valid_until>=CURDATE() ORDER BY min_nights');
ob_start(); ?>
    <article class="panel pad<?= !$offers ? ' offer-inquiry' : '' ?>">
        <h3>Pay in Full Online &amp; Save</h3>
        <p>Get a discount when you pay for your stay in full online. Contact the hotel before booking for the discounted rate and payment instructions.</p>
        <a class="link" href="?p=about#about-contact-title">
            Ask About the Discount <?= icon('arrow-right') ?>
        </a>
    </article>
<?php
foreach ($offers as $o): ?>
    <article class="panel pad">
        <h3><?= e($o['name']) ?></h3>
        <p>
            Save <?= (float) $o['discount_pct'] ?>% on stays of <?= $o[
    'min_nights'
] ?> nights or more.
            Arrive by <?= nice($o['valid_until']) ?>.
        </p>
        <a
            class="link"
            href="<?= e(
                url('rooms', [
                    'departure' => shiftDate($s['arrival'], '+' . $o['min_nights'] . ' days'),
                ]),
            ) ?>"
        >
            Find rooms <?= icon('arrow-right') ?>
        </a>
    </article>
<?php endforeach;
$homeSlots['<!-- offers -->'] = ob_get_clean();

