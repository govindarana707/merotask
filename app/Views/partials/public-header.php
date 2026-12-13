<header class="landing-header">
    <div class="landing-container landing-header-inner">
        <a class="wordmark" href="<?= e(app_url()) ?>" aria-label="MeroTask home"><img class="wordmark__icon" src="<?= e(asset_url('images/logo-icon.png')) ?>" alt="" width="32" height="32"><span class="wordmark__text"><span>Mero</span>Task</span></a>
        <?php if (isset($isRegister)): ?>
            <nav class="landing-navigation auth-header-nav" aria-label="Public navigation">
                <a href="<?= e(app_url()) ?>"><?= svg_icon('home') ?> Back to home</a>
                <a class="button button--primary" href="<?= e(app_url('index.php?page=' . ($isRegister ? 'login' : 'register'))) ?>"><?= $isRegister ? 'Log in' : 'Get started' ?> <?= svg_icon('arrow-right') ?></a>
            </nav>
        <?php else: ?>
            <nav class="landing-navigation" aria-label="Public navigation"><a href="#features">Features</a><a href="#how-it-works">How It Works</a><a href="#about">About</a></nav>
            <a class="button button--primary landing-login" href="<?= e(app_url('index.php?page=login')) ?>"><?= svg_icon('arrow-right') ?>Log in</a>
        <?php endif; ?>
    </div>
</header>
