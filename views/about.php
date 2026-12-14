<?php
$title = 'About Us';
$mapQuery = rawurlencode($h['name'] . ' ' . $h['address']);
$photos = [
    ['lobby', 'Lobby', 'Chandelier and seating beside the illuminated hotel sign', 1920, 1440],
    ['dining', 'Dining Area', 'Dining tables and booth seating beside a wall of greenery', 1280, 960],
    ['rooftop', 'Rooftop', 'Outdoor rooftop seating lit up at night', 1280, 960],
];
$reviews = rows(
    'SELECT v.rating,v.body,r.guest_name
     FROM reviews v
     JOIN reservations r ON r.id=v.reservation_id
     ORDER BY v.id DESC LIMIT 3',
);
?>
<div class="about-page wrap">
    <section class="about-hero" aria-labelledby="about-title">
        <div class="about-intro">
            <div class="about-breadcrumb">
                <a href="?p=home">Home</a>
                <?= icon('chevron-right') ?>
                <span aria-current="page">About Us</span>
            </div>
            <h1 id="about-title">About Us</h1>
            <p>
                <?= e($h['name']) ?> is in Airport Village, Parañaque, near Terminals 1 and 2
                of Ninoy Aquino International Airport.
            </p>
            <a class="btn" href="#about-contact-title">
                Contact &amp; location <?= icon('arrow-down') ?>
            </a>
        </div>
        <figure class="about-entrance">
            <img src="assets/images/hotel-front-porch.webp"
                alt="Illuminated hotel sign above the glass front doors"
                width="1280" height="960" fetchpriority="high" decoding="async">
            <figcaption><?= icon('map-pin') ?> Airport Village, Parañaque</figcaption>
        </figure>
    </section>

    <section class="about-section" aria-labelledby="about-contact-title">
        <h2 id="about-contact-title">Contact &amp; Location</h2>
        <div class="about-contact">
            <article class="about-contact-card about-location">
                <span class="about-contact-icon"><?= icon('map-pin') ?></span>
                <h3>Visit Us</h3>
                <address><?= e($h['address']) ?></address>
                <p class="about-hours"><?= icon('clock') ?> Open 24 hours</p>
                <a class="btn light" href="https://www.google.com/maps/search/?api=1&amp;query=<?= e($mapQuery) ?>">
                    Get directions <?= icon('arrow-up-right') ?>
                </a>
            </article>
            <article class="about-contact-card">
                <span class="about-contact-icon"><?= icon('phone') ?></span>
                <h3>Get in Touch</h3>
                <ul class="about-contact-links">
                    <li><a href="tel:<?= e(preg_replace('/[^+0-9]/', '', $h['phone'])) ?>">
                        <?= icon('phone') ?> <span><?= e($h['phone']) ?></span>
                    </a></li>
                    <li><a href="mailto:<?= e($h['email']) ?>">
                        <?= icon('mail') ?> <span><?= e($h['email']) ?></span>
                    </a></li>
                    <li><a href="https://wa.me/639179545003">
                        <?= icon('message-circle') ?> <span>WhatsApp +63 917 954 5003</span>
                    </a></li>
                </ul>
                <p class="about-contact-note">
                    Ask about renting our indoor venue for a celebration or gathering.
                </p>
            </article>
            <article class="about-contact-card">
                <span class="about-contact-icon"><?= icon('globe') ?></span>
                <h3>Find Us Online</h3>
                <ul class="about-contact-links">
                    <li><a href="https://www.facebook.com/seventyfiveinn">
                        <?= icon('facebook') ?> <span>Facebook</span> <?= icon('arrow-up-right') ?>
                    </a></li>
                    <li><a href="https://www.instagram.com/seventyfive_inn/">
                        <?= icon('instagram') ?> <span>Instagram @seventyfive_inn</span> <?= icon('arrow-up-right') ?>
                    </a></li>
                </ul>
            </article>
        </div>
    </section>

    <section class="about-section" aria-labelledby="about-spaces-title">
        <div class="spread about-section-heading">
            <h2 id="about-spaces-title">A Look Around the Hotel</h2>
            <a class="link" href="?p=amenities">Explore amenities <?= icon('arrow-right') ?></a>
        </div>
        <div class="about-gallery">
            <?php foreach ($photos as [$file, $caption, $alt, $width, $height]): ?>
                <figure>
                    <img src="assets/images/hotel-<?= e($file) ?>.webp" alt="<?= e($alt) ?>"
                        width="<?= $width ?>" height="<?= $height ?>" loading="lazy" decoding="async">
                    <figcaption><?= e($caption) ?></figcaption>
                </figure>
            <?php endforeach; ?>
        </div>
    </section>

    <?php if ($reviews): ?>
        <section class="about-section" aria-labelledby="about-reviews-title">
            <h2 id="about-reviews-title">Guest Reviews</h2>
            <div class="cards">
                <?php foreach ($reviews as $review): ?>
                    <article class="panel pad">
                        <span class="stars" aria-label="<?= (int) $review['rating'] ?> out of 5 stars">
                            <?= str_repeat('★', $review['rating']) ?>
                        </span>
                        <p>“<?= e($review['body']) ?>”</p>
                        <b><?= e(explode(' ', $review['guest_name'])[0]) ?></b>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</div>
