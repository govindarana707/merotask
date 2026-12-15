'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/assets/js/dashboard.js'), 'utf8');

// Run the actual page script with only the DOM surfaces needed for initial data loading.
function dashboard({ now = '2026-12-14T18:14:59Z', sync = async () => ({ data: { generated: 1 } }), read = async () => ({ data: {
    html: '<div id="dashboard-data" aria-busy="false"></div>', tasks: [], categories: [],
    balance: 0, timezone: 'Asia/Kathmandu',
} }) } = {}) {
    const calls = [];
    const state = { busy: 'true', rendered: false, failure: null, retry: null, reloaded: false };
    const container = {
        setAttribute: (_, value) => { state.busy = value; },
        getAttribute: () => state.busy,
        removeAttribute: () => { state.busy = null; },
        replaceWith: () => { state.rendered = true; },
    };
    const nodes = new Map([
        ['dashboard-data', container], ['edit-task-form', { addEventListener() {} }],
        ...['nepal-date', 'nepal-clock', 'greeting-text'].map((id) => [id, {}]),
    ]);
    let instant = now; // The default is one second before Nepal midnight.
    class ClockDate extends Date {
        constructor(...args) { super(...(args.length ? args : [instant])); }
    }
    const context = {
        Date: ClockDate,
        document: {
            getElementById: (id) => nodes.get(id) ?? null,
            querySelector: (selector) => selector === 'meta[name="user-timezone"]'
                ? { content: 'Asia/Kathmandu' }
                : selector === 'meta[name="user-timezone-resolved"]' ? { content: 'false' } : null,
            addEventListener() {}, importNode: (node) => node,
        },
        window: {
            setInterval: (callback) => { state.tick = callback; return 1; },
            location: { reload: () => { state.reloaded = true; } },
            MeroToast: { show() {} },
            MeroUi: { renderLoadError: (_, message, retry) => { state.failure = message; state.retry = retry; } },
        },
        MeroApi: {
            post: async (route) => { calls.push(`POST ${route}`); return sync(); },
            get: async (route) => { calls.push(`GET ${route}`); return read(); },
        },
        DOMParser: class {
            parseFromString() { return { querySelector: () => ({ getAttribute: () => 'false' }) }; }
        },
    };
    vm.runInNewContext(source, context);
    return { calls, state, setNow: (value) => { instant = value; } };
}

const settle = () => new Promise((resolve) => setImmediate(resolve));

test('initial Dashboard read waits for recurring generation to finish', async () => {
    let confirm;
    const page = dashboard({ sync: () => new Promise((resolve) => { confirm = resolve; }) });
    assert.deepEqual(page.calls, ['POST recurring/sync']);
    assert.equal(page.state.rendered, false);
    confirm({ data: { generated: 1 } });
    await settle();
    assert.deepEqual(page.calls, ['POST recurring/sync', 'GET dashboard/data']);
    assert.equal(page.state.rendered, true);
    assert.equal(page.state.failure, null);
});

test('failed sync exposes the existing error state; explicit retry syncs before reading', async () => {
    let fail = true;
    const page = dashboard({ sync: async () => {
        if (fail) throw new Error('Routine service unavailable');
        return { data: { generated: 0 } };
    } });
    await settle();
    assert.equal(page.state.rendered, false);
    assert.equal(page.state.failure, 'Routine service unavailable');
    assert.deepEqual(page.calls, ['POST recurring/sync']);
    fail = false;
    await page.state.retry();
    assert.deepEqual(page.calls, ['POST recurring/sync', 'POST recurring/sync', 'GET dashboard/data']);
    assert.equal(page.state.rendered, true);
});

test('Nepal midnight triggers a fresh page load and its sync-before-read sequence', async () => {
    const page = dashboard();
    await settle();
    page.state.tick();
    assert.equal(page.state.reloaded, false);
    page.setNow('2026-12-14T18:15:00Z');
    page.state.tick();
    assert.equal(page.state.reloaded, true);
    const nextPage = dashboard({ now: '2026-12-14T18:15:00Z' });
    await settle();
    assert.deepEqual(nextPage.calls, ['POST recurring/sync', 'GET dashboard/data']);
});
