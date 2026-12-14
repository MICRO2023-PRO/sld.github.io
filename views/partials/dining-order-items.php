<?php
$lines = json_decode($order['items'], true, 512, JSON_THROW_ON_ERROR);
$subtotal = 0;
$hasUnpricedItems = false;
?>
<ul class="kornerstone-items">
    <?php foreach ($lines as $line): ?>
        <?php
        $lineTotal = diningLinePrice($line);
        $subtotal += $lineTotal ?? 0;
        $hasUnpricedItems = $hasUnpricedItems || $lineTotal === null;
        ?>
        <li>
            <span>
                <?= (int) $line['count'] ?> × <?= e($line['name']) ?>
                <?php foreach ($line['addons'] ?? [] as $addon): ?>
                    <small class="dining-line-addon"><?= e($addon['name']) ?> +<?= money($addon['price']) ?> each</small>
                <?php endforeach; ?>
                <?php if ($line['details'] !== ''): ?>
                    <small>(<?= e($line['details']) ?>)</small>
                <?php endif; ?>
            </span>
            <span>
                <?= $lineTotal === null ? 'Ask hotel' : money($lineTotal) ?>
            </span>
        </li>
    <?php endforeach; ?>
</ul>
<p class="dining-estimate">
    <?php if ($hasUnpricedItems && !$subtotal): ?>
        The hotel will confirm the total.
    <?php elseif ($hasUnpricedItems): ?>
        Priced items: <?= money($subtotal) ?> · Other items priced by the hotel
    <?php else: ?>
        Estimated total: <?= money($subtotal) ?>
    <?php endif; ?>
</p>
