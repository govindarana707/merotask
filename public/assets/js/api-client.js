(function (root) {
    'use strict';

    var DEFAULT_TIMEOUT_MS = 15000;
    var csrfTokenCache = null;
    var eventTarget = typeof root.EventTarget === 'function' ? new root.EventTarget() : null;

    function ApiError(message, code, status, errors) {
        this.name = 'ApiError';
        this.message = message;
        this.code = code;
        this.status = status;
        this.errors = errors || {};
        if (Error.captureStackTrace) {
            Error.captureStackTrace(this, ApiError);
        }
    }

    ApiError.prototype = Object.create(Error.prototype);
    ApiError.prototype.constructor = ApiError;

    function getBaseUrl() {
        var meta = root.document && root.document.querySelector('meta[name="api-base-url"]');
        if (!meta || !meta.content || !root.location) {
            throw new ApiError('The API URL is not configured for this page.', 'API_CONFIGURATION_ERROR', 0);
        }

        var url = new URL(meta.content, root.location.href);
        if (url.origin !== root.location.origin) {
            throw new ApiError('API requests must use the current site.', 'CROSS_ORIGIN_BLOCKED', 0);
        }

        return url;
    }

    function buildUrl(route, params) {
        if (typeof route !== 'string') {
            throw new TypeError('An API route is required.');
        }

        var normalizedRoute = route.replace(/^\/+|\/+$/g, '');
        if (!/^[a-z0-9][a-z0-9/_-]*$/.test(normalizedRoute)) {
            throw new TypeError('The API route is invalid.');
        }

        var url = getBaseUrl();
        url.searchParams.set('route', normalizedRoute);

        if (params instanceof URLSearchParams) {
            params.forEach(function (value, key) {
                if (key !== 'route') {
                    url.searchParams.append(key, value);
                }
            });
        } else if (params && typeof params === 'object') {
            Object.keys(params).forEach(function (key) {
                var value = params[key];
                if (key === 'route' || value === undefined || value === null) {
                    return;
                }

                (Array.isArray(value) ? value : [value]).forEach(function (item) {
                    url.searchParams.append(key, String(item));
                });
            });
        }

        return url;
    }

    function isPlainObject(value) {
        if (!value || Object.prototype.toString.call(value) !== '[object Object]') {
            return false;
        }

        var prototype = Object.getPrototypeOf(value);
        return prototype === null || prototype === Object.prototype;
    }

    function createRequestControl(externalSignal, timeoutMs) {
        var controller = new root.AbortController();
        var didTimeout = false;
        var timer = null;
        var abortListener = null;

        if (externalSignal) {
            if (externalSignal.aborted) {
                controller.abort();
            } else {
                abortListener = function () {
                    controller.abort();
                };
                externalSignal.addEventListener('abort', abortListener, { once: true });
            }
        }

        if (timeoutMs > 0) {
            timer = root.setTimeout(function () {
                didTimeout = true;
                controller.abort();
            }, timeoutMs);
        }

        return {
            signal: controller.signal,
            didTimeout: function () {
                return didTimeout;
            },
            cleanup: function () {
                if (timer !== null) {
                    root.clearTimeout(timer);
                }
                if (externalSignal && abortListener) {
                    externalSignal.removeEventListener('abort', abortListener);
                }
            }
        };
    }

    function abortError(control) {
        return control.didTimeout()
            ? new ApiError('The request timed out. Please try again.', 'REQUEST_TIMEOUT', 0)
            : new ApiError('The request was cancelled.', 'REQUEST_ABORTED', 0);
    }

    async function readResponse(response) {
        var payload;

        try {
            payload = await response.json();
        } catch (error) {
            throw new ApiError('The server returned an invalid response.', 'INVALID_RESPONSE', response.status);
        }

        if (!payload || typeof payload !== 'object' || Array.isArray(payload)) {
            throw new ApiError('The server returned an unexpected response.', 'UNEXPECTED_RESPONSE', response.status);
        }

        if (payload.success === false && typeof payload.message === 'string' && typeof payload.code === 'string') {
            throw new ApiError(payload.message, payload.code, response.status, payload.errors);
        }

        if (!response.ok) {
            throw new ApiError('The request could not be completed.', 'HTTP_ERROR', response.status);
        }

        if (payload.success !== true || typeof payload.message !== 'string' || !Object.prototype.hasOwnProperty.call(payload, 'data')) {
            throw new ApiError('The server returned an unexpected response.', 'UNEXPECTED_RESPONSE', response.status);
        }

        return payload;
    }

    async function fetchPayload(url, init, control) {
        try {
            return await readResponse(await root.fetch(url.toString(), init));
        } catch (error) {
            if (error instanceof ApiError) {
                throw error;
            }
            if (control.signal.aborted) {
                throw abortError(control);
            }
            throw new ApiError('Unable to reach the server. Check your connection and try again.', 'NETWORK_ERROR', 0);
        }
    }

    async function getCsrfToken(control) {
        if (csrfTokenCache) {
            return csrfTokenCache;
        }

        var payload = await fetchPayload(buildUrl('csrf'), {
            method: 'GET',
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
            signal: control.signal
        }, control);

        if (!payload.data || typeof payload.data.token !== 'string' || payload.data.token.length === 0) {
            throw new ApiError('The server did not provide a session token.', 'INVALID_RESPONSE', 200);
        }

        csrfTokenCache = payload.data.token;
        return csrfTokenCache;
    }

    async function request(route, options) {
        options = options || {};
        var method = String(options.method || 'GET').toUpperCase();
        if (['GET', 'POST', 'PATCH', 'PUT', 'DELETE'].indexOf(method) === -1) {
            throw new TypeError('The HTTP method is not supported.');
        }

        var timeoutMs = options.timeoutMs === undefined ? DEFAULT_TIMEOUT_MS : Number(options.timeoutMs);
        if (!Number.isFinite(timeoutMs) || timeoutMs < 0) {
            throw new TypeError('The request timeout must be a non-negative number.');
        }
        if (typeof root.AbortController !== 'function') {
            throw new ApiError('This browser does not support cancellable requests.', 'API_UNSUPPORTED', 0);
        }

        if (method === 'GET' && options.body !== undefined) {
            throw new TypeError('GET requests cannot include a request body.');
        }

        var body = options.body;
        var isFormData = typeof root.FormData === 'function' && body instanceof root.FormData;
        var requestBody;
        if (body !== undefined && body !== null) {
            if (isFormData) {
                requestBody = body;
            } else if (isPlainObject(body)) {
                requestBody = JSON.stringify(body);
                if (typeof requestBody !== 'string') {
                    throw new TypeError('The JSON request body could not be serialized.');
                }
            } else {
                throw new TypeError('Request bodies must be plain JSON objects or FormData.');
            }
        }

        var url = buildUrl(route, options.params);
        var headers = new Headers(options.headers || {});
        headers.set('Accept', 'application/json');
        if (requestBody !== undefined && !isFormData) {
            headers.set('Content-Type', 'application/json');
        }
        var control = createRequestControl(options.signal, timeoutMs);

        try {
            if (control.signal.aborted) {
                throw abortError(control);
            }

            if (method !== 'GET') {
                headers.set('X-CSRF-Token', await getCsrfToken(control));
            }

            var init = {
                method: method,
                credentials: 'same-origin',
                headers: headers,
                signal: control.signal
            };
            if (requestBody !== undefined) {
                init.body = requestBody;
            }

            return await fetchPayload(url, init, control);
        } catch (error) {
            if (error instanceof ApiError && error.code === 'CSRF_INVALID') {
                csrfTokenCache = null;
            }
            if (control.signal.aborted && !(error instanceof ApiError && error.code === 'REQUEST_TIMEOUT')) {
                throw abortError(control);
            }
            throw error;
        } finally {
            control.cleanup();
        }
    }

    function get(route, options) {
        return request(route, Object.assign({}, options || {}, { method: 'GET' }));
    }

    function post(route, body, options) {
        return request(route, Object.assign({}, options || {}, { method: 'POST', body: body }));
    }

    function patch(route, body, options) {
        return request(route, Object.assign({}, options || {}, { method: 'PATCH', body: body }));
    }

    function put(route, body, options) {
        return request(route, Object.assign({}, options || {}, { method: 'PUT', body: body }));
    }

    function remove(route, options) {
        return request(route, Object.assign({}, options || {}, { method: 'DELETE' }));
    }

    function createLatestRequest() {
        var sequence = 0;
        var activeController = null;

        return {
            run: async function (operation) {
                sequence += 1;
                var currentSequence = sequence;
                if (activeController) {
                    activeController.abort();
                }
                activeController = new root.AbortController();
                var controller = activeController;

                try {
                    var value = await operation(controller.signal);
                    return currentSequence === sequence
                        ? { stale: false, value: value }
                        : { stale: true };
                } catch (error) {
                    if (currentSequence !== sequence || (error && error.code === 'REQUEST_ABORTED')) {
                        return { stale: true };
                    }
                    throw error;
                } finally {
                    if (activeController === controller) {
                        activeController = null;
                    }
                }
            },
            cancel: function () {
                sequence += 1;
                if (activeController) {
                    activeController.abort();
                    activeController = null;
                }
            }
        };
    }

    function eventName(name) {
        if (typeof name !== 'string' || !/^[a-z][a-z0-9:_-]*$/.test(name)) {
            throw new TypeError('The application event name is invalid.');
        }
        return 'merotask:' + name;
    }

    function on(name, listener) {
        if (!eventTarget || typeof listener !== 'function') {
            throw new TypeError('An event listener is required.');
        }
        var type = eventName(name);
        eventTarget.addEventListener(type, listener);
        return function () {
            eventTarget.removeEventListener(type, listener);
        };
    }

    function emit(name, detail) {
        if (!eventTarget) {
            throw new ApiError('Application events are not supported in this browser.', 'API_UNSUPPORTED', 0);
        }
        var type = eventName(name);
        var event;
        if (typeof root.CustomEvent === 'function') {
            event = new root.CustomEvent(type, { detail: detail });
        } else {
            event = new root.Event(type);
            Object.defineProperty(event, 'detail', { value: detail });
        }
        eventTarget.dispatchEvent(event);
    }

    var api = {
        ApiError: ApiError,
        request: request,
        get: get,
        post: post,
        patch: patch,
        put: put,
        delete: remove,
        csrfToken: async function (options) {
            options = options || {};
            var timeoutMs = options.timeoutMs === undefined ? DEFAULT_TIMEOUT_MS : Number(options.timeoutMs);
            if (!Number.isFinite(timeoutMs) || timeoutMs < 0) {
                throw new TypeError('The request timeout must be a non-negative number.');
            }
            if (typeof root.AbortController !== 'function') {
                throw new ApiError('This browser does not support cancellable requests.', 'API_UNSUPPORTED', 0);
            }
            var control = createRequestControl(options.signal, timeoutMs);
            try {
                return await getCsrfToken(control);
            } finally {
                control.cleanup();
            }
        },
        createLatestRequest: createLatestRequest,
        on: on,
        emit: emit
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    } else {
        root.MeroApi = api;
    }
}(typeof window !== 'undefined' ? window : globalThis));
