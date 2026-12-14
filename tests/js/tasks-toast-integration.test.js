'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const tasksView = read('app/Views/tasks.php');
const recurringView = read('app/Views/recurring-tasks.php');
const tasksScript = read('public/assets/js/tasks.js');
const importScript = read('public/assets/js/task-import.js');

test('loads the shared toast assets on Tasks while preserving Recurring Tasks integration', () => {
    assert.match(tasksView, /js\/toast-notifications\.js/);
    assert.match(tasksView, /css\/toast-notifications\.css/);
    assert.match(recurringView, /js\/toast-notifications\.js/);
    assert.match(recurringView, /css\/toast-notifications\.css/);

    for (const page of ['dashboard', 'categories', 'loyalty-points', 'shop', 'reports', 'settings']) {
        const viewPath = `app/Views/${page}.php`;
        if (fs.existsSync(path.join(root, viewPath))) {
            assert.doesNotMatch(read(viewPath), /toast-notifications\.(?:js|css)/, `${page} should not load Tasks toasts`);
        }
    }
});

test('maps confirmed task operations and bulk import to their success notifications', () => {
    const actions = [
        ["await MeroApi.post('tasks/save'", "'Task added successfully.' : 'Task updated successfully.'"],
        ["await MeroApi.post('tasks/status'", "'Task completed successfully.' : 'Task reopened successfully.'"],
        ["await MeroApi.post('tasks/delete'", "'Task deleted successfully.'"],
    ];
    for (const [request, message] of actions) {
        const requestIndex = tasksScript.indexOf(request);
        const messageIndex = tasksScript.indexOf(message, requestIndex);
        assert.notEqual(requestIndex, -1, `missing operation ${request}`);
        assert.ok(messageIndex > requestIndex, `success message must follow ${request}`);
    }

    const importRequest = importScript.indexOf("await MeroApi.post('task-import/confirm'");
    const importMessage = importScript.indexOf("'Bulk operation completed.'", importRequest);
    assert.notEqual(importRequest, -1);
    assert.ok(importMessage > importRequest, 'bulk success message must follow the confirmed import response');
    assert.match(tasksScript, /'Network or server error\.'/);
    assert.match(tasksScript, /`Task operation failed: \$\{failure\.message\}`/);
    assert.match(importScript, /'Network or server error\.'/);
});

test('uses the expected add message and a fresh task script URL after successful creation', () => {
    const saveRequest = tasksScript.indexOf("await MeroApi.post('tasks/save'");
    const closeDialog = tasksScript.indexOf('dialog.close();', saveRequest);
    const renderList = tasksScript.indexOf('render();', closeDialog);
    const successToast = tasksScript.indexOf("'Task added successfully.'", renderList);
    assert.ok(saveRequest >= 0 && closeDialog > saveRequest && renderList > closeDialog && successToast > renderList);
    assert.equal((tasksScript.match(/Task added successfully\./g) || []).length, 1);
    assert.match(tasksView, /filemtime\(dirname\(__DIR__, 2\).*tasks\.js/);
    assert.match(tasksView, /js\/tasks\.js\?v=/);
});
