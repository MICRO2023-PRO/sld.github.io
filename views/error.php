<!doctype html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Request error</title>
        <link rel="stylesheet" href="assets/style.css">
        <link rel="stylesheet" media="screen" href="assets/glass.css">
        <script defer src="assets/lucide.min.js"></script>
        <script defer src="assets/app.js?v=<?= filemtime(__DIR__ . '/../public/assets/app.js') ?>"></script>
    </head>
    <body>
        <main class="wrap panel error-pane">
            <h1><?= e($message) ?></h1>
            <button type="button" data-history-back>Go Back</button>
            <a class="btn light" href="?p=home">Return home</a>
            <a class="btn light" href="?p=rooms">Find rooms</a>
        </main>
    </body>
</html>
