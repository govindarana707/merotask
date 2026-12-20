<?php
$pageTitle = 'Settings - MeroTask';
$pageStyles = ['css/category-select.css', 'css/settings.css'];
$pageScripts = ['js/category-select.js', 'js/settings.js', 'js/action-loading.js', 'vendor/sweetalert2/11.26.27/dist/sweetalert2.all.min.js', 'js/confirmation-dialog.js', 'js/break-mode.js'];
$pageStyles = array_merge($pageStyles,['css/action-loading.css','vendor/sweetalert2/11.26.27/dist/sweetalert2.min.css']);
$breakModeEnabled=!empty($applicationDataEnabled)&&!empty($features['break_mode']);
$breakSnapshot=['periods'=>[],'server_now'=>gmdate(DATE_ATOM)];
$breakError=$breakModeEnabled?'':'Break Mode is not ready to activate yet.';
if($breakModeEnabled){
    require_once dirname(__DIR__).'/Support/BreakPeriods.php';
    try{$breakSnapshot=(new \MeroTask\Support\BreakPeriods($supabaseClient,$currentUser))->snapshot();}
    catch(Throwable){$breakModeEnabled=false;$breakError='Unable to load Break Mode. Reload and try again.';}
}
$sections = [
    'profile' => ['Profile', 'user', 'Manage your display name, email and profile photo preview.'],
    'general' => ['General', 'settings', 'Choose your preferred date and calendar settings.'],
    'break-mode' => ['Break Mode', 'pause', 'Temporarily suspend recurring habits and keep your break history.'],
    'tasks' => ['Task Preferences', 'tasks', 'Choose defaults for new tasks.'],
    'loyalty' => ['Loyalty Points', 'coins', 'Set suggested reward and penalty values for new tasks.'],
    'notifications' => ['Notifications', 'clock', 'Choose which reminders you would like to receive.'],
    'appearance' => ['Appearance', 'layers', 'Choose your preferred theme and display density.'],
    'security' => ['Security', 'profile', 'Manage password changes when authentication is available.'],
    'backup' => ['Data & Backup', 'download', 'Export, back up and restore your application data.'],
    'about' => ['About', 'info', 'Application information and dedication.'],
];
$selectField = static function (string $id, string $label, array $options, string $selected): void { ?>
    <div class="add-task-form__field"><label for="<?= e($id) ?>"><?= e($label) ?></label><select class="add-task-form__control" id="<?= e($id) ?>" name="<?= e($id) ?>" required><?php foreach ($options as $value => $text): ?><option value="<?= e($value) ?>"<?= $value === $selected ? ' selected' : '' ?>><?= e($text) ?></option><?php endforeach; ?></select></div>
<?php };
?>
<!doctype html>
<html lang="en">
<?php include __DIR__ . '/partials/document-head.php'; ?>
<body>
<?php include __DIR__ . '/partials/top-navigation.php'; ?>
<main class="page-shell settings-page" id="main-content">
    <header class="settings-heading"><h1 class="page-title">Settings</h1><p>Manage your MeroTask preferences.</p></header>
    <p class="settings-notice" role="note"><?= svg_icon('info') ?><span>Preference sections are previews. Break Mode has its own availability and save controls below.</span></p>
    <div class="settings-layout">
        <nav class="settings-navigation" aria-label="Settings sections">
            <?php foreach ($sections as $key => [$label, $icon, $description]): ?>
                <button type="button" data-settings-section="<?= e($key) ?>" aria-pressed="<?= $key === 'profile' ? 'true' : 'false' ?>" aria-controls="settings-<?= e($key) ?>"><?= svg_icon($icon) ?><span><?= e($label) ?></span><span class="settings-dirty-dot" data-dirty-dot hidden aria-label="Unsaved changes"></span></button>
            <?php endforeach; ?>
        </nav>
        <div class="settings-content">
            <?php foreach ($sections as $key => [$label, $icon, $description]): ?>
            <section class="settings-panel" id="settings-<?= e($key) ?>" aria-labelledby="settings-title-<?= e($key) ?>"<?= $key !== 'profile' ? ' hidden' : '' ?>>
                <header class="settings-panel-heading"><div><h2 id="settings-title-<?= e($key) ?>" tabindex="-1"><?= e($label) ?></h2><p><?= e($description) ?></p></div><span class="settings-dirty" data-dirty-label hidden>Unsaved changes</span></header>
                <?php if ($key === 'break-mode'): ?>
                    <?php include __DIR__.'/partials/break-mode.php'; ?>
                <?php elseif (!in_array($key, ['security', 'backup', 'about'], true)): ?>
                <form class="settings-form" method="dialog" data-settings-form="<?= e($key) ?>">
                    <?php switch ($key): case 'profile': ?>
                    <div class="settings-photo"><span class="profile-trigger__avatar settings-avatar" id="settings-avatar"><span id="settings-initial">G</span><img id="settings-photo-preview" alt="Selected profile photo preview" hidden></span><div class="settings-photo-fields"><label for="settings-photo">Profile photo preview</label><input class="add-task-form__control" id="settings-photo" type="file" accept="image/jpeg,image/png,image/webp"><button class="button button--neutral" type="button" id="settings-remove-photo" hidden>Remove preview</button><small>JPG, PNG or WebP, up to 2 MB. Local preview only; no upload.</small><p id="settings-photo-error" class="settings-error" role="alert" hidden></p></div></div>
                    <div class="settings-fields">
                        <div class="add-task-form__field"><label for="settings-name">Full name</label><input class="add-task-form__control" id="settings-name" name="name" value="Govinda" required maxlength="80" autocomplete="off"></div>
                        <div class="add-task-form__field"><label for="settings-email">Email address</label><input class="add-task-form__control" id="settings-email" name="email" type="email" value="govinda@example.com" required maxlength="254" autocomplete="off"><small>Sample email address.</small></div>
                    </div>
                    <?php break; case 'general': ?>
                    <div class="settings-fields">
                        <?php $selectField('timezone', 'Timezone', ['Asia/Kathmandu'=>'Asia/Kathmandu (UTC+05:45)', 'UTC'=>'UTC', 'Asia/Kolkata'=>'Asia/Kolkata (UTC+05:30)'], 'Asia/Kathmandu'); ?>
                        <?php $selectField('date_format', 'Date format', ['d M Y'=>'13 Dec 2026', 'Y-m-d'=>'2026-12-13', 'm/d/Y'=>'12/13/2026'], 'd M Y'); ?>
                        <?php $selectField('week_start', 'Week starts on', ['monday'=>'Monday', 'sunday'=>'Sunday'], 'monday'); ?>
                    </div><p class="settings-hint">Choices are illustrative preferences. Application timestamps still use the existing UTC and Kathmandu rules.</p>
                    <?php break; case 'tasks': ?>
                    <div class="settings-fields">
                        <?php $categorySelectId = 'settings-category'; $categorySelectName = 'default_category'; $categorySelectValue = 'Personal'; include __DIR__ . '/partials/category-select.php'; ?>
                        <?php $selectField('default_priority', 'Default priority', ['low'=>'Low','medium'=>'Medium','high'=>'High'], 'medium'); ?>
                    </div><p class="settings-hint">Preview defaults do not change any task on another page.</p>
                    <?php break; case 'loyalty': ?>
                    <div class="settings-fields">
                        <?php foreach (['reward'=>'Default completion reward (LP)', 'penalty'=>'Default failure penalty (LP)'] as $field => $text): ?><div class="add-task-form__field"><label for="settings-<?= e($field) ?>"><?= e($text) ?></label><input class="add-task-form__control" id="settings-<?= e($field) ?>" name="<?= e($field) ?>" type="number" min="0" max="1000000" step="1" value="0" required></div><?php endforeach; ?>
                    </div><p class="settings-hint">No points are earned, deducted or transferred by these preferences.</p>
                    <?php break; case 'notifications': ?>
                    <label class="settings-toggle"><span><strong>Task reminders</strong><small>Remind me before a task is due.</small></span><input type="checkbox" name="reminders" checked></label>
                    <label class="settings-toggle"><span><strong>Overdue alerts</strong><small>Notify me when a task misses its deadline.</small></span><input type="checkbox" name="overdue_alerts" checked></label>
                    <p class="settings-hint">No notifications are scheduled or sent.</p>
                    <?php break; case 'appearance': ?>
                    <div class="settings-fields">
                        <?php $selectField('theme', 'Theme', ['light'=>'Light','dark'=>'Dark','system'=>'System'], 'light'); ?>
                        <?php $selectField('density', 'Display density', ['compact'=>'Compact','comfortable'=>'Comfortable'], 'compact'); ?>
                    </div><p class="settings-hint">Display preferences are temporary; application-wide theming is not connected.</p>
                    <?php break; endswitch; ?>
                    <div class="settings-form-footer"><p class="settings-feedback" data-feedback role="status"></p><button class="button button--neutral" type="button" data-discard disabled>Discard</button><button class="button button--primary" type="submit" disabled>Save Changes</button></div>
                </form>
                <?php elseif ($key === 'security'): ?>
                    <div class="settings-unavailable"><?= svg_icon('info') ?><span>Authentication is not connected. Password changes are unavailable. Do not enter a real password.</span></div>
                    <div class="settings-fields settings-disabled-fields"><?php foreach (['current'=>'Current password','new'=>'New password','confirm'=>'Confirm new password'] as $field=>$text): ?><div class="add-task-form__field"><label for="password-<?= e($field) ?>"><?= e($text) ?></label><input class="add-task-form__control" id="password-<?= e($field) ?>" type="password" disabled autocomplete="off"></div><?php endforeach; ?></div>
                    <div class="settings-form-footer"><button class="button button--neutral" type="button" disabled>Change Password</button></div>
                <?php elseif ($key === 'backup'): ?>
                    <div class="settings-unavailable"><?= svg_icon('info') ?><span>Data storage is not connected. Export, backup and restore are unavailable.</span></div>
                    <?php foreach (['Export data'=>'Download your tasks and preferences.', 'Create backup'=>'Create a complete backup of application data.', 'Restore backup'=>'Restore data from a compatible backup file.'] as $action=>$detail): ?><div class="settings-operation"><div><strong><?= e($action) ?></strong><small><?= e($detail) ?></small></div><button class="button button--neutral" type="button" disabled><?= e($action) ?></button></div><?php endforeach; ?>
                <?php else: ?>
                    <div class="settings-about"><img src="<?= e(asset_url('images/logo-icon.png')) ?>" alt="" width="40" height="40"><div><strong>MeroTask</strong><p>Personal task and productivity manager</p></div></div>
                    <dl class="settings-facts"><div><dt>Application version</dt><dd>Not assigned (UI preview)</dd></div><div><dt>Developer</dt><dd>Govinda Rana</dd></div></dl>
                    <p class="settings-dedication"><?= svg_icon('heart', 'icon app-footer__heart') ?>Designed with purpose, developed in remembrance of Sani.</p>
                <?php endif; ?>
            </section>
            <?php endforeach; ?>
        </div>
    </div>
    <noscript><p>Enable JavaScript to navigate and edit the settings preview.</p></noscript>
</main>
<?php include __DIR__ . '/partials/app-footer.php'; ?>
</body>
</html>
