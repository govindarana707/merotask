<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'MeroTask') ?></title>
    <link rel="icon" href="<?= e(asset_url('images/favicon.ico')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(asset_url('css/app.css')) ?>">
    <script src="<?= e(asset_url('js/app-shell.js')) ?>" defer></script>
    <?php foreach (($pageScripts ?? []) as $pageScript): ?>
        <script src="<?= e(asset_url($pageScript)) ?>" defer></script>
    <?php endforeach; ?>
</head>
