<?php
$pageTitle = ($isRegister ? 'Register' : 'Log in') . ' | MeroTask';
$pageStyles = ['css/landing.css', 'css/auth.css'];
$pageScripts = ['js/auth.js'];
if (!$isRegister) {
    $pageStyles[] = 'css/toast-notifications.css';
    array_unshift($pageScripts, 'js/toast-notifications.js');
}
$fields = $isRegister
    ? [['full-name', 'Full name', 'text', 'user', 'Enter your full name'], ['email', 'Email address', 'email', 'mail', 'Enter your email'], ['password', 'Password', 'password', 'lock', 'Create a password'], ['confirm-password', 'Confirm password', 'password', 'lock', 'Confirm your password']]
    : [['email', 'Email address', 'email', 'mail', 'Enter your email'], ['password', 'Password', 'password', 'lock', 'Enter your password']];
?>
<!doctype html>
<html lang="en">
<?php include __DIR__ . '/partials/document-head.php'; ?>
<body class="auth-page">
    <a class="skip-link" href="#main-content">Skip to content</a>
    <?php include __DIR__ . '/partials/public-header.php'; ?>
    <main id="main-content" class="auth-main">
        <div class="auth-card">
            <aside class="auth-brand">
                <img class="auth-brand-logo" src="<?= e(asset_url('images/logo-icon.png')) ?>" alt="" width="132" height="132">
                <h2>Discipline today.<br><span>Better tomorrow.</span></h2>
                <p>Stay consistent, complete your tasks<br class="auth-desktop-break"> and reward yourself for every step forward.</p>
                <ul>
                    <?php foreach ([['check', 'Plan with purpose'], ['target', 'Stay accountable'], ['gift', 'Reward your progress']] as [$icon, $label]): ?>
                        <li><span><?= svg_icon($icon) ?></span><?= e($label) ?></li>
                    <?php endforeach; ?>
                </ul>
            </aside>
            <section class="auth-content" aria-labelledby="auth-title">
                <nav class="auth-switch" aria-label="Account access">
                    <?php foreach ([['login', 'login', 'Log In'], ['register', 'user-plus', 'Register']] as [$route, $icon, $label]): ?>
                        <a href="<?= e(app_url('index.php?page=' . $route)) ?>" <?= ($isRegister === ($route === 'register')) ? 'aria-current="page"' : '' ?>><?= svg_icon($icon) ?><?= e($label) ?></a>
                    <?php endforeach; ?>
                </nav>
                <h1 id="auth-title"><?= $isRegister ? 'Create your account' : 'Welcome back' ?></h1>
                <p class="auth-subtitle"><?= $isRegister ? 'Start building better habits with MeroTask.' : 'Log in to your MeroTask account.' ?></p>
                <form id="auth-form" novalidate autocomplete="off" data-mode="<?= $isRegister ? 'register' : 'login' ?>">
                    <fieldset disabled>
                        <?php foreach ($fields as [$id, $label, $type, $icon, $placeholder]): ?>
                            <div class="auth-field">
                                <label for="<?= e($id) ?>"><?= e($label) ?></label>
                                <div class="auth-control">
                                    <?= svg_icon($icon) ?>
                                    <input id="<?= e($id) ?>" type="<?= e($type) ?>" placeholder="<?= e($placeholder) ?>" required aria-describedby="<?= e($id) ?>-error<?= $isRegister && $id === 'password' ? ' password-strength' : '' ?>" autocomplete="off">
                                    <?php if ($type === 'password'): ?>
                                        <button class="auth-toggle" type="button" aria-label="Show <?= e(strtolower($label)) ?>" aria-controls="<?= e($id) ?>" aria-pressed="false" data-password-toggle><?= svg_icon('eye-off', 'icon auth-eye-hidden') ?><?= svg_icon('eye', 'icon auth-eye-visible') ?></button>
                                    <?php endif; ?>
                                </div>
                                <span class="auth-error" id="<?= e($id) ?>-error" aria-live="polite" hidden></span>
                                <?php if ($isRegister && $id === 'password'): ?>
                                    <div class="auth-strength" id="password-strength"><meter min="0" max="4" value="0" aria-label="Password strength"></meter><span aria-live="polite">Use at least 8 characters.</span></div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!$isRegister): ?>
                            <div class="auth-options"><label><input type="checkbox"> Remember me</label><button type="button" class="auth-link" id="forgot-password">Forgot password?</button></div>
                        <?php endif; ?>
                        <button type="submit" class="button button--primary auth-submit"><?= svg_icon($isRegister ? 'user-plus' : 'login') ?><?= $isRegister ? 'Register' : 'Log in' ?></button>
                    </fieldset>
                </form>
                <noscript><p>JavaScript is required for this UI preview. No account actions are available.</p></noscript>
                <p class="auth-feedback" id="auth-feedback" role="status" hidden></p>
                <?php if (!$isRegister && is_array($authFlashNotification ?? null)): ?>
                    <div hidden data-auth-toast-flash data-message="<?= e($authFlashNotification['message']) ?>" data-type="<?= e($authFlashNotification['type']) ?>"></div>
                <?php endif; ?>
                <div class="auth-divider"><span>or</span></div>
                <p class="auth-alternate"><?= $isRegister ? 'Already have an account?' : 'Don’t have an account?' ?> <a href="<?= e(app_url('index.php?page=' . ($isRegister ? 'login' : 'register'))) ?>"><?= $isRegister ? 'Log in' : 'Register now' ?></a></p>
            </section>
        </div>
    </main>
    <?php include __DIR__ . '/partials/app-footer.php'; ?>
</body>
</html>
