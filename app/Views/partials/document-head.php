<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'MeroTask') ?></title>
    <link rel="icon" href="/assets/images/favicon.ico" type="image/x-icon">
    <link rel="stylesheet" href="/assets/css/app.css">
    <?php foreach (($pageScripts ?? []) as $pageScript): ?>
        <script src="<?= e($pageScript) ?>" defer></script>
    <?php endforeach; ?>
</head>
