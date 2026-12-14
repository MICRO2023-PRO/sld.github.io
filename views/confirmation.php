<?php
$r = reservation(numberInput($_GET['id'] ?? 0), $user);
$invoice = isset($_GET['invoice']);
if ($invoice) {
    ensure($r['invoice_id'], 'An invoice is available after payment verification.');
}
$title = $invoice
    ? 'Invoice #' . str_pad($r['invoice_id'], 6, '0', STR_PAD_LEFT)
    : 'Reservation Details';
$download = isset($_GET['download']);
if ($download) {
    header('Content-Type: text/html; charset=utf-8');
    header(
        'Content-Disposition: attachment; filename="' .
            ($invoice ? 'invoice-' : 'reservation-') .
            $r['reference'] .
            '.html"',
    );
    require __DIR__ . '/partials/receipt-head.php';
}
?>
<section class="wrap receipt section">
    <article class="panel pad">
        <?php if (!$download) {
            echo brand();
        }
        ?>
        <div class="center">
            <h2><?= e($title) ?></h2>
            <p>
                <?= e($h['name']) ?> · <?= e($h['address']) ?>
                <br>
                <?= e($h['email'] . ' · ' . $h['phone']) ?>
            </p>
        </div>
        <?php if (!$invoice && $r['status'] === 'pending'): ?>
            <p class="stay-warning">
                Booking received. <?= awaitingDeposit($r)
                    ? 'The hotel will verify your 10% down payment before confirming your reservation.'
                    : 'Awaiting hotel confirmation.' ?>
            </p>
        <?php endif; ?>
        <div class="spread line">
            <b><?= e($r['reference']) ?></b>
            <small><?= nice($invoice ? $r['issued_at'] : $r['created_at']) ?></small>
        </div>
        <?php staySummary($r); ?>
        <?php if (!$download): ?>
            <div class="inline no-print">
                <a
                    class="btn light"
                    download
                    href="<?= e(url('confirmation', ['id' => $r['id'], 'download' => 1] + ($invoice ? ['invoice' => 1] : []))) ?>"
                >
                    <?= icon('download') ?>Download HTML
                </a>
                <button class="light" data-print><?= icon('printer') ?>Print / Save PDF</button>
                <a class="btn" href="?p=<?= dashboard($user) ?>">Dashboard</a>
            </div>
        <?php endif; ?>
    </article>
</section>
<?php if ($download) {
    echo '</body></html>';
    ob_end_flush();
    exit();
}
