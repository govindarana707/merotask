'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const categories = read('public/assets/js/categories.js');

test('Categories uses the shared toast assets without changing its page markup', () => {
    const head = read('app/Views/partials/document-head.php');
    const controller = read('public/index.php');
    const view = read('app/Views/categories.php');
    assert.match(head, /logoutToastNotificationsEnabled[\s\S]*toast-notifications\.css/);
    assert.match(head, /logoutToastNotificationsEnabled[\s\S]*toast-notifications\.js/);
    assert.match(controller, /\$logoutToastNotificationsEnabled\s*=\s*true/);
    assert.match(view, /js\/categories\.js/);
    assert.doesNotMatch(view, /toast-notifications\.(?:js|css)/);
});

test('Category add, update, and delete toasts follow confirmed AJAX responses', () => {
    const saveRequest = categories.indexOf("await MeroApi.post('categories/save'");
    const saveSuccess = categories.indexOf('Category added successfully.', saveRequest);
    const updateSuccess = categories.indexOf('Category updated successfully.', saveRequest);
    const deleteRequest = categories.indexOf("await MeroApi.post('categories/delete'");
    const deleteSuccess = categories.indexOf("MeroToast.show('Category deleted successfully.'", deleteRequest);

    assert.notEqual(saveRequest, -1);
    assert.ok(saveSuccess > saveRequest && updateSuccess > saveRequest);
    assert.ok(deleteSuccess > deleteRequest);
    assert.match(categories, /MeroApi\.emit\('category:updated'\)/);
});

test('Category validation, operation errors, and confirmation behavior remain in place', () => {
    assert.match(categories, /A category with this name already exists\./);
    assert.match(categories, /function showCategoryFailure\(failure, operation\)/);
    assert.match(categories, /'Network or server error\.'/);
    assert.match(categories, /`Category operation failed: \$\{failure\.message\}`/);
    assert.match(categories, /CATEGORY_IN_USE/);
    assert.match(categories, /Delete “\$\{categories\[index\]\.name\}”\?/);
    assert.match(categories, /validateCategoryName\(\)/);
    assert.doesNotMatch(categories, /window\.location\.reload/);
});
