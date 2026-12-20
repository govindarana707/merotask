<div id="break-mode" data-enabled="<?= $breakModeEnabled?'true':'false' ?>" data-timezone="<?= e($userTimezone) ?>">
    <?php if($breakError!==''): ?><p class="settings-unavailable" role="status"><?= e($breakError) ?></p><?php endif; ?>
    <p class="settings-unavailable" id="break-status" role="status">Loading break status…</p>
    <p class="settings-hint">Take a break from recurring habits. Earlier missed deadlines still incur penalties; normal tasks continue as usual. Dates use <?= e($userTimezone) ?>.</p>
    <section class="break-active-summary" id="break-active-summary" aria-label="Active break" hidden>
        <strong>Break Mode is active</strong>
        <p class="break-reason" id="break-active-reason"></p>
        <dl class="break-history-dates"><div><dt>Start</dt><dd id="break-active-start"></dd></div><div><dt>Scheduled resume</dt><dd id="break-active-resume"></dd></div></dl>
        <button class="button button--primary" type="button" id="break-active-button" data-resume-break data-break-state="Active" disabled>Resume System</button>
    </section>
    <p id="break-error" class="settings-error" role="alert" hidden></p>
    <form id="break-form" class="settings-form" hidden>
        <div class="settings-fields">
            <div class="add-task-form__field"><label for="break-mode-start">Start</label><select class="add-task-form__control" id="break-mode-start" name="mode"<?= !$breakModeEnabled?' disabled':'' ?>><option value="immediate">Immediately</option><option value="scheduled">On a future date</option></select></div>
            <div class="add-task-form__field" id="break-start-field" hidden><label for="break-start">Start date</label><input class="add-task-form__control" id="break-start" name="start_date" type="date" disabled></div>
            <div class="add-task-form__field"><label for="break-resume">Resume date <span>(midnight)</span></label><input class="add-task-form__control" id="break-resume" name="resume_date" type="date" disabled></div>
        </div>
        <label class="settings-toggle"><span>Continue until I resume manually</span><input type="checkbox" id="break-indefinite" checked<?= !$breakModeEnabled?' disabled':'' ?>></label>
        <div class="add-task-form__field"><label for="break-reason">Reason <span>(optional)</span></label><textarea class="add-task-form__control" id="break-reason" name="reason" rows="2" maxlength="300"<?= !$breakModeEnabled?' disabled':'' ?>></textarea></div>
        <div class="settings-form-footer"><button class="button button--primary" type="submit" disabled>Start Break</button></div>
    </form>
    <h3 class="break-history-title">Break history</h3>
    <div id="break-history" aria-live="polite"></div>
    <script type="application/json" id="break-seed"><?= json_encode($breakSnapshot,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) ?></script>
</div>
