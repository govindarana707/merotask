'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const test = require('node:test');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const recurringView = read('app/Views/recurring-tasks.php');
const recurringScript = read('public/assets/js/recurring-tasks.js');

function loadActionLoading() {
    const context = {
        window: {},
        document: {
            createElement() {
                return {
                    className: '',
                    textContent: '',
                    attributes: {},
                    children: [],
                    setAttribute(name, value) { this.attributes[name] = value; },
                    append(...children) { this.children.push(...children); },
                };
            },
        },
    };
    vm.runInNewContext(read('public/assets/js/action-loading.js'), context);
    return context.window.MeroActionLoading;
}

function createButton() {
    const original = { type: 'span', textContent: 'Save changes' };
    return {
        disabled: false,
        dataset: {},
        style: { width: '', height: '' },
        childNodes: [original],
        attributes: {},
        replaceChildren(...children) { this.childNodes = children; },
        getBoundingClientRect() { return { width: 124, height: 36 }; },
        getAttribute(name) { return this.attributes[name] ?? null; },
        setAttribute(name, value) { this.attributes[name] = value; },
        removeAttribute(name) { delete this.attributes[name]; },
    };
}

test('loading utility locks duplicate clicks and restores button nodes and dimensions', () => {
    const utility = loadActionLoading();
    const button = createButton();
    const originalNode = button.childNodes[0];
    const loading = utility.start(button, 'Saving changes...');

    assert.ok(loading);
    assert.equal(button.disabled, true);
    assert.equal(button.getAttribute('aria-busy'), 'true');
    assert.equal(button.style.width, '124px');
    assert.equal(button.style.height, '36px');
    assert.equal(button.childNodes[0].children[1].textContent, 'Saving changes...');
    assert.equal(button.childNodes[0].children[0].className, 'action-loading-spinner');
    assert.equal(utility.start(button, 'Saving changes...'), null);

    loading.finish();
    assert.equal(button.disabled, false);
    assert.equal(button.childNodes[0], originalNode);
    assert.equal(button.style.width, '');
    assert.equal(button.style.height, '');
    assert.equal(button.getAttribute('aria-busy'), null);
    assert.equal(button.dataset.actionLoading, undefined);
});

test('loading utility can show progress beside a non-button control without replacing that control', () => {
    const utility = loadActionLoading();
    const control = createButton();
    const indicator = createButton();
    control.type = 'checkbox';
    const originalControlNode = control.childNodes[0];
    const originalIndicatorNode = indicator.childNodes[0];
    const loading = utility.start(control, 'Completing task...', { indicator });

    assert.equal(control.disabled, true);
    assert.equal(control.childNodes[0], originalControlNode);
    assert.equal(control.getAttribute('aria-busy'), 'true');
    assert.equal(indicator.style.width, '124px');
    assert.equal(indicator.childNodes[0].children[1].textContent, 'Completing task...');
    loading.finish();
    assert.equal(control.disabled, false);
    assert.equal(indicator.childNodes[0], originalIndicatorNode);
    assert.equal(indicator.style.width, '');
});

for (const outcome of ['success', 'failure']) {
    test(`button loading remains active until the ${outcome} request settles`, async () => {
        const utility = loadActionLoading();
        const button = createButton();
        let settle;
        const request = new Promise((resolve, reject) => {
            settle = outcome === 'success' ? () => resolve() : () => reject(new Error('failed'));
        });
        const loading = utility.start(button, 'Adding routine...');
        const operation = request.finally(() => loading.finish());

        assert.equal(button.disabled, true);
        assert.equal(button.childNodes[0].children[1].textContent, 'Adding routine...');
        settle();
        if (outcome === 'failure') {
            await assert.rejects(operation, /failed/);
        } else {
            await operation;
        }
        assert.equal(button.disabled, false);
        assert.equal(button.childNodes[0].textContent, 'Save changes');
    });
}

test('pages load the reusable helper only when integrated and Recurring Tasks maps all five actions', () => {
    assert.match(recurringView, /js\/action-loading\.js\?v=/);
    assert.match(recurringView, /css\/action-loading\.css\?v=/);
    for (const page of ['categories', 'shop', 'loyalty-points', 'reports', 'settings']) {
        const file = path.join(root, `app/Views/${page}.php`);
        if (fs.existsSync(file)) {
            assert.doesNotMatch(fs.readFileSync(file, 'utf8'), /action-loading\.(?:js|css)/);
        }
    }
    for (const label of [
        'Adding routine...',
        'Saving changes...',
        'Deleting routine...',
        'Pausing routine...',
        'Resuming routine...',
    ]) {
        assert.ok(recurringScript.includes(label), `missing action label: ${label}`);
    }
    assert.match(recurringScript, /finally\s*\{\s*loading\.finish\(\);\s*\}/g);
    assert.match(recurringScript, /dialog\.close\(\);/);
});
