(function (root) {
    'use strict';

    var icons = {
        success: ['M20 6 9 17l-5-5', ''],
        error: ['M18 6 6 18', 'M6 6l12 12'],
        warning: ['M12 3 2.8 19h18.4L12 3Z', 'M12 9v4', 'M12 17h.01'],
        info: ['M12 16v-4', 'M12 8h.01', 'M22 12a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z'],
    };
    var active = new Map();
    var region = null;

    function getRegion() {
        if (region && region.isConnected) {
            return region;
        }

        region = document.getElementById('toast-notification-region');
        if (!region) {
            region = document.createElement('div');
            region.id = 'toast-notification-region';
            region.className = 'toast-notification-region';
            region.setAttribute('aria-live', 'polite');
            region.setAttribute('aria-relevant', 'additions');
            region.setAttribute('aria-label', 'Notifications');
            document.body.appendChild(region);
        }
        return region;
    }

    function makeIcon(type) {
        var icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.setAttribute('viewBox', '0 0 24 24');
        icon.setAttribute('fill', 'none');
        icon.setAttribute('stroke', 'currentColor');
        icon.setAttribute('stroke-width', '2');
        icon.setAttribute('stroke-linecap', 'round');
        icon.setAttribute('stroke-linejoin', 'round');
        icon.setAttribute('aria-hidden', 'true');

        icons[type].forEach(function (pathData) {
            var path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
            path.setAttribute('d', pathData);
            icon.appendChild(path);
        });
        return icon;
    }

    function dismiss(toast, key) {
        if (!toast.isConnected || toast.classList.contains('is-leaving')) {
            return;
        }
        root.clearTimeout(toast.dismissTimer);
        toast.classList.remove('is-visible');
        toast.classList.add('is-leaving');
        if (active.get(key) === toast) {
            active.delete(key);
        }
        root.setTimeout(function () {
            toast.remove();
        }, 180);
    }

    function show(message, type) {
        var variant = Object.prototype.hasOwnProperty.call(icons, type) ? type : 'info';
        var text = String(message);
        var key = variant + ':' + text;
        var current = active.get(key);
        if (current && current.isConnected) {
            root.clearTimeout(current.dismissTimer);
            current.dismissTimer = root.setTimeout(function () {
                dismiss(current, key);
            }, 4000);
            return current;
        }

        var toast = document.createElement('div');
        toast.className = 'toast-notification toast-notification--' + variant;
        toast.setAttribute('role', variant === 'error' ? 'alert' : 'status');
        toast.dataset.toastKey = key;

        var icon = document.createElement('span');
        icon.className = 'toast-notification__icon';
        icon.appendChild(makeIcon(variant));

        var content = document.createElement('span');
        content.className = 'toast-notification__message';
        content.textContent = text;

        var close = document.createElement('button');
        close.type = 'button';
        close.className = 'toast-notification__close';
        close.setAttribute('aria-label', 'Dismiss notification');
        close.appendChild(makeIcon('error'));
        close.addEventListener('click', function () {
            dismiss(toast, key);
        });

        toast.append(icon, content, close);
        getRegion().appendChild(toast);
        active.set(key, toast);
        toast.dismissTimer = root.setTimeout(function () {
            dismiss(toast, key);
        }, 4000);
        var reveal = function () { toast.classList.add('is-visible'); };
        if (typeof root.requestAnimationFrame === 'function') {
            root.requestAnimationFrame(reveal);
        } else {
            root.setTimeout(reveal, 0);
        }
        return toast;
    }

    root.MeroToast = { show: show };
}(typeof window !== 'undefined' ? window : globalThis));
