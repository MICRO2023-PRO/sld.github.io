<?php
$title = 'Kornerstone Menu';
require_once __DIR__ . '/../app/dining.php';
$menu = kornerstoneMenu();
$choices = kornerstoneChoices($menu);
$addons = kornerstoneAddons();
?>
<section class="wrap section kornerstone">
    <div class="kornerstone-heading">
        <img class="kornerstone-logo" src="assets/images/kornerstone-coffee-logo.png"
            alt="Kornerstone Coffee, established 2024" width="600" height="600">
        <div class="kornerstone-heading-copy">
            <h1>Kornerstone Menu</h1>
            <p><?= icon('map-pin') ?> Seventy Five Inn · 5th floor</p>
        </div>
    </div>

    <div class="dining-toolbar" id="dining-menu">
        <div class="inline">
            <a href="#kornerstone-food"><?= icon('utensils') ?> Food</a>
            <a href="#kornerstone-drinks"><?= icon('coffee') ?> Drinks</a>
            <a href="#kornerstone-order-title"><?= icon('shopping-bag') ?> Your order</a>
        </div>
        <label class="dining-search" hidden>
            <?= icon('search') ?>
            <input type="search" aria-label="Search the menu" placeholder="Search food and drinks">
        </label>
    </div>
    <div class="kornerstone-layout">
        <div class="stack">
            <p class="dining-no-results" role="status" hidden>No matches. Try another dish or drink.</p>
            <?php foreach ($menu as $section => $groups): ?>
                <section id="kornerstone-<?= e(strtolower($section)) ?>">
                    <h2><?= e($section) ?></h2>
                    <?php if ($section === 'Drinks'): ?>
                        <p class="kornerstone-addons">
                            Add-ons per drink ·
                            <?= implode(' · ', array_map(
                                fn($addon) => e($addon['name'] . ' +' . money($addon['price'])),
                                $addons,
                            )) ?>
                        </p>
                    <?php endif; ?>
                    <div class="kornerstone-menu">
                        <?php foreach ($groups as $group => $items): ?>
                            <section class="panel pad kornerstone-category">
                                <h3><?= e($group) ?></h3>
                                <ul>
                                    <?php foreach ($items as $item => $price): ?>
                                        <li>
                                            <div class="kornerstone-item">
                                                <span><?= e($item) ?></span>
                                                <span class="kornerstone-price">
                                                    <?php if (is_array($price)): ?>
                                                        <?php foreach ($price as $kind => $amount): ?>
                                                            <?php $choice = $item . ' (' . $kind . ')'; ?>
                                                            <button class="light" type="button" data-menu-item="<?= e($choice) ?>"
                                                                aria-label="<?= e('Choose ' . $choice . ', ' . money($amount)) ?>" hidden>
                                                                <?= e($kind) ?> <?= money($amount) ?>
                                                            </button>
                                                            <noscript><span><?= e($kind) ?> <?= money($amount) ?></span></noscript>
                                                        <?php endforeach; ?>
                                                    <?php else: ?>
                                                        <?= money($price) ?>
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                            <?php if (!is_array($price)): ?>
                                                <button class="light" type="button" data-menu-item="<?= e($item) ?>"
                                                    aria-label="<?= e('Choose ' . $item) ?>" hidden>
                                                    <?= icon('plus') ?>
                                                </button>
                                            <?php endif; ?>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            </section>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>

        <section class="panel pad stack kornerstone-order" aria-labelledby="kornerstone-order-title">
            <h2 id="kornerstone-order-title"><?= icon('shopping-bag') ?> Your Order</h2>
            <p>Choose counter pickup or room delivery after adding an item.</p>
            <?php if (isset($_SESSION['last_dining_order'])): ?>
                <a class="link" href="<?= e(url('kornerstone-order', ['receipt' => $_SESSION['last_dining_order']])) ?>">
                    Check Your Last Order
                </a>
            <?php endif; ?>
            <form class="stack" data-kornerstone-order hidden>
                <label>
                    Menu item
                    <select name="item" required>
                        <option value="" disabled selected>Choose an item</option>
                        <?php foreach ($menu as $groups): ?>
                            <?php foreach ($groups as $group => $items): ?>
                                <optgroup label="<?= e($group) ?>">
                                    <?php foreach ($items as $item => $price): ?>
                                        <?php foreach (is_array($price) ? array_keys($price) : [''] as $kind): ?>
                                            <?php $choice = $kind === '' ? $item : $item . ' (' . $kind . ')'; ?>
                                            <option data-price="<?= $choices[$choice]['price'] ?>"
                                                <?= $choices[$choice]['addons'] ? 'data-allows-addons' : '' ?>>
                                                <?= e($choice) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php endforeach; ?>
                                </optgroup>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                        <option value="other">Other item from the menu</option>
                    </select>
                </label>
                <label data-other-item hidden>
                    Item name
                    <input name="other" maxlength="100" disabled>
                </label>
                <div class="pair">
                    <div class="kornerstone-quantity-field">
                        <label for="kornerstone-quantity">Quantity</label>
                        <div class="kornerstone-quantity">
                            <button class="light" type="button" data-quantity-step="-1"
                                aria-label="Decrease quantity" aria-controls="kornerstone-quantity">−</button>
                            <input id="kornerstone-quantity" name="quantity" type="number"
                                inputmode="numeric" min="1" max="99" value="1" required>
                            <button class="light" type="button" data-quantity-step="1"
                                aria-label="Increase quantity" aria-controls="kornerstone-quantity">+</button>
                        </div>
                    </div>
                    <label>
                        Special instructions
                        <input name="options" placeholder="e.g. less ice" maxlength="100">
                    </label>
                </div>
                <fieldset class="dining-addons" data-drink-addons hidden disabled>
                    <legend>Drink Add-ons</legend>
                    <?php foreach ($addons as $key => $addon): ?>
                        <label class="check">
                            <input type="checkbox" name="addon" value="<?= e($key) ?>"
                                data-addon-name="<?= e($addon['name']) ?>" data-addon-price="<?= $addon['price'] ?>">
                            <span><?= e($addon['name']) ?></span>
                            <b>+<?= money($addon['price']) ?> each</b>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <p class="dining-estimate" data-line-estimate hidden></p>
                <button type="submit"><?= icon('plus') ?> Add to order</button>
            </form>
            <a class="link dining-return" href="#dining-menu"><?= icon('arrow-up') ?> Back to menu</a>
            <noscript><p>Enable JavaScript to order online, or order at the hotel counter.</p></noscript>
            <ul class="kornerstone-items" data-order-items hidden></ul>
            <p class="dining-estimate" data-order-estimate hidden></p>
            <form class="stack" method="post" action="?p=kornerstone-order" data-dining-checkout
                data-confirm="Review Your Order" data-back="Edit Order" data-confirm-accept="Place Order with Hotel" hidden>
                <?= csrf() . hiddenFields(['receipt' => bin2hex(random_bytes(16))]) ?>
                <input type="hidden" name="items">
                <label>
                    How would you like to receive your order?
                    <select name="fulfillment">
                        <option value="pickup">Pick up at the counter</option>
                        <option value="room">Deliver to my room</option>
                    </select>
                </label>
                <label data-dining-room hidden>
                    Room number
                    <input name="room_number" placeholder="e.g. 409" maxlength="16" disabled>
                </label>
                <label>
                    Guest name
                    <input name="guest_name" autocomplete="name" required maxlength="100"
                        value="<?= e($user['name'] ?? '') ?>">
                </label>
                <label>
                    Contact number
                    <input name="guest_phone" type="tel" autocomplete="tel" required maxlength="30"
                        value="<?= e($user['phone'] ?? '') ?>">
                </label>
                <button type="submit">Review Order</button>
            </form>
            <p role="status" data-order-status></p>
        </section>
    </div>
</section>
