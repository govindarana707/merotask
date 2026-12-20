<?php
$reportTypes = require dirname(__DIR__) . '/Data/report_types.php';
$reports = $reportData;
$pageTitle = 'Reports — MeroTask';
$pageStyles = ['css/reports.css'];
$pageScripts = ['js/reports.js'];
?>
<!doctype html>
<html lang="en">
<?php include __DIR__ . '/partials/document-head.php'; ?>
<body>
<?php include __DIR__ . '/partials/top-navigation.php'; ?>
<main class="page-shell reports-page" id="main-content">
    <section class="reports-heading" aria-labelledby="page-title">
        <div><h1 class="page-title" id="page-title">Reports</h1><p>Review your productivity, tasks, and Loyalty Points progress.</p></div>
        <button class="button button--primary" type="button" data-generate="daily"><?= svg_icon('plus') ?>Generate Report</button>
    </section>
    <section class="report-types" aria-label="Choose a report type">
        <?php foreach ($reportTypes as $type => $definition): ?>
        <button class="report-type-card" type="button" data-generate="<?= e($type) ?>"><span class="report-type-icon report-badge--<?= e($type) ?>"><?= svg_icon($definition[2]) ?></span><span><strong><?= e($definition[0]) ?></strong><small><?= e($definition[1]) ?></small></span></button>
        <?php endforeach; ?>
    </section>
    <p class="reports-notice" role="note"><?= svg_icon('info') ?><span>Reports use your saved tasks and points. Generated snapshots remain unchanged when records are edited later.</span></p>
    <form class="reports-filters" role="search" id="reports-filters">
        <div><label class="visually-hidden" for="report-search">Search reports by name</label><input class="add-task-form__control" id="report-search" type="search" placeholder="Search reports by name…" maxlength="120"></div>
        <div><label class="visually-hidden" for="report-filter-type">Report type filter</label><select class="add-task-form__control" id="report-filter-type"><option value="">All report types</option><?php foreach ($reportTypes as $type => $definition): ?><option value="<?= e($type) ?>"><?= e($definition[0]) ?></option><?php endforeach; ?></select></div>
        <div><label class="visually-hidden" for="report-filter-period">Reporting period filter</label><select class="add-task-form__control" id="report-filter-period"><option value="">All periods</option></select></div>
        <button class="button button--neutral" type="button" id="report-clear" hidden>Clear filters</button>
    </form>
    <p class="reports-feedback" role="status" id="reports-feedback"></p>
    <section class="reports-panel" aria-label="Saved reports">
        <table class="reports-table"><caption class="visually-hidden">Saved account reports.</caption><thead><tr><th scope="col">Report name</th><th scope="col">Type</th><th scope="col">Period</th><th scope="col">Generated on</th><th scope="col">Actions</th></tr></thead><tbody id="report-list"><?php foreach ($reports as $index => $report) { include __DIR__ . '/partials/report-row.php'; } ?></tbody></table>
        <p class="reports-empty" id="reports-empty" hidden></p>
        <p class="reports-count" id="report-count" role="status">Showing 5 of 5 preview reports</p>
    </section>
    <noscript><p>Enable JavaScript to filter reports and open their saved previews.</p></noscript>
</main>
<?php include __DIR__ . '/partials/app-footer.php'; ?>
<dialog class="task-dialog" id="report-generate-dialog" aria-labelledby="report-generate-title" aria-describedby="report-generate-note">
    <div class="task-dialog__header"><h2 class="task-dialog__title" id="report-generate-title">Generate Report</h2><button class="button button--neutral" type="button" data-close>Cancel</button></div>
    <form class="task-dialog__body" id="report-form">
        <p id="report-generate-note">Create a saved snapshot of your actual activity for this period. PDF downloads remain private to your account.</p>
        <div class="add-task-form__field"><label for="report-type">Report type</label><select class="add-task-form__control" id="report-type" name="type" required><?php foreach ($reportTypes as $type => $definition): ?><option value="<?= e($type) ?>"><?= e($definition[0]) ?></option><?php endforeach; ?></select></div>
        <div class="add-task-form__field" id="report-date-field"><label id="report-date-label" for="report-date">Report date</label><input class="add-task-form__control" id="report-date" type="date" required></div>
        <div class="reports-date-range" id="report-range" hidden><?php foreach (['start' => 'Start date', 'end' => 'End date'] as $key => $label): ?><div class="add-task-form__field"><label for="report-<?= e($key) ?>"><?= e($label) ?></label><input class="add-task-form__control" id="report-<?= e($key) ?>" type="date"></div><?php endforeach; ?></div>
        <div class="add-task-form__field"><label for="report-title">Report title (optional)</label><input class="add-task-form__control" id="report-title" type="text" maxlength="100"></div>
        <p id="report-form-error" class="reports-error" role="alert" hidden></p>
        <div class="report-form-actions"><button class="button button--neutral" type="button" data-close>Cancel</button><button class="button button--primary" type="submit">Generate Report</button></div>
    </form>
</dialog>
<dialog class="task-dialog report-preview-dialog" id="report-preview-dialog" aria-labelledby="report-preview-heading">
    <div class="task-dialog__header"><h2 class="task-dialog__title" id="report-preview-heading">Report preview</h2><button class="button button--neutral" type="button" data-close>Close</button></div>
    <article class="report-paper" id="report-paper"><div class="wordmark"><img class="wordmark__icon" src="<?= e(asset_url('images/logo-icon.png')) ?>" width="26" height="26" alt=""><span class="wordmark__text"><span>Mero</span>Task</span></div><p class="reports-notice">Saved activity snapshot</p><h2 id="preview-title"></h2><p id="preview-period"></p><p id="preview-generated"></p><p id="preview-note"></p><dl class="report-metrics" id="preview-metrics"></dl><h3>Activity details</h3><table class="report-detail-table"><caption class="visually-hidden">Saved report details</caption><thead><tr id="preview-columns"></tr></thead><tbody id="preview-details"></tbody></table><footer>© <?= e($nepalNow->format('Y')) ?> MeroTask · Saved activity snapshot.<br>Dates and times use the report timezone.</footer></article>
</dialog>
<template id="report-row-template"><?php $index = 0; $report = $reports[0] ?? ['id'=>'','type'=>'daily','title'=>'','description'=>'','period'=>'','generated'=>$utcNow->format(DATE_ATOM),'timezone'=>$userTimezone??'Asia/Kathmandu']; include __DIR__ . '/partials/report-row.php'; ?></template>
<script type="application/json" id="report-seed"><?= json_encode(['types' => $reportTypes, 'reports' => $reports, 'today' => $today->format('Y-m-d')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
</body>
</html>
