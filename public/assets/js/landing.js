(() => {
    'use strict';
    const dialog = document.getElementById('landing-access-dialog');
    let opener;
    for (const link of document.querySelectorAll('[data-access-preview]')) {
        link.addEventListener('click', (event) => {
            if (typeof dialog.showModal !== 'function') return;
            event.preventDefault(); opener = link; dialog.showModal();
        });
    }
    dialog.addEventListener('close', () => opener?.focus());
})();
