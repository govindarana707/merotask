'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const test = require('node:test');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const view = read('app/Views/tasks.php');
const tasks = read('public/assets/js/tasks.js');
const confirmationUtility = read('public/assets/js/confirmation-dialog.js');

test('SweetAlert2 is pinned locally and loaded before the Tasks confirmation utility', () => {
    assert.match(view, /sweetAlertVersion = '11\.26\.27'/);
    assert.match(view, /\$sweetAlertAssets = 'vendor\/sweetalert2\/' \./);
    assert.match(view, /\$sweetAlertAssets \. 'sweetalert2\.min\.css'/);
    assert.match(view, /sweetalert2\.all\.min\.js', 'js\/confirmation-dialog\.js', 'js\/tasks\.js/);
    assert.doesNotMatch(view, /sweetalert2\.github\.io|cdn\.jsdelivr\.net/);
    for (const file of [
        'public/assets/vendor/sweetalert2/11.26.27/dist/sweetalert2.all.min.js',
        'public/assets/vendor/sweetalert2/11.26.27/dist/sweetalert2.min.css',
        'public/assets/vendor/sweetalert2/11.26.27/LICENSE',
    ]) assert.ok(fs.existsSync(path.join(root, file)), `missing local asset ${file}`);
});

test('reusable confirmation utility passes the requested warning and button defaults to SweetAlert2', async () => {
    const calls = [];
    const fakeWindow = {Swal: {fire: (options) => { calls.push(options); return Promise.resolve({isConfirmed: true}); }}};
    vm.runInNewContext(confirmationUtility, {window: fakeWindow});
    const result = await fakeWindow.MeroConfirm.confirm({
        title: 'Delete Task?',
        text: 'Are you sure you want to delete this task? This action cannot be undone.',
        confirmButtonText: 'Yes, delete it',
    });

    assert.equal(result.isConfirmed, true);
    assert.deepEqual({...calls[0]}, {
        title: 'Delete Task?',
        text: 'Are you sure you want to delete this task? This action cannot be undone.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Yes, delete it',
        confirmButtonColor: '#dc2626',
        cancelButtonText: 'Cancel',
        cancelButtonColor: '#6b7280',
        focusCancel: true,
    });

    fakeWindow.Swal.fire = () => Promise.resolve({isConfirmed: false, dismiss: 'cancel'});
    const cancelled = await fakeWindow.MeroConfirm.confirm({title: 'Delete Task?'});
    assert.equal(cancelled.isConfirmed, false);
});

test('cancel skips deletion; confirmed deletion uses the existing request, toast, and failure path', () => {
    const confirmationIndex = tasks.indexOf('await window.MeroConfirm.confirm({');
    const cancelGuardIndex = tasks.indexOf('if (!confirmation.isConfirmed) return;', confirmationIndex);
    const requestIndex = tasks.indexOf("await MeroApi.post('tasks/delete'", confirmationIndex);
    const toastIndex = tasks.indexOf("MeroToast.show('Task deleted successfully.'", requestIndex);

    assert.ok(confirmationIndex >= 0 && cancelGuardIndex > confirmationIndex && requestIndex > cancelGuardIndex);
    assert.ok(toastIndex > requestIndex);
    assert.match(tasks, /let tab = 'all', page = 1, nextId = 1, editing = null, deleteConfirmationPending = false/);
    assert.match(tasks, /const pendingTaskOperations = new Set\(\)/);
    assert.match(tasks, /catch \(failure\) \{\s*showTaskFailure\(failure\);/);
    assert.doesNotMatch(tasks, /management-delete|data-confirm-delete|data-cancel-delete/);
    assert.doesNotMatch(view, /id="management-delete"|data-confirm-delete/);
});
