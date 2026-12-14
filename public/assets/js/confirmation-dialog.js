(function (root) {
    'use strict';

    function confirm(options) {
        if (!root.Swal || typeof root.Swal.fire !== 'function') {
            return Promise.reject(new Error('The confirmation dialog is unavailable.'));
        }

        return root.Swal.fire({
            title: options.title,
            text: options.text,
            icon: options.icon || 'warning',
            showCancelButton: true,
            confirmButtonText: options.confirmButtonText || 'Confirm',
            confirmButtonColor: options.confirmButtonColor || '#dc2626',
            cancelButtonText: options.cancelButtonText || 'Cancel',
            cancelButtonColor: options.cancelButtonColor || '#6b7280',
            focusCancel: true,
        });
    }

    root.MeroConfirm = Object.freeze({ confirm: confirm });
}(typeof window !== 'undefined' ? window : globalThis));
