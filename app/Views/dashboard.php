<!doctype html>
<html lang="en">
<?php
$pageTitle = 'Dashboard · MeroTask';
$pageScripts = ['js/category-select.js', 'js/dashboard.js'];
$pageStyles = ['css/category-select.css'];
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
            <div class="clock-block" aria-label="Current date and time in <?= e($userTimezone ?? 'Asia/Kathmandu') ?>">
                <span class="clock-block__item">
                    <?= svg_icon('calendar') ?>
                    <time class="clock-block__date" id="nepal-date"><?= e($nepalNow->format('l, j F Y')) ?></time>
                </span>
                <span class="clock-block__separator" aria-hidden="true"></span>
                <span class="clock-block__item clock-block__item--time">
                    <?= svg_icon('clock') ?>
                    <time class="clock-block__time" id="nepal-clock" datetime="<?= e($utcNow->format(DATE_ATOM)) ?>"><?= e($nepalNow->format('g:i:s A')) ?></time>
                </span>
            </div>
        </section>

        <section class="overview-grid" aria-label="Today's progress and summary">
            <article class="progress-card">
                <h2 class="overview-title">Today's Progress</h2>
                <?php if ($todayTaskCount > 0): ?>
                    <div class="progress-card__readout">
                        <p class="progress-card__percent"><?= e($progressPercent) ?>%</p>
                        <div class="progress-card__meter">
                            <p class="progress-card__completed"><?= e($completedTodayCount) ?> of <?= e($todayTaskCount) ?> completed</p>
                            <progress class="progress-track" value="<?= e($progressPercent) ?>" max="100" aria-label="Today's task completion" aria-valuetext="<?= e($progressPercent . '% complete') ?>"><?= e($progressPercent) ?>%</progress>
                        </div>
                    </div>
                <?php else: ?>
                    <?php
                    $emptyTitle = 'Nothing due today';
                    $emptyMessage = 'You have some breathing room. Your upcoming tasks are below.';
                    include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'empty-state.php';
                    ?>
                <?php endif; ?>
            </article>

            <?php foreach ($summaryCards as $summaryCard): ?>
                <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'summary-card.php'; ?>
            <?php endforeach; ?>
        </section>

        <div class="dashboard-grid">
            <section class="task-panel" id="today-tasks" aria-labelledby="today-heading">
                <header class="task-panel__heading">
                    <h2 class="section-title" id="today-heading">
                        <?= svg_icon('calendar') ?>
                        <span>Today's Tasks <span class="section-count">(<?= e($todayTaskCount) ?>)</span></span>
                    </h2>
                    <button class="button button--primary add-task-button" type="button" data-open-dialog="add-task-dialog">
                        <?= svg_icon('plus') ?><span>Add Task</span>
                    </button>
                </header>

                <?php if ($todayTasks !== []): ?>
                    <table class="task-table" aria-label="Today's tasks">
                        <colgroup>
                            <col class="task-table__column-number">
                            <col class="task-table__column-task">
                            <col class="task-table__column-status">
                            <col class="task-table__column-action">
                            <col class="task-table__column-more">
                        </colgroup>
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">Task</th>
                                <th scope="col">Status</th>
                                <th scope="col">Action</th>
                                <th scope="col"><span class="visually-hidden">More actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($todayTasks as $index => $task): ?>
                                <?php
                                $rowNumber = $index + 1;
                                include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'task-row.php';
                                ?>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php foreach ($todayTasks as $task): ?>
                        <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'task-details-dialog.php'; ?>
                    <?php endforeach; ?>
                <?php else: ?>
                    <?php
                    $emptyTitle = 'No tasks due today';
                    $emptyMessage = 'Enjoy a clear day, or add a task when something comes up.';
                    include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'empty-state.php';
                    ?>
                <?php endif; ?>
            </section>

            <div class="secondary-sections">
                <section class="section-panel section-panel--overdue" id="overdue" aria-labelledby="overdue-heading">
                    <header class="section-panel__header section-panel__header--overdue">
                        <h2 class="section-title" id="overdue-heading">
                            <?= svg_icon('warning') ?>
                            <span>Overdue Tasks <span class="section-count">(<?= e(count($overdueTasks)) ?>)</span></span>
                        </h2>
                        <a class="view-all" href="#overdue-task-list">View All <?= svg_icon('arrow-right') ?></a>
                    </header>

                    <?php if ($overdueTasks !== []): ?>
                        <div class="side-task-list" id="overdue-task-list">
                            <?php foreach ($overdueTasks as $task): ?>
                                <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'side-task-row.php'; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <?php
                        $emptyTitle = 'Nothing overdue';
                        $emptyMessage = 'Tasks past their due date will show up here.';
                        include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'empty-state.php';
                        ?>
                    <?php endif; ?>
                </section>

                <section class="section-panel section-panel--upcoming" id="upcoming" aria-labelledby="upcoming-heading">
                    <header class="section-panel__header section-panel__header--upcoming">
                        <h2 class="section-title" id="upcoming-heading">
                            <?= svg_icon('calendar') ?>
                            <span>Upcoming Tasks <span class="section-count">(<?= e(count($upcomingTasks)) ?>)</span></span>
                        </h2>
                        <a class="view-all" href="#upcoming-task-list">View All <?= svg_icon('arrow-right') ?></a>
                    </header>

                    <?php if ($upcomingTasks !== []): ?>
                        <div class="side-task-list" id="upcoming-task-list">
                            <?php foreach ($upcomingTasks as $task): ?>
                                <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'side-task-row.php'; ?>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <?php
                        $emptyTitle = 'Nothing scheduled yet';
                        $emptyMessage = 'Future-due tasks will appear here.';
                        include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'empty-state.php';
                        ?>
                    <?php endif; ?>
                </section>
            </div>
        </div>

        <p class="demo-note">Live task data · Changes are saved to your account.</p>
    </main>

    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'app-footer.php'; ?>
    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'add-task-dialog.php'; ?>
    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'edit-task-dialog.php'; ?>

    <div class="live-notice" id="demo-notice" role="status" aria-live="polite" aria-atomic="true"></div>
    <script type="application/json" id="task-preview-data"><?= json_encode($tasks, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
</body>
</html>
