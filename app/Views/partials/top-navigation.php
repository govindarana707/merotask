<a class="skip-link" href="#main-content">Skip to content</a>
<header class="topbar">
    <div class="topbar__inner">
        <a class="wordmark" href="<?= e(app_url('index.php?page=dashboard')) ?>" aria-label="MeroTask Dashboard">
            <img class="wordmark__icon" src="<?= e(asset_url('images/logo-icon.png')) ?>" alt="" width="32" height="32">
            <span class="wordmark__text"><span>Mero</span>Task</span>
        </a>

        <nav class="primary-nav" aria-label="Primary navigation">
            <?php
            $activeNav = $activeNav ?? 'dashboard';
            $navigationItems = [
                ['label' => 'Dashboard', 'icon' => 'dashboard', 'href' => app_url('index.php?page=dashboard'), 'active' => $activeNav === 'dashboard'],
                ['label' => 'Tasks', 'icon' => 'tasks', 'href' => app_url('index.php?page=tasks'), 'active' => $activeNav === 'tasks'],
                ['label' => 'Recurring Tasks', 'icon' => 'repeat', 'href' => app_url('index.php?page=recurring-tasks'), 'active' => $activeNav === 'recurring-tasks'],
                ['label' => 'Categories', 'icon' => 'tag', 'href' => app_url('index.php?page=categories'), 'active' => $activeNav === 'categories'],
                ['label' => 'Shop', 'icon' => 'shopping-bag', 'href' => app_url('index.php?page=shop'), 'active' => $activeNav === 'shop'],
                ['label' => 'Reports', 'icon' => 'file', 'href' => app_url('index.php?page=reports'), 'active' => $activeNav === 'reports'],
            ];
            ?>
            <?php foreach ($navigationItems as $item): ?>
                <a
                    class="primary-nav__link<?= !empty($item['active']) ? ' is-active' : '' ?>"
                    href="<?= e($item['href']) ?>"
                    <?php if (!empty($item['active'])): ?>aria-current="page"<?php endif; ?>
                    <?php if (isset($item['demo_action'])): ?>data-demo-action="<?= e($item['demo_action']) ?>"<?php endif; ?>
                >
                    <?= svg_icon($item['icon']) ?>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>

        <?php include __DIR__ . DIRECTORY_SEPARATOR . 'loyalty-points-indicator.php'; ?>

        <div class="dropdown profile-dropdown">
            <button
                class="profile-trigger"
                type="button"
                aria-label="Profile menu for <?= e($currentUser->displayName ?? 'Member') ?>"
                aria-haspopup="true"
                aria-expanded="false"
                aria-controls="profile-menu"
                data-dropdown-trigger
            >
                <span class="profile-trigger__avatar" aria-hidden="true"><?= e(strtoupper(substr($currentUser->displayName ?? 'M', 0, 1))) ?></span>
                <span class="profile-trigger__name"><?= e($currentUser->displayName ?? 'Member') ?></span>
                <?= svg_icon('chevron-down', 'icon profile-trigger__caret') ?>
            </button>
            <div class="dropdown-panel dropdown-panel--right" id="profile-menu" hidden>
                <p class="dropdown-panel__label">Your account</p>
                <button class="dropdown-item" type="button" data-demo-action="profile page">Profile</button>
                <a class="dropdown-item" href="<?= e(app_url('index.php?page=settings')) ?>"<?= $activeNav === 'settings' ? ' aria-current="page"' : '' ?>>Settings</a>
                <button class="dropdown-item" type="button" data-logout>Sign out</button>
            </div>
        </div>
    </div>
</header>
