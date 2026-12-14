<?php
$s = stay($_GET);
$categoryId = numberInput($_GET['id'] ?? 0);
requireListedCategory($categoryId);
$c = category($categoryId);
$title = $c['name'];
$params = ['id' => $c['id']] + $s;
$month = dateInput(field($_GET['month'] ?? substr($s['arrival'], 0, 7), 7) . '-01');
$reviews = rows('SELECT * FROM reviews WHERE category_id=?', [$c['id']]);
$available = fits($c, $s);
$photos = array_merge($c['images'], ['assets/images/pool.jpg', 'assets/images/entrance.jpg']);
?>
<section class="wrap section">
    <div class="crumb">
        <a href="?p=home">Home</a>
        /
        <a href="<?= e(url('rooms', $s)) ?>">Rooms</a>
        / <?= e($title) ?>
    </div>
    <div class="gallery">
        <img id="preview" src="<?= e($c['image']) ?>" alt="<?= e($title) ?>">
        <div>
            <?php foreach ($photos as $i => $img): ?>
                <button
                    type="button"
                    class="plain"
                    data-photo
                    aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>"
                >
                    <img src="<?= e($img) ?>" alt="Show photo <?= $i + 1 ?>">
                </button>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="spread">
        <h1><?= e($title) ?></h1>
        <?php if ($reviews):
            $average = round(
                array_sum(array_column($reviews, 'rating')) / count($reviews),
                1,
            );
        ?>
            <a href="#reviews">
                <span class="stars"><?= str_repeat('★', (int) round($average)) ?></span>
                <?= $average ?> (<?= count($reviews) ?> review<?= count($reviews) === 1 ? '' : 's' ?>)
            </a>
        <?php endif; ?>
    </div>
    <div class="split detail">
        <div>
            <?= specs($c) ?>
            <p><?= e($c['description']) ?></p>
            <nav class="tabs">
                <a href="#spec">Overview</a>
                <a href="#features">Amenities</a>
                <a href="#reviews">Reviews</a>
                <a href="#policies">Policies</a>
            </nav>
            <h3 id="spec">Room Specifications</h3>
            <div class="pair">
                <?php foreach (
                    [
                        'bed-double' => [$c['bed'], 'Bed type'],
                        'users' => [$c['capacity'] . ' Guests', 'Capacity'],
                    ]
                    as $i => [$v, $k]
                ):
                ?>
                    <div class="panel pad center">
                        <?= icon($i) ?>
                        <b><?= e($v) ?></b>
                        <?= $k ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <h3 id="features">Room Amenities</h3>
            <div class="pair">
                <?php foreach ($c['amenities'] as $a): ?>
                    <span><?= icon('check') ?> <?= e($a) ?></span>
                <?php endforeach; ?>
            </div>
            <h3 id="reviews">Guest Reviews</h3>
            <?php
            if (!$reviews) {
                echo emptyState('No reviews yet.');
            }
            foreach ($reviews as $v):
            ?>
                <p>
                    <span class="stars"><?= str_repeat('★', $v['rating']) ?></span>
                    <?= e($v['body']) ?>
                </p>
            <?php endforeach; ?>
            <h3 id="policies">Hotel Policies</h3>
            <p><?= e($h['policy']) ?></p>
            <p><?= e($h['cancellation']) ?></p>
        </div>
        <aside class="panel pad sticky stack" id="availability">
            <b>Nightly Rate</b>
            <div>
                <b class="price"><?= money($c['rate']) ?></b>
                / night
            </div>
            <div data-filter-results class="stack" aria-live="polite">
                <?= badge($available ? 'available' : 'unavailable') ?>
                <div class="spread">
                    <?php foreach (['-1 month' => 'chevron-left', '+1 month' => 'chevron-right'] as $step => $i): ?>
                        <a
                            aria-label="<?= $step ?>"
                            href="<?= e(url('details', $params + ['month' => nice(shiftDate($month, $step), 'Y-m')])) ?>#availability"
                        >
                            <?= icon($i) ?>
                        </a>
                        <?php if ($step[0] === '-'): ?>
                            <b><?= nice($month, 'F Y') ?></b>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                <div class="month">
                    <?php
                    foreach (['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'] as $day) {
                        echo "<small>$day</small>";
                    }
                    echo str_repeat('<span></span>', (int) nice($month, 'w'));
                    for ($d = $month; $d < shiftDate($month, '+1 month'); $d = shiftDate($d, '+1 day')):
                        $open =
                            $d >= today() &&
                            fits($c, ['arrival' => $d, 'departure' => shiftDate($d, '+1 day')] + $s);
                    ?>
                        <button
                            type="button"
                            class="plain <?= $d >= $s['arrival'] && $d < $s['departure'] ? 'chosen' : '' ?>"
                            data-date="<?= $d ?>"
                            <?= $open ? '' : 'disabled' ?>
                        >
                            <?= nice($d, 'j') ?>
                        </button>
                    <?php endfor; ?>
                </div>
            </div>
            <small>Select an arrival date. Crossed dates are unavailable.</small>
            <form class="stack" action="#availability" data-auto-filter data-availability>
                <?= hiddenFields(['id' => $c['id']]) ?>
                <?php searchFields($s); ?>
                <a class="btn light" href="<?= e(url('details', ['id' => $c['id']])) ?>#availability">Clear</a>
                <noscript><button name="p" value="details">Check Availability</button></noscript>
                <button name="p" value="booking" formaction="?" <?= $available ? '' : 'disabled' ?>>
                    Reserve Now
                </button>
            </form>
        </aside>
    </div>
</section>
