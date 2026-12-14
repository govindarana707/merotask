'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

class FakeElement {
    constructor(name) {
        this.name = name;
        this.children = [];
        this.attributes = new Map();
        this.listeners = new Map();
        this.dataset = {};
        this.className = '';
        this.parentNode = null;
        this.textContent = '';
        this.type = '';
        this.classList = {
            add: (value) => this.setClass(value, true),
            remove: (value) => this.setClass(value, false),
            contains: (value) => this.className.split(/\s+/).includes(value),
        };
    }

    get isConnected() {
        return this.parentNode ? this.parentNode.name === 'body' || this.parentNode.isConnected : false;
    }

    setClass(value, enabled) {
        const classes = new Set(this.className.split(/\s+/).filter(Boolean));
        if (enabled) classes.add(value);
        else classes.delete(value);
        this.className = [...classes].join(' ');
    }

    setAttribute(name, value) { this.attributes.set(name, String(value)); }
    getAttribute(name) { return this.attributes.get(name) ?? null; }
    appendChild(child) { child.parentNode = this; this.children.push(child); return child; }
    append(...children) { children.forEach((child) => this.appendChild(child)); }
    remove() {
        if (!this.parentNode) return;
        this.parentNode.children = this.parentNode.children.filter((child) => child !== this);
        this.parentNode = null;
    }
    addEventListener(name, handler) { this.listeners.set(name, handler); }
    click() { this.listeners.get('click')?.(); }
}

function loadComponent() {
    const body = new FakeElement('body');
    const timers = [];
    let nextTimer = 1;
    const document = {
        body,
        getElementById(id) {
            const visit = (node) => node.id === id ? node : node.children.map(visit).find(Boolean);
            return visit(body);
        },
        createElement(name) { return new FakeElement(name); },
        createElementNS(_namespace, name) { return new FakeElement(name); },
    };
    const window = {
        requestAnimationFrame(callback) { callback(); },
        setTimeout(callback, delay) {
            const timer = { id: nextTimer++, callback, delay, cleared: false };
            timers.push(timer);
            return timer.id;
        },
        clearTimeout(id) {
            const timer = timers.find((item) => item.id === id);
            if (timer) timer.cleared = true;
        },
    };
    const source = fs.readFileSync(path.join(__dirname, '../../public/assets/js/toast-notifications.js'), 'utf8');
    vm.runInNewContext(source, { window, document, Map, Object, String });
    return { body, timers, toast: window.MeroToast };
}

test('renders all variants, stacks distinct messages, and deduplicates identical messages', () => {
    const { body, toast } = loadComponent();
    const success = toast.show('Routine created successfully.', 'success');
    const sameSuccess = toast.show('Routine created successfully.', 'success');
    const error = toast.show('Operation failed.', 'error');
    const warning = toast.show('Warning.', 'warning');
    const info = toast.show('Information.', 'info');
    const region = body.children[0];

    assert.equal(region.id, 'toast-notification-region');
    assert.equal(region.children.length, 4);
    assert.equal(sameSuccess, success);
    assert.equal(success.getAttribute('role'), 'status');
    assert.equal(error.getAttribute('role'), 'alert');
    assert.match(success.className, /toast-notification--success/);
    assert.match(error.className, /toast-notification--error/);
    assert.match(warning.className, /toast-notification--warning/);
    assert.match(info.className, /toast-notification--info/);
    assert.equal(success.classList.contains('is-visible'), true);
});

test('auto-dismisses after four seconds and supports a manual close', () => {
    const { body, timers, toast } = loadComponent();
    const automatic = toast.show('Saved.', 'success');
    const autoTimer = timers.find((timer) => timer.delay === 4000 && !timer.cleared);
    assert.ok(autoTimer);
    autoTimer.callback();
    assert.equal(automatic.classList.contains('is-leaving'), true);
    timers.find((timer) => timer.delay === 180 && !timer.cleared).callback();
    assert.equal(body.children[0].children.length, 0);

    const manual = toast.show('Failed.', 'error');
    const close = manual.children[2];
    assert.equal(close.attributes.get('aria-label'), 'Dismiss notification');
    close.click();
    assert.equal(manual.classList.contains('is-leaving'), true);
});
