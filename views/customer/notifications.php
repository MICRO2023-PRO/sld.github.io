<?php
$title = 'Notifications';
if ($post) {
    run('UPDATE notifications SET read_at=NOW() WHERE user_id=? AND read_at IS NULL', [
        $user['id'],
    ]);
    go($page);
}
?>
<div class="spread">
    <h1>Notifications</h1>
    <form method="post">
        <?= csrf() ?>
        <button class="light">Mark All Read</button>
    </form>
</div>
<article class="panel pad">
    <?php activity($user['id']); ?>
</article>
