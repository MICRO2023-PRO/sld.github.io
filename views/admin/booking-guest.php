<?php
requireRole($user, ['admin', 'staff']);
$query = field($_GET['q'] ?? '', 190, false);
?>
<div class="panel pad stack guest-lookup">
    <form class="inline" method="get" data-auto-filter>
        <input type="hidden" name="p" value="booking">
        <label>
            Find an existing guest
            <input
                type="search"
                name="q"
                placeholder="Name or email"
                maxlength="190"
                value="<?= e($query) ?>"
            >
        </label>
        <button type="button" class="light" data-clear-search>Clear</button>
        <noscript><button>Search</button></noscript>
    </form>
    <div data-filter-results class="lookup-results" aria-live="polite">
        <?php if ($query !== ''):
                $matches = rows(
                    'SELECT id,name,email
                     FROM guests
                     WHERE LOCATE(?,name)>0 OR LOCATE(?,email)>0
                     ORDER BY name,id LIMIT 15',
                    [$query, $query],
                );
                if (
                    !$matches
                ):
        ?>
            <span>No matches. Try another search or enter a new guest below.</span>
        <?php endif; ?>
        <form method="post" class="stack">
            <?= csrf() . hiddenFields(['nonce' => $d['nonce']]) ?>
            <?php foreach ($matches as $match): ?>
                <div class="spread">
                    <span><?= e($match['name']) ?> · <?= e($match['email']) ?> · #<?= $match['id'] ?></span>
                    <button class="light" name="profile" value="<?= $match['id'] ?>">Use Profile</button>
                </div>
            <?php endforeach; ?>
        </form>
        <?php endif; ?>
    </div>
    <?php if (isset($d['guest_id'])): ?>
        <form method="post" class="spread">
            <?= csrf() . hiddenFields(['nonce' => $d['nonce']]) ?>
            <span>Linked to guest #<?= $d['guest_id'] ?>. Edits apply only to this stay.</span>
            <button class="light" name="profile" value="new">Use New Guest</button>
        </form>
    <?php else: ?>
        <span>Enter a new guest below to create a profile without a login.</span>
    <?php endif; ?>
</div>
