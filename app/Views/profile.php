<?php
$pageTitle='Profile - MeroTask';
$pageStyles=['css/settings.css'];
$pageScripts=['js/action-loading.js','js/profile.js'];
$tokens=$_SESSION['_merotask_tokens'];
try {$account=$supabaseClient->request('GET','/auth/v1/user',accessToken:$tokens->accessToken())->data;} catch(Throwable){http_response_code(503);echo 'Unable to load profile.';return;}
$created=new DateTimeImmutable($account['created_at']);
?>
<!doctype html><html lang="en">
<?php include __DIR__.'/partials/document-head.php'; ?>
<body><?php include __DIR__.'/partials/top-navigation.php'; ?>
<main class="page-shell" id="main-content"><h1 class="page-title">Profile</h1>
<section class="settings-panel"><form id="profile-form" class="settings-form">
<div class="settings-fields"><div class="add-task-form__field"><label for="full-name">Full name</label><input class="add-task-form__control" id="full-name" name="full_name" required maxlength="80" autocomplete="name" value="<?= e($currentUser->displayName) ?>"></div>
<div class="add-task-form__field"><label for="profile-email">Email</label><input class="add-task-form__control" id="profile-email" readonly value="<?= e($account['email']) ?>"></div></div>
<p>Account created: <?= e($created->setTimezone(new DateTimeZone($userTimezone))->format('j M Y')) ?></p>
<p id="profile-error" role="alert"></p><div class="settings-form-footer"><button class="button button--primary" type="submit">Save Changes</button></div></form></section>
<section class="settings-panel"><h2>Password</h2><form id="password-form" class="settings-form"><div class="settings-fields"><?php foreach (["current_password"=>"Current password","new_password"=>"New password","confirmation"=>"Confirm new password"] as $key=>$label): ?><div class="add-task-form__field"><label for="<?= e($key) ?>"><?= e($label) ?></label><input class="add-task-form__control" id="<?= e($key) ?>" name="<?= e($key) ?>" type="password" required maxlength="1024" autocomplete="<?= $key === "current_password" ? "current-password" : "new-password" ?>"></div><?php endforeach; ?></div><button class="button button--primary" type="submit">Change Password</button></form></section>
</main><?php include __DIR__.'/partials/app-footer.php'; ?></body></html>
