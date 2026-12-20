<!doctype html>
<html lang="en">
<?php
$pageTitle = 'Dashboard · MeroTask';
$actionLoadingScriptVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/js/action-loading.js');
$actionLoadingStyleVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/css/action-loading.css');
$sweetAlertVersion = '11.26.27';
$sweetAlertAssets = 'vendor/sweetalert2/' . $sweetAlertVersion . '/dist/';
$pageScripts = ["js/action-loading.js?v={$actionLoadingScriptVersion}", 'js/category-select.js', $sweetAlertAssets . 'sweetalert2.all.min.js', 'js/confirmation-dialog.js', 'js/dashboard.js'];
$pageStyles = ['css/category-select.css', 'css/dashboard-break-mode.css', $sweetAlertAssets . 'sweetalert2.min.css', "css/action-loading.css?v={$actionLoadingStyleVersion}"];
include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'document-head.php';
?>
<body>
    <?php
    $activeNav = 'dashboard';
    include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'top-navigation.php';
    ?>

    <main class="page-shell" id="main-content">
        <section class="greeting-row" aria-labelledby="page-title">
            <h1 class="page-title" id="page-title"><span id="greeting-text"><?= e($greeting) ?></span>, <?= e($currentUser->displayName ?? 'Member') ?>.</h1>
            <div class="clock-block" aria-label="<?= !empty($userTimezoneResolved) ? 'Current date and time in ' . e($userTimezone ?? 'Asia/Kathmandu') : 'Loading your configured date and time' ?>"<?= empty($userTimezoneResolved) ? ' aria-busy="true"' : '' ?>>
                <span class="clock-block__item">
                    <?= svg_icon('calendar') ?>
                    <time class="clock-block__date" id="nepal-date"><?= !empty($userTimezoneResolved) ? e($nepalNow->format('l, j F Y')) : 'Loading date…' ?></time>
                </span>
                <span class="clock-block__separator" aria-hidden="true"></span>
                <span class="clock-block__item clock-block__item--time">
                    <?= svg_icon('clock') ?>
                    <time class="clock-block__time" id="nepal-clock"<?= !empty($userTimezoneResolved) ? ' datetime="' . e($utcNow->format(DATE_ATOM)) . '"' : '' ?>><?= !empty($userTimezoneResolved) ? e($nepalNow->format('g:i:s A')) : 'Loading time…' ?></time>
                </span>
            </div>
        </section>

        <?php if (!empty($dashboardDataLoading)): ?>
            <?php include __DIR__ . '/partials/dashboard-loading.php'; ?>
        <?php else: ?>
            <?php include __DIR__ . '/partials/dashboard-data.php'; ?>
        <?php endif; ?>
        <p class="demo-note"><?= !empty($applicationDataEnabled) ? 'Live task data · Changes are saved to your account.' : 'Task features are inactive during authentication and navigation development.' ?></p>
    </main>

    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'app-footer.php'; ?>
    <div hidden id="dashboard-category-icon-templates">
        <?php foreach (\MeroTask\Support\Categories::ICONS as $iconName): ?>
            <span data-category-icon-template="<?= e($iconName) ?>"><?= svg_icon($iconName) ?></span>
        <?php endforeach; ?>
    </div>
    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'add-task-dialog.php'; ?>
    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'edit-task-dialog.php'; ?>

    <div class="live-notice" id="demo-notice" role="status" aria-live="polite" aria-atomic="true"></div>
    <?php if (is_array($authFlashNotification ?? null)): ?>
        <div hidden data-auth-toast-flash data-message="<?= e($authFlashNotification['message']) ?>" data-type="<?= e($authFlashNotification['type']) ?>"></div>
    <?php endif; ?>
</body>
</html>
