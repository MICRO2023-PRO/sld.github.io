<?php
$title = 'Hotel Amenities';
?>
<div class="amenities-page">
    <section class="amenities-hero" aria-labelledby="amenities-title">
        <div class="wrap amenities-hero-layout">
            <div class="amenities-intro">
                <div class="amenities-breadcrumb">
                    <a href="?p=home">Home</a>
                    <?= icon('chevron-right') ?>
                    <span aria-current="page">Amenities</span>
                </div>
                <h1 id="amenities-title">Hotel Amenities</h1>
                <p>Take a break on the rooftop, stop by for coffee, or find a space to gather during your stay.</p>
                <a class="link" href="#hotel-spaces">Explore hotel spaces <?= icon('arrow-down') ?></a>
            </div>
            <figure class="amenities-rooftop">
                <img src="assets/images/hotel-rooftop.webp" alt="Outdoor chairs and tables on the rooftop">
                <figcaption>
                    <?= icon('trees') ?>
                    <div>
                        <h2>Rooftop Seating</h2>
                        <p>Step outside and settle into a seat in the open air.</p>
                    </div>
                </figcaption>
            </figure>
        </div>
    </section>

    <section class="wrap amenities-spaces" id="hotel-spaces" aria-labelledby="hotel-spaces-title">
        <h2 id="hotel-spaces-title">Dine &amp; Unwind</h2>
        <div class="amenities-space-grid">
            <article class="amenities-space">
                <img src="assets/images/hotel-lobby.webp" alt="Hotel lobby and reception area" loading="lazy" decoding="async">
                <div>
                    <h3>Lobby Seating</h3>
                    <p>Take a seat while you wait for check-in or meet up with your group before heading out.</p>
                </div>
            </article>
            <article class="amenities-space">
                <img src="assets/images/hotel-dining.webp" alt="Tables at the hotel restaurant" loading="lazy" decoding="async">
                <div>
                    <h3>Kornerstone Dining</h3>
                    <p>Head to the fifth floor for meals, light bites, and coffee.</p>
                    <a class="link" href="?p=kornerstone">View the menu <?= icon('arrow-right') ?></a>
                </div>
            </article>
        </div>
    </section>

    <section class="amenities-services" aria-labelledby="guest-services-title">
        <div class="wrap">
            <h2 id="guest-services-title">Guest Services</h2>
            <div class="amenities-service-grid">
                <article>
                    <span class="amenities-service-icon"><?= icon('calendar-days') ?></span>
                    <h3>Event Venue Rental</h3>
                    <p>Ask about the indoor venue for celebrations and gatherings.</p>
                    <a class="link" href="?p=about#about-contact-title">Enquire about the venue <?= icon('arrow-right') ?></a>
                </article>
                <article>
                    <span class="amenities-service-icon"><?= icon('bell-ring') ?></span>
                    <h3>In-Room Dining</h3>
                    <p>Order online from Kornerstone and request delivery to your room.</p>
                    <a class="link" href="?p=kornerstone#kornerstone-order-title">Build your order <?= icon('arrow-right') ?></a>
                </article>
                <article>
                    <span class="amenities-service-icon"><?= icon('clock') ?></span>
                    <h3>Open 24 Hours</h3>
                    <p>Contact the hotel to coordinate your arrival if you’re getting in late.</p>
                    <a class="link" href="?p=about#about-contact-title">Contact the hotel <?= icon('arrow-right') ?></a>
                </article>
            </div>
        </div>
    </section>
</div>
