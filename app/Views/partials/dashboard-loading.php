<div id="dashboard-data" aria-busy="true">
    <section class="overview-grid" aria-label="Today's progress and summary" aria-live="polite">
        <article class="progress-card">
            <h2 class="overview-title">Today's Progress</h2>
            <div class="async-component-loading" role="status" aria-live="polite">
                <span class="async-component-indicator" aria-hidden="true"></span>
                <span>Loading today's task summary…</span>
            </div>
        </article>
        <?php foreach ([
            ['key'=>'pending','label'=>'Pending','icon'=>'clock'],
            ['key'=>'overdue','label'=>'Overdue','icon'=>'warning'],
            ['key'=>'completed','label'=>'Completed','icon'=>'check-circle'],
        ] as $loadingCard): ?>
            <article class="summary-card summary-card--<?= e($loadingCard['key']) ?>" aria-label="<?= e($loadingCard['label']) ?> count loading">
                <div class="summary-card__heading">
                    <span class="summary-card__icon"><?= svg_icon($loadingCard['icon']) ?></span>
                    <h2 class="summary-card__label"><?= e($loadingCard['label']) ?></h2>
                </div>
                <p class="summary-card__value" aria-hidden="true">—</p>
            </article>
        <?php endforeach; ?>
    </section>

    <div class="dashboard-grid">
        <section class="task-panel" aria-labelledby="today-heading">
            <header class="task-panel__heading">
                <h2 class="section-title" id="today-heading">
                    <?= svg_icon('calendar') ?>
                    <span>Today's Tasks <span class="section-count" aria-label="count loading">(—)</span></span>
                </h2>
                <button class="button button--primary add-task-button" type="button" disabled aria-busy="true">
                    <?= svg_icon('plus') ?><span>Add Task</span>
                </button>
            </header>
            <div class="async-component-loading" role="status" aria-live="polite">
                <span class="async-component-indicator" aria-hidden="true"></span>
                <span>Loading your tasks…</span>
            </div>
        </section>

        <div class="secondary-sections" aria-live="polite">
            <?php foreach ([['overdue','Overdue Tasks','warning'],['upcoming','Upcoming Tasks','calendar']] as [$key,$label,$icon]): ?>
                <section class="section-panel section-panel--<?= e($key) ?>">
                    <header class="section-panel__header section-panel__header--<?= e($key) ?>">
                        <h2 class="section-title"><?= svg_icon($icon) ?>
                            <span><?= e($label) ?> <span class="section-count" aria-label="count loading">(—)</span></span>
                        </h2>
                    </header>
                    <div class="async-component-loading" role="status" aria-live="polite">
                        <span class="async-component-indicator" aria-hidden="true"></span>
                        <span>Loading tasks…</span>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
    </div>
</div>
