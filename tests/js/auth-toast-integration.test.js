'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');

test('loads the shared toast component for Login and authenticated logout only', () => {
    const authView = read('app/Views/auth.php');
    const head = read('app/Views/partials/document-head.php');
    assert.match(authView, /if \(!\$isRegister\)[\s\S]*toast-notifications\.css[\s\S]*toast-notifications\.js/);
    assert.match(head, /logoutToastNotificationsEnabled[\s\S]*toast-notifications\.css/);
    assert.match(head, /logoutToastNotificationsEnabled[\s\S]*toast-notifications\.js/);
    assert.match(read('app/Views/tasks.php'), /toast-notifications\.js/);
    assert.match(read('app/Views/recurring-tasks.php'), /toast-notifications\.js/);
});

test('maps auth outcomes to fixed, non-sensitive toast messages and one-time page flashes', () => {
    const authScript = read('public/assets/js/auth.js');
    const shellScript = read('public/assets/js/app-shell.js');
    const routes = read('app/Api/routes.php');
    const flashes = read('app/Support/FlashNotifications.php');
    const controller = read('public/index.php');

    for (const message of [
        'Welcome back!',
        'Logged out successfully.',
        'Invalid email or password.',
        'Your session has expired. Please log in again.',
        'Unable to connect. Please try again.',
        'Something went wrong. Please try again.',
    ]) {
        assert.ok(`${authScript}\n${shellScript}\n${flashes}`.includes(message), `missing auth notification: ${message}`);
    }
    assert.match(routes, /\$action === 'login' && !empty\(\$data\['authenticated'\]\)/);
    assert.match(routes, /FlashNotifications::put\('logout_success'\)/);
    assert.match(controller, /FlashNotifications::take\('login'\)/);
    assert.match(controller, /FlashNotifications::take\('dashboard'\)/);
    assert.match(flashes, /unset\(\$_SESSION\[self::SESSION_KEY\]\)/);
    assert.match(authScript, /error\.code === 'AUTH_REJECTED'[\s\S]*Invalid email or password\./);
});
