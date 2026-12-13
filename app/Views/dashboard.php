<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard · MeroTask</title>
    <link rel="stylesheet" href="assets/css/app.css">
    <script src="assets/js/dashboard.js" defer></script>
</head>
<body>
    <?php
    $activeNav = 'dashboard';
    include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'top-navigation.php';
    ?>

    <main class="page-shell" id="main-content">
        <section class="greeting-row" aria-labelledby="page-title">
            <div>
                <p class="eyebrow">Your day, at a glance</p>
                <h1 class="page-title" id="page-title"><span id="greeting-text"><?= e($greeting) ?></span>, Govinda</h1>
            </div>
            <div class="clock-block" aria-label="Current time in Kathmandu">
                <time class="clock-block__date" id="nepal-date"><?= e($nepalNow->format('l, F j, Y')) ?></time>
                <time class="clock-block__time" id="nepal-clock" datetime="<?= e($utcNow->format(DATE_ATOM)) ?>"><?= e($nepalNow->format('g:i:s A')) ?></time>
                <span class="clock-block__timezone">Kathmandu · NPT</span>
            </div>
        </section>

        <section class="overview-grid" aria-label="Today's progress and task summary">
            <article class="panel progress-card">
                <div class="panel-heading">
                    <div>
                        <p class="eyebrow">Today</p>
                        <h2 class="section-title">Today's progress</h2>
                    </div>
                    <?php if ($todayTaskCount > 0): ?>
                        <span class="progress-card__fraction"><?= e($completedTodayCount) ?> <span>of <?= e($todayTaskCount) ?></span></span>
                    <?php endif; ?>
                </div>

                <?php if ($todayTaskCount > 0): ?>
                    <progress class="progress-track" value="<?= e($progressPercent) ?>" max="100" aria-label="Today's task completion" aria-valuetext="<?= e($progressPercent . '% complete') ?>"><?= e($progressPercent) ?>%</progress>
                    <div class="progress-card__footer">
                        <p><?= e($progressMessage) ?></p>
                        <span class="progress-card__percent"><?= e($progressPercent) ?>%</span>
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
            <section class="panel task-panel" id="tasks-today" aria-labelledby="today-heading">
                <header class="panel-heading">
                    <div>
                        <p class="eyebrow">Keep your focus</p>
                        <h2 class="section-title" id="today-heading">Today's tasks <span class="section-count"><?= e($todayTaskCount) ?></span></h2>
                    </div>
                    <button class="button button--primary" type="button" data-demo-action="add task">Add task</button>
                </header>

                <?php if ($todayTasks !== []): ?>
                    <div class="task-list">
                        <?php foreach ($todayTasks as $task): ?>
                            <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'task-row.php'; ?>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <?php
                    $emptyTitle = 'No tasks due today';
                    $emptyMessage = 'Enjoy a clear day, or add a task when something comes up.';
                    include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'empty-state.php';
                    ?>
                <?php endif; ?>
            </section>

            <div class="secondary-sections">
                <section class="panel secondary-panel" id="overdue" aria-labelledby="overdue-heading">
                    <header class="panel-heading">
                        <div>
                            <p class="eyebrow">Needs attention</p>
                            <h2 class="section-title" id="overdue-heading">Overdue <span class="section-count"><?= e(count($overdueTasks)) ?></span></h2>
                        </div>
                        <a class="text-link" href="#overdue-tasks">View all</a>
                    </header>

                    <?php if ($overdueTasks !== []): ?>
                        <div class="task-list" id="overdue-tasks">
                            <?php foreach ($overdueTasks as $task): ?>
                                <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'task-row.php'; ?>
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

                <section class="panel secondary-panel" id="upcoming" aria-labelledby="upcoming-heading">
                    <header class="panel-heading">
                        <div>
                            <p class="eyebrow">Coming up</p>
                            <h2 class="section-title" id="upcoming-heading">Upcoming <span class="section-count"><?= e(count($upcomingTasks)) ?></span></h2>
                        </div>
                        <a class="text-link" href="#upcoming-tasks">View all</a>
                    </header>

                    <?php if ($upcomingTasks !== []): ?>
                        <div class="task-list" id="upcoming-tasks">
                            <?php foreach ($upcomingTasks as $task): ?>
                                <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'task-row.php'; ?>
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

        <p class="demo-note">Demo dashboard · Tasks and actions are not saved.</p>
    </main>

    <div class="live-notice" id="demo-notice" role="status" aria-live="polite" aria-atomic="true"></div>
</body>
</html>
