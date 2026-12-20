<div id="break-mode" data-enabled="<?= $breakModeEnabled?'true':'false' ?>" data-timezone="<?= e($userTimezone) ?>">
    <?php if($breakError!==''): ?><p class="settings-unavailable" role="status"><?= e($breakError) ?></p><?php endif; ?>
    <p class="settings-unavailable" id="break-status" role="status">Loading break status…</p>
    <p class="settings-hint">Breaks cover recurring-habit dates in <?= e($userTimezone) ?>. Deadlines missed before a break still incur penalties. Normal tasks are unaffected. Resuming mid-day restarts from the next eligible scheduled date.</p>
    <form id="break-form" class="settings-form">
        <div class="settings-fields">
            <div class="add-task-form__field"><label for="break-mode-start">Start</label><select class="add-task-form__control" id="break-mode-start" name="mode"<?= !$breakModeEnabled?' disabled':'' ?>><option value="immediate">Immediately</option><option value="scheduled">On a future date</option></select></div>
            <div class="add-task-form__field" id="break-start-field" hidden><label for="break-start">Start date</label><input class="add-task-form__control" id="break-start" name="start_date" type="date" disabled></div>
            <div class="add-task-form__field"><label for="break-resume">Resume date <span>(midnight)</span></label><input class="add-task-form__control" id="break-resume" name="resume_date" type="date" disabled></div>
        </div>
        <label class="settings-toggle"><span>Continue until I resume manually</span><input type="checkbox" id="break-indefinite" checked<?= !$breakModeEnabled?' disabled':'' ?>></label>
        <div class="add-task-form__field"><label for="break-reason">Reason <span>(optional)</span></label><textarea class="add-task-form__control" id="break-reason" name="reason" rows="2" maxlength="300"<?= !$breakModeEnabled?' disabled':'' ?>></textarea></div>
        <p id="break-error" class="settings-error" role="alert" hidden></p>
        <div class="settings-form-footer"><button class="button button--primary" type="submit" disabled>Start Break</button></div>
    </form>
    <h3 class="break-history-title">Break history</h3>
    <div id="break-history" aria-live="polite"></div>
    <script type="application/json" id="break-seed"><?= json_encode($breakSnapshot,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
</div>
