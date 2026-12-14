'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const view = read('app/Views/dashboard.php');
const dashboard = read('public/assets/js/dashboard.js');

test('Dashboard loads the same local SweetAlert2 and MeroConfirm assets as Tasks', () => {
    const tasksView = read('app/Views/tasks.php');
    assert.match(view, /sweetAlertVersion = '11\.26\.27'/);
    assert.match(view, /sweetalert2\.all\.min\.js', 'js\/confirmation-dialog\.js', 'js\/dashboard\.js/);
    assert.match(view, /sweetalert2\.min\.css/);
    assert.match(tasksView, /sweetalert2\.all\.min\.js', 'js\/confirmation-dialog\.js', 'js\/tasks\.js/);
    assert.match(dashboard, /window\.MeroConfirm\.confirm\(/);
    assert.doesNotMatch(dashboard, /window\.confirm\(/);
    for (const partial of ['app/Views/partials/task-row.php', 'app/Views/partials/side-task-row.php']) {
        assert.match(read(partial), /data-demo-action="delete"/);
    }
});

test('Dashboard confirms before deleting, locks duplicate attempts, and refreshes after success', () => {
    const start = dashboard.indexOf("if (action === 'delete') {");
    const end = dashboard.indexOf("} else if (['start','complete','reopen']", start);
    const deleteFlow = dashboard.slice(start, end);
    const confirm = deleteFlow.indexOf('await window.MeroConfirm.confirm({');
    const cancel = deleteFlow.indexOf('if (!confirmation.isConfirmed)', confirm);
    const request = deleteFlow.indexOf("await MeroApi.post('tasks/delete'", cancel);
    const success = deleteFlow.indexOf("MeroToast.show('Task deleted successfully.'", request);
    const refresh = deleteFlow.indexOf('await loadDashboardData()', success);

    assert.ok(start >= 0 && end > start);
    assert.match(deleteFlow, /if \(taskDeletePending \|\| pendingTaskOperations\.has\(task\.id\)\) return;/);
    assert.ok(confirm >= 0 && cancel > confirm && request > cancel);
    assert.ok(success > request && refresh > success);
    assert.match(deleteFlow, /catch \(failure\) \{\s*showTaskFailure\(failure\);/);
    assert.match(deleteFlow, /taskDeletePending = false/);
});
