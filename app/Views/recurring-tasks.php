<?php

$routineSubcategories=[];
if ($applicationDataEnabled) {
    require_once dirname(__DIR__).'/Support/Subcategories.php';
    try {$routineSubcategories=(new \MeroTask\Support\Subcategories($supabaseClient,$currentUser))->all();}
    catch (Throwable) {http_response_code(503);echo 'Unable to load routine subcategories. Please try again.';return;}
}
$pageTitle = 'Recurring Tasks · MeroTask';
$actionLoadingScriptVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/js/action-loading.js');
$actionLoadingStyleVersion = filemtime(dirname(__DIR__, 2) . '/public/assets/css/action-loading.css');
$pageScripts = ["js/action-loading.js?v={$actionLoadingScriptVersion}", 'js/category-select.js', 'js/toast-notifications.js', 'js/recurring-tasks.js'];
$pageStyles = ['css/recurring-tasks.css', 'css/category-select.css', 'css/toast-notifications.css', "css/action-loading.css?v={$actionLoadingStyleVersion}"];
$weekdays = [
    1 => 'Monday',
    2 => 'Tuesday',
    3 => 'Wednesday',
    4 => 'Thursday',
    5 => 'Friday',
    6 => 'Saturday',
    7 => 'Sunday',
];
$recurringIconNames = array_values(array_unique(array_merge(
    array_column($demoCategories, 'icon'),
    ['layers','clock', 'calendar', 'more-vertical']
)));
$activeRoutineCount = count(array_filter($recurringTasks, static fn (array $routine): bool => $routine['active']));
$pausedRoutineCount = count($recurringTasks) - $activeRoutineCount;

include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'document-head.php';
?>
<body>
    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'top-navigation.php'; ?>

    <main class="page-shell recurring-page" id="main-content">
        <section class="recurring-heading" aria-labelledby="page-title">
            <div>
                <h1 class="page-title" id="page-title">Recurring Tasks</h1>
                <p class="recurring-heading__description">Manage your repeating tasks and build consistent routines.</p>
            </div>
            <button class="button button--primary" type="button" data-open-routine-dialog>
                <?= svg_icon('plus') ?><span>Add Routine</span>
            </button>
        </section>

        <p class="recurring-preview-note" role="note">
            <?= svg_icon('info') ?>
            <span>Routines and generated tasks are saved. Missed occurrences catch up when you use the app.</span>
        </p>

        <section class="recurring-summary-cards" aria-label="Routine totals">
            <article class="recurring-summary-card">
                <span class="recurring-summary-card__icon recurring-summary-card__icon--total"><?= svg_icon('repeat') ?></span>
                <span class="recurring-summary-card__content">
                    <span>Total routines</span>
                    <strong data-total-routines><?= e(count($recurringTasks)) ?></strong>
                </span>
            </article>
            <article class="recurring-summary-card">
                <span class="recurring-summary-card__icon recurring-summary-card__icon--active"><?= svg_icon('play') ?></span>
                <span class="recurring-summary-card__content">
                    <span>Active</span>
                    <strong class="recurring-status__active" data-active-routines><?= e($activeRoutineCount) ?></strong>
                </span>
            </article>
            <article class="recurring-summary-card">
                <span class="recurring-summary-card__icon recurring-summary-card__icon--paused"><?= svg_icon('pause') ?></span>
                <span class="recurring-summary-card__content">
                    <span>Paused</span>
                    <strong class="recurring-status__paused" data-paused-routines><?= e($pausedRoutineCount) ?></strong>
                </span>
            </article>
        </section>

        <section class="recurring-list-panel" aria-labelledby="routine-list-heading">
            <h2 class="visually-hidden" id="routine-list-heading">Recurring task list</h2>
            <div class="recurring-toolbar">
                <label class="recurring-search">
                    <span class="visually-hidden">Search recurring tasks</span>
                    <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="10.8" cy="10.8" r="6.8"></circle>
                        <path d="m16 16 5 5"></path>
                    </svg>
                    <input type="search" placeholder="Search routines..." autocomplete="off" data-routine-search>
                </label>
                <label class="recurring-category-filter"><span class="visually-hidden">Filter by category</span><select class="add-task-form__control" data-routine-category-filter><option value="">All Categories</option><?php foreach ($demoCategories as $category): ?><option><?= e($category['name']) ?></option><?php endforeach; ?></select></label>
                <label class="recurring-category-filter"><span class="visually-hidden">Filter by subcategory</span><select class="add-task-form__control" data-routine-subcategory-filter disabled><option value="">All Subcategories</option></select></label>
                <label class="recurring-status-filter">
                    <span class="visually-hidden">Filter by status</span>
                    <select data-status-filter>
                        <option value="all">All statuses</option>
                        <option value="active">Active</option>
                        <option value="paused">Paused</option>
                    </select>
                </label>
            </div>

            <div class="recurring-frequency-filters" role="group" aria-label="Filter by frequency">
                <?php foreach (['all' => 'All routines', 'daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'custom' => 'Custom'] as $frequency => $label): ?>
                    <button class="recurring-frequency-filter<?= $frequency === 'all' ? ' is-active' : '' ?>" type="button" data-frequency-filter="<?= e($frequency) ?>" aria-pressed="<?= $frequency === 'all' ? 'true' : 'false' ?>"><?= e($label) ?></button>
                <?php endforeach; ?>
            </div>

            <div class="recurring-table-container">
                <table class="recurring-table">
                    <caption class="visually-hidden">Recurring routine schedules, next runs, Loyalty Points, and status.</caption>
                    <colgroup>
                        <col class="recurring-table__task-column">
                        <col class="recurring-table__schedule-column">
                        <col class="recurring-table__next-column">
                        <col class="recurring-table__points-column">
                        <col class="recurring-table__status-column">
                        <col class="recurring-table__actions-column">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col">Task</th>
                            <th scope="col">Schedule</th>
                            <th scope="col">Next Run</th>
                            <th scope="col">LP</th>
                            <th scope="col">Status</th>
                            <th scope="col">Actions</th>
                        </tr>
                    </thead>
                    <tbody data-routine-list aria-live="polite" aria-relevant="additions removals text"></tbody>
                </table>
                <p class="recurring-empty" data-routine-empty hidden>No recurring tasks yet. Add a routine to get started.</p>
                <p class="recurring-empty" data-filter-empty hidden>No routines match the selected search and filters.</p>
                <p class="recurring-table-footer" aria-live="polite">
                    Showing <span data-visible-routines><?= e(count($recurringTasks)) ?></span> of <span data-counted-routines><?= e(count($recurringTasks)) ?></span> routines
                </p>
            </div>
            <noscript><p class="recurring-empty">Enable JavaScript to interact with this page.</p></noscript>
        </section>
    </main>

    <?php include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'app-footer.php'; ?>

    <dialog class="task-dialog routine-dialog" id="routine-dialog" aria-labelledby="routine-dialog-title">
        <div class="task-dialog__header">
            <h2 class="task-dialog__title" id="routine-dialog-title">Add Recurring Task</h2>
            <button class="button button--neutral" type="button" data-close-routine-dialog>Cancel</button>
        </div>
        <form class="task-dialog__body routine-form" id="routine-form" novalidate>
            <input type="hidden" name="routine_id">
            <p data-routine-error role="alert" hidden></p>

            <div class="add-task-form__field routine-form__wide">
                <label for="routine-name">Task name</label>
                <input class="add-task-form__control" id="routine-name" name="name" type="text" maxlength="120" required>
            </div>
            <div class="add-task-form__field routine-form__wide">
                <label for="routine-description">Description <span>(optional)</span></label>
                <textarea class="add-task-form__control" id="routine-description" name="description" rows="2" maxlength="500"></textarea>
            </div>
            <?php
            $categorySelectId = 'routine-category';
            $categorySelectName = 'category';
            $categorySelectValue = '';
            include __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'category-select.php';
            ?>
            <div class="add-task-form__field">
                <label for="routine-subcategory">Subcategory <span>(optional)</span></label>
                <select class="add-task-form__control" id="routine-subcategory" name="subcategory_id" disabled><option value="">No subcategory</option></select>
            </div>
            <div class="add-task-form__field">
                <label for="routine-priority">Priority</label>
                <select class="add-task-form__control" id="routine-priority" name="priority" required>
                    <option value="low">Low</option>
                    <option value="medium" selected>Medium</option>
                    <option value="high">High</option>
                </select>
            </div>
            <div class="add-task-form__field">
                <label for="routine-frequency">Frequency</label>
                <select class="add-task-form__control" id="routine-frequency" name="frequency" required>
                    <option value="daily">Daily</option>
                    <option value="weekly">Weekly</option>
                    <option value="monthly">Monthly</option>
                    <option value="custom">Custom interval</option>
                </select>
            </div>
            <div class="add-task-form__field">
                <label for="routine-start-date">Start date</label>
                <input class="add-task-form__control" id="routine-start-date" name="startDate" type="date" required>
            </div>

            <fieldset class="routine-conditional routine-weekday-field routine-form__wide" data-frequency-field="weekly" hidden>
                <legend>Repeat on</legend>
                <div class="routine-weekdays">
                    <?php foreach ($weekdays as $dayNumber => $dayName): ?>
                        <label><input type="checkbox" name="weekdays" value="<?= e($dayNumber) ?>"><span><?= e(substr($dayName, 0, 3)) ?></span></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>

            <div class="add-task-form__field routine-conditional" data-frequency-field="monthly" hidden>
                <label for="routine-month-day">Day of month</label>
                <select class="add-task-form__control" id="routine-month-day" name="monthDay" required data-required-when-visible>
                    <?php for ($dayNumber = 1; $dayNumber <= 31; $dayNumber++): ?>
                        <?php
                        $daySuffix = match (true) {
                            $dayNumber % 100 >= 11 && $dayNumber % 100 <= 13 => 'th',
                            $dayNumber % 10 === 1 => 'st',
                            $dayNumber % 10 === 2 => 'nd',
                            $dayNumber % 10 === 3 => 'rd',
                            default => 'th',
                        };
                        ?>
                        <option value="<?= e($dayNumber) ?>"><?= e($dayNumber . $daySuffix) ?></option>
                    <?php endfor; ?>
                </select>
            </div>

            <div class="routine-conditional routine-interval" data-frequency-field="custom" hidden>
                <div class="add-task-form__field">
                    <label for="routine-interval-count">Repeat every</label>
                    <input class="add-task-form__control" id="routine-interval-count" name="intervalCount" type="number" min="1" max="999" step="1" value="1" inputmode="numeric" required data-required-when-visible>
                </div>
                <div class="add-task-form__field">
                    <label for="routine-interval-unit">Interval unit</label>
                    <select class="add-task-form__control" id="routine-interval-unit" name="intervalUnit">
                        <option value="days">Days</option>
                        <option value="weeks">Weeks</option>
                        <option value="months">Months</option>
                    </select>
                </div>
            </div>

            <div class="add-task-form__field">
                <label for="routine-due-time">Due time <span>(optional)</span></label>
                <input class="add-task-form__control" id="routine-due-time" name="dueTime" type="time">
            </div>
            <div class="add-task-form__field">
                <label for="routine-end-condition">End condition</label>
                <select class="add-task-form__control" id="routine-end-condition" name="endCondition" required>
                    <option value="never">Never</option>
                    <option value="on_date">On a date</option>
                    <option value="after_occurrences">After a number of occurrences</option>
                </select>
            </div>
            <div class="add-task-form__field routine-conditional" data-end-field="on_date" hidden>
                <label for="routine-end-date">End date</label>
                <input class="add-task-form__control" id="routine-end-date" name="endDate" type="date">
            </div>
            <div class="add-task-form__field routine-conditional" data-end-field="after_occurrences" hidden>
                <label for="routine-occurrence-count">Number of occurrences</label>
                <input class="add-task-form__control" id="routine-occurrence-count" name="occurrenceCount" type="number" min="1" max="9999" step="1" inputmode="numeric">
            </div>

            <fieldset class="loyalty-fields routine-loyalty routine-form__wide">
                <legend>Loyalty Points</legend>
                <p class="loyalty-fields__note">Values describe each generated occurrence only; no points are awarded or deducted here.</p>
                <div class="loyalty-fields__grid">
                    <div class="add-task-form__field">
                        <label for="routine-reward">Completion reward (LP)</label>
                        <input class="add-task-form__control routine-reward-input" id="routine-reward" name="completionReward" type="number" min="0" max="1000000" step="1" value="0" inputmode="numeric" required>
                    </div>
                    <div class="add-task-form__field">
                        <label for="routine-penalty">Failure penalty (LP)</label>
                        <input class="add-task-form__control routine-penalty-input" id="routine-penalty" name="failurePenalty" type="number" min="0" max="1000000" step="1" value="0" inputmode="numeric" required>
                    </div>
                </div>
            </fieldset>

            <label class="routine-active-control routine-form__wide">
                <input type="checkbox" name="active" checked>
                <span>Active</span>
            </label>

            <div class="routine-summary routine-form__wide" aria-live="polite">
                <strong>Recurrence summary</strong>
                <p data-recurrence-summary></p>
            </div>
            <div class="add-task-form__actions routine-form__wide">
                <button class="button button--primary" type="submit" data-save-routine>Add routine</button>
            </div>
        </form>
    </dialog>

    <?php foreach ($recurringIconNames as $iconName): ?>
        <template data-routine-icon="<?= e($iconName) ?>"><?= svg_icon($iconName) ?></template>
    <?php endforeach; ?>
    <script type="application/json" id="routine-subcategory-data"><?= json_encode(['categories'=>$demoCategories,'subcategories'=>$routineSubcategories],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
    <script type="application/json" id="routine-preview-data"><?= json_encode($recurringTasks, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
</body>
</html>
