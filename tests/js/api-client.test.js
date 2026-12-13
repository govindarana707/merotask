'use strict';

const assert = require('node:assert/strict');
const test = require('node:test');

global.document = {
    querySelector(selector) {
        return selector === 'meta[name="api-base-url"]'
            ? { content: 'https://merotask.test/project/public/api.php' }
            : null;
    }
};
global.location = {
    href: 'https://merotask.test/project/public/index.php',
    origin: 'https://merotask.test'
};

const api = require('../../public/assets/js/api-client.js');

function jsonResponse(payload, status = 200) {
    return {
        ok: status >= 200 && status < 300,
        status,
        json: async () => payload
    };
}

test('GET requests include query parameters and same-origin credentials', async () => {
    let captured;
    global.fetch = async (url, options) => {
        captured = { url: new URL(url), options };
        return jsonResponse({ success: true, message: 'Loaded.', data: { count: 2 } });
    };

    const response = await api.get('tasks', { params: { status: 'pending', category: ['home', 'work'] } });

    assert.equal(response.data.count, 2);
    assert.equal(captured.url.searchParams.get('route'), 'tasks');
    assert.equal(captured.url.searchParams.get('status'), 'pending');
    assert.deepEqual(captured.url.searchParams.getAll('category'), ['home', 'work']);
    assert.equal(captured.options.credentials, 'same-origin');
    assert.equal(captured.options.method, 'GET');
});

test('HTTP validation errors preserve field details', async () => {
    const calls = [];
    global.fetch = async (url) => {
        const route = new URL(url).searchParams.get('route');
        calls.push(route);
        if (route === 'csrf') {
            return jsonResponse({ success: true, message: 'Token ready.', data: { token: 'test-token' } });
        }
        return jsonResponse({
            success: false,
            message: 'Please correct the highlighted fields.',
            code: 'VALIDATION_ERROR',
            errors: { name: ['Task name is required.'] }
        }, 422);
    };

    await assert.rejects(api.post('tasks', { name: '' }), (error) => {
        assert.equal(error.code, 'VALIDATION_ERROR');
        assert.equal(error.status, 422);
        assert.deepEqual(error.errors.name, ['Task name is required.']);
        return true;
    });
    assert.deepEqual(calls, ['csrf', 'tasks']);
});

test('invalid JSON and unexpected response shapes are rejected', async (t) => {
    await t.test('invalid JSON', async () => {
        global.fetch = async () => ({
            ok: true,
            status: 200,
            json: async () => { throw new SyntaxError('not json'); }
        });

        await assert.rejects(api.get('tasks'), { code: 'INVALID_RESPONSE' });
    });

    await t.test('unexpected shape', async () => {
        global.fetch = async () => jsonResponse({ data: [] });
        await assert.rejects(api.get('tasks'), { code: 'UNEXPECTED_RESPONSE' });
    });
});

test('network failures are explicit', async () => {
    global.fetch = async () => { throw new Error('connection details are not exposed'); };
    await assert.rejects(api.get('tasks'), { code: 'NETWORK_ERROR' });
});

test('requests support caller cancellation and configurable timeouts', async (t) => {
    function pendingFetch(url, options) {
        return new Promise((resolve, reject) => {
            options.signal.addEventListener('abort', () => {
                reject(new DOMException('Aborted', 'AbortError'));
            }, { once: true });
        });
    }

    await t.test('caller cancellation', async () => {
        global.fetch = pendingFetch;
        const controller = new AbortController();
        const pending = api.get('tasks', { signal: controller.signal, timeoutMs: 1000 });
        controller.abort();
        await assert.rejects(pending, { code: 'REQUEST_ABORTED' });
    });

    await t.test('timeout', async () => {
        global.fetch = pendingFetch;
        await assert.rejects(api.get('tasks', { timeoutMs: 10 }), { code: 'REQUEST_TIMEOUT' });
    });
});

test('FormData is sent without a manually assigned content type and mutations use CSRF', async () => {
    const calls = [];
    global.fetch = async (url, options) => {
        const parsedUrl = new URL(url);
        calls.push({ parsedUrl, options });
        if (parsedUrl.searchParams.get('route') === 'csrf') {
            return jsonResponse({ success: true, message: 'Token ready.', data: { token: 'test-token' } });
        }
        return jsonResponse({ success: true, message: 'Uploaded.', data: { id: 1 } });
    };

    const formData = new FormData();
    formData.append('image', new Blob(['preview']), 'preview.png');
    const response = await api.post('reward-images', formData);
    const mutationCall = calls.find((call) => call.parsedUrl.searchParams.get('route') === 'reward-images');

    assert.equal(response.data.id, 1);
    assert.ok(mutationCall);
    assert.equal(mutationCall.options.body, formData);
    assert.equal(mutationCall.options.credentials, 'same-origin');
    assert.equal(mutationCall.options.headers.get('X-CSRF-Token'), 'test-token');
    assert.equal(mutationCall.options.headers.has('Content-Type'), false);
});

test('mutations are not automatically retried', async () => {
    let mutationCalls = 0;
    global.fetch = async (url) => {
        if (new URL(url).searchParams.get('route') === 'csrf') {
            return jsonResponse({ success: true, message: 'Token ready.', data: { token: 'test-token' } });
        }
        mutationCalls += 1;
        throw new Error('temporary transport failure');
    };

    await assert.rejects(api.post('tasks', { name: 'Write tests' }), { code: 'NETWORK_ERROR' });
    assert.equal(mutationCalls, 1);
});

test('PATCH, PUT, and DELETE use their requested HTTP methods', async () => {
    const methods = [];
    global.fetch = async (url, options) => {
        if (new URL(url).searchParams.get('route') === 'csrf') {
            return jsonResponse({ success: true, message: 'Token ready.', data: { token: 'test-token' } });
        }
        methods.push(options.method);
        return jsonResponse({ success: true, message: 'Updated.', data: {} });
    };

    await api.patch('tasks/1', { name: 'Updated' });
    await api.put('tasks/1', { name: 'Replaced' });
    await api.delete('tasks/1');
    assert.deepEqual(methods, ['PATCH', 'PUT', 'DELETE']);
});

test('invalid request bodies fail before any network request', async () => {
    let calls = 0;
    global.fetch = async () => {
        calls += 1;
        return jsonResponse({ success: true, message: 'Unexpected.', data: {} });
    };

    await assert.rejects(api.post('tasks', 'not-json'), TypeError);
    await assert.rejects(api.post('tasks', ['not', 'an', 'object']), TypeError);
    assert.equal(calls, 0);
});

test('latest request helper marks obsolete reads stale', async () => {
    const latest = api.createLatestRequest();
    let resolveOld;
    const oldRequest = latest.run(() => new Promise((resolve) => {
        resolveOld = resolve;
    }));

    const newRequest = await latest.run(async () => 'new result');
    resolveOld('old result');
    const oldResult = await oldRequest;

    assert.deepEqual(newRequest, { stale: false, value: 'new result' });
    assert.deepEqual(oldResult, { stale: true });
});

test('application events can be subscribed to and unsubscribed from', () => {
    let received;
    const unsubscribe = api.on('task:updated', (event) => {
        received = event.detail;
    });
    api.emit('task:updated', { id: 4 });
    unsubscribe();
    api.emit('task:updated', { id: 5 });
    assert.deepEqual(received, { id: 4 });
});

test('API routes cannot be changed to another origin', async () => {
    const originalQuerySelector = global.document.querySelector;
    global.document.querySelector = () => ({ content: 'https://attacker.test/api.php' });
    try {
        await assert.rejects(api.get('tasks'), { code: 'CROSS_ORIGIN_BLOCKED' });
    } finally {
        global.document.querySelector = originalQuerySelector;
    }
});

test('a rejected CSRF token is refreshed only on the next explicit request', async () => {
    let tokenRequests = 0;
    let mutationRequests = 0;
    global.fetch = async (url, options) => {
        const route = new URL(url).searchParams.get('route');
        if (route === 'csrf') {
            tokenRequests += 1;
            return jsonResponse({
                success: true,
                message: 'Token ready.',
                data: { token: 'refreshed-token-' + tokenRequests }
            });
        }

        mutationRequests += 1;
        if (options.headers.get('X-CSRF-Token') !== 'refreshed-token-1') {
            return jsonResponse({
                success: false,
                message: 'Your session token is invalid or expired.',
                code: 'CSRF_INVALID',
                errors: {}
            }, 403);
        }
        return jsonResponse({ success: true, message: 'Saved.', data: {} });
    };

    await assert.rejects(api.post('tasks', { name: 'First request' }), { code: 'CSRF_INVALID' });
    assert.equal(mutationRequests, 1);
    assert.equal(tokenRequests, 0);

    await api.post('tasks', { name: 'Explicit retry' });
    assert.equal(tokenRequests, 1);
    assert.equal(mutationRequests, 2);
});
