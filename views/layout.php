<?php
// The two page markers enclose the default homepage in the shared HTML document.
$template = file_get_contents(__DIR__ . '/../index.html');
[$start, $homepage, $end] = explode('<!-- page -->', $template, 3);
$portal = $admin || $customer;
$accountDialog = in_array($page, ['auth/login', 'auth/register'], true);

if ($accountDialog) {
    require __DIR__ . '/home.php';
}

$portalStyles = $portal
    ? '<link rel="stylesheet" href="public/assets/portal.css">
        <link rel="stylesheet" href="public/assets/admin.css">'
    : '';

// Resolve only template assets. Never substitute text inside guest or hotel content.
$start = strtr($start, [
    '<!-- portal-styles -->' => $portalStyles,
    '<!-- rooms-styles -->' =>
        $page === 'rooms' ? '<link rel="stylesheet" href="public/assets/rooms.css">' : '',
    '<!-- about-styles -->' =>
        $page === 'about' ? '<link rel="stylesheet" href="public/assets/about.css">' : '',
    '<!-- home-scripts -->' => $page === 'home' || $accountDialog
        ? '<script defer src="public/assets/amenities.js"></script>'
        : '',
]);
$start = preg_replace_callback(
    '~public/assets/([a-z0-9.-]+)~',
    static function ($match) {
        $file = 'assets/' . $match[1];
        return $file . '?v=' . filemtime(__DIR__ . '/../public/' . $file);
    },
    $start,
);
echo strtr($start, [
    '<title>Seventy Five Inn</title>' =>
        '<title>' . e(($title ?? 'Welcome') . ' · ' . $h['name']) . '</title>',
    '<body>' => '<body data-today="' . today() . '">',
]);
?>
<?php require __DIR__ . '/partials/header.php'; ?>

<?php require __DIR__ . '/partials/confirmation.php'; ?>

<?php if (isset($_SESSION['flash'])):

    [$msg, $bad] = $_SESSION['flash'];
    unset($_SESSION['flash']);
    ?>
    <div role="<?= $bad ? 'alert' : 'status' ?>" class="toast <?= $bad ? 'bad' : '' ?>">
        <?= icon($bad ? 'circle-alert' : 'circle-check') ?>
        <span><?= e($msg) ?></span>
        <button class="plain dismiss" aria-label="Dismiss" data-close><?= icon('x') ?></button>
    </div>
<?php
endif; ?>

<?php if ($accountDialog): ?>
    <dialog id="sign-in" aria-labelledby="auth-title" open>
        <a class="dismiss" href="?p=home" aria-label="Close sign in"><?= icon('x') ?></a>
        <?= $body ?>
    </dialog>
<?php endif; ?>

<?php if ($portal): ?>
    <main class="portal">
        <?php sidebar($admin, $page, $user); ?>
        <section class="stack"><?= $body ?></section>
    </main>
<?php elseif ($page === 'home' || $accountDialog): ?>
    <?php
    if ($accountDialog) {
        $homeSlots['<main>'] = '<main inert>';
    }
    echo strtr($homepage, $homeSlots);
    ?>
<?php else: ?>
    <main><?= $body ?></main>
<?php endif; ?>

<?php if (!$portal && $user): ?>
    <form class="wrap signout" action="?p=auth/logout" method="post">
        <?= csrf() ?>
        <button class="plain"><?= icon('log-out') ?> Sign Out</button>
    </form>
<?php endif; ?>

<?php
echo $end;

