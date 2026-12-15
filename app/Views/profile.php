<?php
$pageTitle = 'My Profile - MeroTask';
$activeNav = 'profile';
$pageStyles = ['css/settings.css', 'css/profile.css'];
$pageScripts = ['js/action-loading.js', 'js/profile.js'];
$tokens = $_SESSION['_merotask_tokens'];
try {$account = $supabaseClient->request('GET', '/auth/v1/user', accessToken: $tokens->accessToken())->data;} catch (Throwable) {http_response_code(503);echo 'Unable to load profile.';return;}
$created = new DateTimeImmutable($account['created_at']);
?>
<!doctype html>
<html lang="en">
<?php include __DIR__.'/partials/document-head.php'; ?>
<body>
<?php include __DIR__.'/partials/top-navigation.php'; ?>
<main class="page-shell profile-page" id="main-content">
    <header class="settings-heading"><h1 class="page-title">My Profile</h1><p>Manage your personal information and account security.</p></header>
    <section class="profile-summary" aria-label="Profile summary">
        <span class="profile-trigger__avatar settings-avatar" id="profile-summary-avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($currentUser->displayName, 0, 1))) ?></span>
        <div><h2 id="profile-summary-name"><?= e($currentUser->displayName) ?></h2><p>Member since <?= e($created->setTimezone(new DateTimeZone($userTimezone))->format('j M Y')) ?></p></div>
    </section>
    <section class="settings-panel" aria-labelledby="personal-information-title">
        <header class="settings-panel-heading"><h2 id="personal-information-title">Personal Information</h2></header>
        <form id="profile-form" class="settings-form">
            <div class="settings-fields">
                <div class="add-task-form__field"><label for="full-name">Full name</label><input class="add-task-form__control" id="full-name" name="full_name" required maxlength="80" autocomplete="name" value="<?= e($currentUser->displayName) ?>"></div>
                <div class="add-task-form__field"><label for="profile-email">Email address</label><div class="profile-readonly-field"><?= svg_icon('lock') ?><input class="add-task-form__control" id="profile-email" type="email" readonly value="<?= e($account['email']) ?>"></div></div>
            </div>
            <p id="profile-error" class="settings-error" role="alert"></p>
            <div class="settings-form-footer"><button class="button button--primary" type="submit">Save Changes</button></div>
        </form>
    </section>
    <section class="settings-panel profile-security" aria-labelledby="account-security-title">
        <div><h2 id="account-security-title">Account Security</h2><p>Keep your account secure with a strong password.</p></div>
        <button class="button button--neutral" type="button" id="open-password-dialog">Change Password</button>
    </section>
</main>
<dialog class="task-dialog profile-password-dialog" id="password-dialog" aria-labelledby="password-dialog-title" aria-describedby="password-dialog-description">
    <header class="task-dialog__header"><h2 class="task-dialog__title" id="password-dialog-title">Change Password</h2><button class="button button--neutral" type="button" data-password-close aria-label="Close password dialog">Close</button></header>
    <div class="task-dialog__body">
        <p id="password-dialog-description">Enter your current password to choose a new one.</p>
        <form id="password-form" class="settings-form">
            <?php foreach (["current_password"=>"Current password", "new_password"=>"New password", "confirmation"=>"Confirm new password"] as $key=>$label): ?>
            <div class="add-task-form__field"><label for="<?= e($key) ?>"><?= e($label) ?></label><div class="profile-password-field"><input class="add-task-form__control" id="<?= e($key) ?>" name="<?= e($key) ?>" type="password" required maxlength="1024" autocomplete="<?= $key === 'current_password' ? 'current-password' : 'new-password' ?>"><button class="profile-password-toggle" type="button" data-password-toggle aria-controls="<?= e($key) ?>" aria-label="Show <?= e(strtolower($label)) ?>" aria-pressed="false"><?= svg_icon('eye') ?></button></div></div>
            <?php endforeach; ?>
            <div class="settings-form-footer"><button class="button button--neutral" type="button" data-password-close>Cancel</button><button class="button button--primary" type="submit">Change Password</button></div>
        </form>
    </div>
</dialog>
<?php include __DIR__.'/partials/app-footer.php'; ?>
</body>
</html>
