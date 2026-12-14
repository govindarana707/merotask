'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const view = read('app/Views/dashboard.php');
const dashboard = read('public/assets/js/dashboard.js');

test('Dashboard reuses and cache versions the shared action-loading assets', () => {
    assert.match(view, /js\/action-loading\.js\?v=/);
    assert.match(view, /css\/action-loading\.css\?v=/);
    assert.match(dashboard, /window\.MeroActionLoading\.start/);
});

test('all supported Dashboard actions use their requested loading labels', () => {
    for (const label of [
        'Adding task...',
        'Saving changes...',
        'Starting...',
        'Completing...',
        'Reopening...',
        'Deleting...',
    ]) {
        assert.ok(dashboard.includes(label), `missing action loading label: ${label}`);
    }
    assert.match(dashboard, /const pendingTaskOperations = new Set\(\)/);
    assert.match(dashboard, /pendingTaskOperations\.has\(task\.id\)/);
    assert.match(dashboard, /function disableTaskActions\(taskId, exceptButton\)/);
    assert.match(dashboard, /restoreTaskActions\(\)/);
});

test('form loading starts after validation and remains through the asynchronous refresh', () => {
    const addStart = dashboard.indexOf("window.MeroActionLoading.start(button, 'Adding task...')");
    const addValidation = dashboard.indexOf('addTaskForm.reportValidity()', addStart - 500);
    const addRequest = dashboard.indexOf("await MeroApi.post('tasks/save'", addStart);
    const addRefresh = dashboard.indexOf('await loadDashboardData()', addRequest);
    const editStart = dashboard.indexOf("window.MeroActionLoading.start(button, 'Saving changes...')");
    const editRefresh = dashboard.indexOf('await loadDashboardData()', editStart);

    assert.ok(addValidation >= 0 && addValidation < addStart);
    assert.ok(addRequest > addStart && addRefresh > addRequest);
    const addClose = dashboard.indexOf('addTaskDialog.close()', addRefresh);
    const addReset = dashboard.indexOf('addTaskForm.reset()', addClose);
    assert.ok(addClose > addRefresh && addReset > addClose);
    assert.ok(editRefresh > editStart);
    assert.ok(dashboard.indexOf('editTaskDialog.close()', editRefresh) > editRefresh);
    assert.match(dashboard, /finally \{\s*loading\.finish\(\);/);
    assert.match(dashboard, /pendingTaskOperations\.delete\(task\.id\)/);
});

test('confirmed deletion and status actions retain their async refresh and failure cleanup', () => {
    const deleteStart = dashboard.indexOf("window.MeroActionLoading.start(demoAction, 'Deleting...')");
    const deleteConfirm = dashboard.indexOf('await window.MeroConfirm.confirm({');
    const deleteRequest = dashboard.indexOf("await MeroApi.post('tasks/delete'", deleteStart);
    const deleteFlowEnd = dashboard.indexOf("} else if (['start','complete','reopen']", deleteRequest);
    const deleteRefresh = dashboard.indexOf('await loadDashboardData()', deleteRequest);
    assert.ok(deleteConfirm >= 0 && deleteStart > deleteConfirm);
    assert.ok(deleteRequest > deleteStart && deleteRefresh > deleteRequest);
    assert.match(dashboard.slice(deleteStart, deleteFlowEnd), /finally \{\s*loading\.finish\(\);/);

    for (const action of ['start', 'complete', 'reopen']) {
        const label = { start: 'Starting...', complete: 'Completing...', reopen: 'Reopening...' }[action];
        assert.ok(dashboard.includes(`${action}: '${label}'`));
    }
    assert.match(dashboard, /await loadDashboardData\(\);\s*\} catch \(failure\) \{\s*showTaskFailure\(failure\);\s*\} finally \{\s*loading\.finish\(\);/);
});
