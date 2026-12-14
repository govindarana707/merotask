'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const view = read('app/Views/tasks.php');
const taskScript = read('public/assets/js/tasks.js');
const importScript = read('public/assets/js/task-import.js');
const row = read('app/Views/partials/management-task-row.php');

test('Tasks loads the shared loading helper and spinner styles before its page scripts', () => {
    assert.match(view, /js\/action-loading\.js\?v=/);
    assert.match(view, /css\/action-loading\.css\?v=/);
    const scripts = view.slice(view.indexOf('$pageScripts ='), view.indexOf('?>', view.indexOf('$pageScripts =')));
    assert.ok(scripts.indexOf('js/action-loading.js') < scripts.indexOf('js/tasks.js'));
    assert.ok(scripts.indexOf('js/tasks.js') < scripts.indexOf('js/task-import.js'));
});

test('supported task operations show their specified loading labels', () => {
    for (const label of ['Adding task...', 'Saving changes...', 'Completing task...', 'Reopening task...', 'Deleting task...']) {
        assert.ok(taskScript.includes(label), `missing task loading label: ${label}`);
    }
    for (const label of ['Preparing preview...', 'Importing tasks...']) {
        assert.ok(importScript.includes(label), `missing import loading label: ${label}`);
    }
    assert.doesNotMatch(row, /data-demo-action="start"/);
});

test('same-task actions stay locked through requests and UI updates, then restore on failure', () => {
    assert.match(taskScript, /const pendingTaskOperations = new Set\(\)/);
    assert.match(taskScript, /pendingTaskOperations\.has\(task\.id\)/);
    assert.match(taskScript, /function disableTaskActions\(taskId, exceptControl\)/);
    const changeFlow = taskScript.slice(taskScript.indexOf("list.addEventListener('change'"), taskScript.indexOf("list.addEventListener('click'"));
    assert.ok(changeFlow.indexOf('await MeroApi.post') < changeFlow.indexOf('render(task.id)'));
    assert.match(changeFlow, /finally \{[\s\S]*loading\.finish\(\);[\s\S]*pendingTaskOperations\.delete\(task\.id\)/);
    assert.match(taskScript, /finally \{\s*loading\.finish\(\);[\s\S]*pendingTaskOperations\.delete\(task\.id\)/);
    assert.match(taskScript, /catch \(failure\) \{\s*showTaskFailure\(failure\);\s*\} finally/);
});

test('import preview and confirmation retain server validation and await the existing list refresh', () => {
    assert.match(importScript, /MeroActionLoading\.start\(preview, 'Preparing preview\.\.\.'/);
    assert.match(importScript, /MeroActionLoading\.start\(confirm, 'Importing tasks\.\.\.'/);
    assert.match(importScript, /if\(selected!==file\)return/);
    assert.match(importScript, /await window\.MeroTaskImportRefresh\(\)/);
    assert.match(taskScript, /window\.MeroTaskImportRefresh = \(\) => importRefresh/);
    assert.equal((importScript.match(/MeroApi\.post\('task-import\/preview'/g) || []).length, 1);
    assert.equal((importScript.match(/MeroApi\.post\('task-import\/confirm'/g) || []).length, 1);
});
