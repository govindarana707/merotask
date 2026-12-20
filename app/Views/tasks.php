<?php
$taskSubcategories=[];
if ($applicationDataEnabled) {
    require_once dirname(__DIR__).'/Support/Subcategories.php';
    try {$taskSubcategories=(new \MeroTask\Support\Subcategories($supabaseClient,$currentUser))->all();}
    catch (Throwable) {http_response_code(503);echo 'Unable to load task subcategories. Please try again.';return;}
}
$date = $today->format('Y-m-d');
$matches = static fn (array $task, string $key): bool => match ($key) {
    'today' => !in_array($task['status'],['missed','suspended'],true) && $task['due_date'] === $date,
    'upcoming' => !in_array($task['status'],['completed','missed','suspended'],true) && $task['due_date'] > $date,
    'overdue' => task_is_overdue($task,$today),
    'completed' => $task['status'] === 'completed',
    'pending' => $task['status'] === 'pending' && $task['due_date'] >= $date,
    'in_progress' => $task['status'] === 'in_progress',
    'missed' => $task['status'] === 'missed',
    'suspended' => $task['status'] === 'suspended',
    default => !in_array($task['status'],['missed','suspended'],true),
};
$count = static fn (string $key): int => count(array_filter($tasks, static fn ($task) => $matches($task, $key)));
$tabs = ['all'=>'All Tasks', 'today'=>'Today', 'upcoming'=>'Upcoming', 'completed'=>'Completed', 'overdue'=>'Overdue', 'missed'=>'Missed Habits', 'suspended'=>'Suspended Habits'];
$pageTitle = 'Tasks - MeroTask';
$tasksScriptVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/js/tasks.js');
$taskImportScriptVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/js/task-import.js');
$actionLoadingScriptVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/js/action-loading.js');
$actionLoadingStyleVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/css/action-loading.css');
$sweetAlertVersion = '11.26.27';
$sweetAlertAssets = 'vendor/sweetalert2/' . $sweetAlertVersion . '/dist/';
$pageStyles = ['css/category-select.css', 'css/tasks.css', 'css/task-import.css', 'css/toast-notifications.css', $sweetAlertAssets . 'sweetalert2.min.css', "css/action-loading.css?v={$actionLoadingStyleVersion}"];
$pageScripts = ["js/action-loading.js?v={$actionLoadingScriptVersion}", 'js/category-select.js', 'js/toast-notifications.js', $sweetAlertAssets . 'sweetalert2.all.min.js', 'js/confirmation-dialog.js', 'js/tasks.js?v=' . $tasksScriptVersion, 'js/task-import.js?v=' . $taskImportScriptVersion];
?>
<!doctype html>
<html lang="en">
<?php include __DIR__ . '/partials/document-head.php'; ?>
<body>
<?php include __DIR__ . '/partials/top-navigation.php'; ?>
<main class="page-shell management-page" id="main-content">
    <section class="management-heading"><div><h1 class="page-title">Tasks</h1><p>Organize and manage all your tasks.</p></div><div class="management-heading-actions"><button class="button button--outline" type="button" id="task-import-open"><?= svg_icon('file') ?>Import Tasks</button><button class="button button--primary" type="button" id="management-add"><?= svg_icon('plus') ?>Add Task</button></div></section>
    <p class="management-notice"><?= svg_icon('info') ?>Your tasks are saved to your account.</p>
    <section class="management-summary" aria-label="Task summary">
        <?php foreach (['all'=>['Total Tasks','tasks'], 'pending'=>['Pending','clock'], 'completed'=>['Completed','check-circle'], 'overdue'=>['Overdue','warning']] as $key => [$label,$icon]): ?>
            <div data-summary="<?= e($key) ?>"><?php $summaryCard = ['key'=>$key, 'label'=>$label,'icon'=>$icon,'value'=>$count($key)]; include __DIR__ . '/partials/summary-card.php'; ?></div>
        <?php endforeach; ?>
    </section>
    <section class="management-filters" aria-label="Task filters">
        <input class="add-task-form__control" type="search" id="task-search" aria-label="Search tasks" placeholder="Search tasks...">
        <select class="add-task-form__control" id="task-category-filter" aria-label="Filter by category"><option value="">All Categories</option><?php foreach ($demoCategories as $category): ?><option><?= e($category['name']) ?></option><?php endforeach; ?></select>
        <select class="add-task-form__control" id="task-subcategory-filter" aria-label="Filter by subcategory" disabled><option value="">All Subcategories</option></select>
        <select class="add-task-form__control" id="task-priority-filter" aria-label="Filter by priority"><option value="">All Priorities</option><?php foreach (['high','medium','low'] as $priority): ?><option value="<?= e($priority) ?>"><?= e(ucfirst($priority)) ?></option><?php endforeach; ?></select>
        <select class="add-task-form__control" id="task-date-filter" aria-label="Filter by date"><option value="">All Dates</option><option value="today">Today</option><option value="past">Past dates</option><option value="future">Future dates</option></select>
        <button class="button button--neutral" type="button" id="task-clear" hidden>Clear filters</button>
    </section>
    <div class="management-tabs" role="group" aria-label="Task views"><?php foreach ($tabs as $key=>$label): ?><button type="button" data-tab="<?= e($key) ?>" aria-pressed="<?= $key === 'all' ? 'true' : 'false' ?>"><?= e($label) ?> (<span><?= e($count($key)) ?></span>)</button><?php endforeach; ?></div>
    <p class="management-feedback" id="management-feedback" role="status"></p>
    <section class="management-panel" aria-label="Tasks list">
        <table class="management-table"><caption class="visually-hidden">Sample task management list</caption><thead><tr><th scope="col">Task</th><th scope="col">Due Date</th><th scope="col">Priority</th><th scope="col">LP (Reward/Penalty)</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead><tbody id="management-list"><?php foreach (array_slice(array_values(array_filter($tasks,static fn($task)=>!in_array($task['status'],['missed','suspended'],true))),0,4) as $task) include __DIR__ . '/partials/management-task-row.php'; ?></tbody></table>
        <p class="management-empty" id="management-empty" hidden></p>
        <div class="management-footer"><p id="management-count" role="status">Showing <?= e(min(4,$count('all'))) ?> of <?= e($count('all')) ?> tasks</p><nav id="management-pages" aria-label="Task pagination"></nav></div>
    </section>
</main>
<?php include __DIR__ . '/partials/app-footer.php'; include __DIR__ . '/partials/add-task-dialog.php'; include __DIR__ . '/partials/task-import-dialog.php'; ?>
<template id="management-row-template"><?php $task = $tasks[0] ?? ['id'=>'','title'=>'','category'=>'Uncategorized','due_date'=>$date,'status'=>'pending','priority'=>'medium','completion_reward'=>0,'failure_penalty'=>0]; include __DIR__ . '/partials/management-task-row.php'; ?></template>
<script type="application/json" id="management-seed"><?= json_encode(['tasks'=>$tasks,'today'=>$today->format('Y-m-d'),'categories'=>$demoCategories,'subcategories'=>$taskSubcategories], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
</body>
</html>
