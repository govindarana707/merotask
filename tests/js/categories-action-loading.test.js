'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const view = read('app/Views/categories.php');
const categories = read('public/assets/js/categories.js');

test('Categories reuses the versioned shared action-loading assets', () => {
    assert.match(view, /js\/action-loading\.js\?v=/);
    assert.match(view, /css\/action-loading\.css\?v=/);
    const scripts = view.slice(view.indexOf('$pageScripts ='), view.indexOf('];', view.indexOf('$pageScripts =')));
    assert.ok(scripts.indexOf('js/action-loading.js') < scripts.indexOf('js/categories.js'));
});

test('category add and edit loading starts after existing validation and always restores state', () => {
    const submitStart = categories.indexOf("categoryForm.addEventListener('submit'");
    const deleteStart = categories.indexOf("confirmDeleteButton.addEventListener('click'");
    const saveFlow = categories.slice(submitStart, deleteStart);
    const validation = saveFlow.indexOf('validateCategoryName()');
    const loading = saveFlow.indexOf('MeroActionLoading.start(');
    const request = saveFlow.indexOf("await MeroApi.post('categories/save'");

    assert.ok(validation >= 0 && loading > validation && request > loading);
    assert.match(saveFlow, /creating \? 'Adding category\.\.\.' : 'Saving changes\.\.\.'/);
    assert.match(saveFlow, /catch \(error\) \{[\s\S]*setNameError\(error\.message\)/);
    assert.match(saveFlow, /finally \{[\s\S]*loading\.finish\(\);[\s\S]*pendingCategoryOperations\.delete\(categoryId\)/);
    assert.match(saveFlow, /result\.data\.categories/);
});

test('category deletion loads only after confirmation and preserves task reassignment feedback', () => {
    const deleteStart = categories.indexOf("confirmDeleteButton.addEventListener('click'");
    const deleteFlow = categories.slice(deleteStart);
    const confirmation = deleteFlow.indexOf("pendingDeleteIndex === null");
    const loading = deleteFlow.indexOf("MeroActionLoading.start(confirmDeleteButton, 'Deleting category...')");
    const request = deleteFlow.indexOf("await MeroApi.post('categories/delete'");

    assert.ok(confirmation >= 0 && loading > confirmation && request > loading);
    assert.match(deleteFlow, /Its tasks are now uncategorized\./);
    assert.match(deleteFlow, /catch \(error\) \{[\s\S]*showCategoryFailure\(error, 'delete'\)/);
    assert.match(deleteFlow, /finally \{[\s\S]*loading\.finish\(\);[\s\S]*pendingCategoryOperations\.delete\(removedCategory\.id\)/);
});

test('pending category mutations prevent conflicting category actions without changing API routes', () => {
    assert.match(categories, /const pendingCategoryOperations = new Set\(\)/);
    assert.match(categories, /if \(pendingCategoryOperations\.has\(categories\[index\]\.id\)\)/);
    assert.match(categories, /function lockDialogControls\(dialog, activeButton\)/);
    assert.match(categories, /function hasPendingDialogAction\(dialog\)/);
    assert.equal((categories.match(/MeroApi\.post\('categories\/(?:save|delete)'/g) || []).length, 2);
});
