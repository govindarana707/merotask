'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const dashboard = read('public/assets/js/dashboard.js');

test('Dashboard uses the shared toast component and preserves the login flash', () => {
    const head = read('app/Views/partials/document-head.php');
    const controller = read('public/index.php');
    assert.match(head, /logoutToastNotificationsEnabled[\s\S]*toast-notifications\.css/);
    assert.match(head, /logoutToastNotificationsEnabled[\s\S]*toast-notifications\.js/);
    assert.match(controller, /\$logoutToastNotificationsEnabled\s*=\s*true/);
    assert.match(dashboard, /data-auth-toast-flash[\s\S]*MeroToast\.show\(authFlash\.dataset\.message, authFlash\.dataset\.type\)/);
});

test('Dashboard task successes follow confirmed API responses and data reload stays asynchronous', () => {
    const messages = [
        'Task created successfully.',
        'Task updated successfully.',
        'Task completed successfully.',
        'Task reopened successfully.',
        'Task deleted successfully.',
    ];
    for (const message of messages) {
        const toastIndex = dashboard.indexOf(message);
        assert.notEqual(toastIndex, -1, `missing success toast: ${message}`);
        assert.ok(dashboard.lastIndexOf('await MeroApi.post(', toastIndex) !== -1, `${message} must follow an API request`);
    }
    assert.match(dashboard, /MeroToast\.show\(successMessage, 'success'\)/);
    assert.match(dashboard, /MeroToast\.show\('Dashboard data could not be loaded\.', 'error'\)/);
    assert.match(dashboard, /'Network or server error\.'/);
    assert.match(dashboard, /`Task operation failed: \$\{failure\.message\}`/);
    assert.equal((dashboard.match(/MeroApi\.get\('dashboard\/data'\)/g) || []).length, 1);
    assert.match(dashboard, /if \(!addTaskForm\.reportValidity\(\)[\s\S]*MeroTaskCategorySelect\.validate/);
    assert.match(dashboard, /window\.MeroConfirm\.confirm\(/);
    assert.doesNotMatch(dashboard, /window\.confirm\(/);
    assert.match(dashboard, /aria-busy/);
});
