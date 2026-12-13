<?php

$pageTitle = 'Recurring Tasks · MeroTask';
$pageScripts = ['js/recurring-tasks.js'];
$categories = ['Work', 'Personal Growth', 'Health & Fitness', 'Household', 'Other'];
$weekdays = [
    1 => 'Monday',
    2 => 'Tuesday',
    3 => 'Wednesday',
    4 => 'Thursday',
    5 => 'Friday',
    6 => 'Saturday',
    7 => 'Sunday',
];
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
                <p class="recurring-heading__description">Manage routines that create separate task occurrences.</p>
            </div>
            <button class="button button--primary" type="button" data-open-routine-dialog>
                <?= svg_icon('plus') ?><span>Add Recurring Task</span>
            </button>
        </section>

        <p class="recurring-data-note" role="note">Preview data only. Changes are temporary and will reset when you leave or reload this page. No tasks or Loyalty Points are saved.</p>

        <section class="recurring-summary" aria-label="Routine totals">
            <div><span>Total routines</span><strong data-total-routines><?= e(count($recurringTasks)) ?></strong></div>
            <div><span>Active</span><strong class="recurring-status__active" data-active-routines><?= e($activeRoutineCount) ?></strong></div>
            <div><span>Paused</span><strong class="recurring-status__paused" data-paused-routines><?= e($pausedRoutineCount) ?></strong></div>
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
                    <input type="search" placeholder="Search task name or category" autocomplete="off" data-routine-search>
                </label>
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
                <?php foreach (['all' => 'All', 'daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'custom' => 'Custom'] as $frequency => $label): ?>
                    <button class="recurring-frequency-filter<?= $frequency === 'all' ? ' is-active' : '' ?>" type="button" data-frequency-filter="<?= e($frequency) ?>" aria-pressed="<?= $frequency === 'all' ? 'true' : 'false' ?>"><?= e($label) ?></button>
                <?php endforeach; ?>
            </div>

            <div class="recurring-list" data-routine-list aria-live="polite" aria-relevant="additions removals text"></div>
            <p class="recurring-empty" data-routine-empty hidden>No recurring tasks yet. Add a routine to preview it here.</p>
            <p class="recurring-empty" data-filter-empty hidden>No routines match the selected search and filters.</p>
            <noscript><p class="recurring-empty">Enable JavaScript to interact with this preview-only page.</p></noscript>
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

            <div class="add-task-form__field routine-form__wide">
                <label for="routine-name">Task name</label>
                <input class="add-task-form__control" id="routine-name" name="name" type="text" maxlength="120" required>
            </div>
            <div class="add-task-form__field routine-form__wide">
                <label for="routine-description">Description <span>(optional)</span></label>
                <textarea class="add-task-form__control" id="routine-description" name="description" rows="2" maxlength="500"></textarea>
            </div>
            <div class="add-task-form__field">
                <label for="routine-category">Category</label>
                <select class="add-task-form__control" id="routine-category" name="category" required>
                    <?php foreach ($categories as $category): ?>
                        <option value="<?= e($category) ?>"><?= e($category) ?></option>
                    <?php endforeach; ?>
                </select>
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
                <legend>Loyalty Points preview</legend>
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
                <button class="button button--primary" type="submit" data-save-routine>Add preview routine</button>
            </div>
        </form>
    </dialog>

    <p class="recurring-notice" role="status" aria-live="polite" data-routine-notice hidden></p>
    <script type="application/json" id="routine-preview-data"><?= json_encode($recurringTasks, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
</body>
</html>
