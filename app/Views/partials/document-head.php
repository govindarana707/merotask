<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="api-base-url" content="<?= e(app_url('api.php')) ?>">
    <meta name="user-timezone" content="<?= e($userTimezone ?? 'Asia/Kathmandu') ?>">
    <meta name="user-timezone-resolved" content="<?= !empty($userTimezoneResolved) || empty($dashboardDataLoading) ? 'true' : 'false' ?>">
    <meta name="automatic-sync-enabled" content="<?= !empty($automaticSyncEnabled) ? 'true' : 'false' ?>">
    <title><?= e($pageTitle ?? 'MeroTask') ?></title>
    <link rel="icon" href="<?= e(asset_url('images/favicon.ico')) ?>" type="image/x-icon">
    <link rel="stylesheet" href="<?= e(asset_url('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset_url('css/async-ui.css')) ?>">
    <?php if (!empty($logoutToastNotificationsEnabled) && !in_array('css/toast-notifications.css', $pageStyles ?? [], true)): ?>
        <link rel="stylesheet" href="<?= e(asset_url('css/toast-notifications.css')) ?>">
    <?php endif; ?>
    <?php foreach (($pageStyles ?? []) as $pageStyle): ?>
        <link rel="stylesheet" href="<?= e(asset_url($pageStyle)) ?>">
    <?php endforeach; ?>
    <script src="<?= e(asset_url('js/app-shell.js')) ?>" defer></script>
    <script src="<?= e(asset_url('js/api-client.js')) ?>" defer></script>
    <script src="<?= e(asset_url('js/async-ui.js')) ?>" defer></script>
    <?php if (!empty($logoutToastNotificationsEnabled) && !in_array('js/toast-notifications.js', $pageScripts ?? [], true)): ?>
        <script src="<?= e(asset_url('js/toast-notifications.js')) ?>" defer></script>
    <?php endif; ?>
    <?php foreach (($pageScripts ?? []) as $pageScript): ?>
        <script src="<?= e(asset_url($pageScript)) ?>" defer></script>
    <?php endforeach; ?>
</head>
