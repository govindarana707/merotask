<a class="skip-link" href="#main-content">Skip to content</a>
<header class="topbar">
    <div class="topbar__inner">
        <a class="wordmark" href="index.php" aria-label="MeroTask Dashboard">MeroTask</a>

        <nav class="primary-nav" aria-label="Primary navigation">
            <a class="primary-nav__link<?= $activeNav === 'dashboard' ? ' is-active' : '' ?>" href="index.php"<?= $activeNav === 'dashboard' ? ' aria-current="page"' : '' ?>>Dashboard</a>
            <a class="primary-nav__link" href="#tasks-today">Tasks</a>
        </nav>

        <div class="dropdown profile-dropdown">
            <button
                class="profile-trigger"
                type="button"
                aria-label="Profile menu for Govinda"
                aria-haspopup="true"
                aria-expanded="false"
                aria-controls="profile-menu"
                data-dropdown-trigger
            >
                <span class="profile-trigger__avatar" aria-hidden="true">GR</span>
                <span class="profile-trigger__name">Govinda</span>
                <span class="profile-trigger__caret" aria-hidden="true"></span>
            </button>
            <div class="dropdown-panel dropdown-panel--right" id="profile-menu" hidden>
                <p class="dropdown-panel__label">Demo account</p>
                <button class="dropdown-item" type="button" data-demo-action="profile">Profile</button>
                <button class="dropdown-item" type="button" data-demo-action="settings">Settings</button>
                <button class="dropdown-item" type="button" data-demo-action="sign out">Sign out</button>
            </div>
        </div>
    </div>
</header>
