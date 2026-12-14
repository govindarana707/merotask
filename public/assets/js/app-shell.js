(() => {
    'use strict';
    document.addEventListener('DOMContentLoaded', () => {
        // Keep the implementation dormant until both data and automatic sync are activated.
        if (document.querySelector('meta[name="automatic-sync-enabled"]')?.content !== 'true') return;
        if (!document.querySelector('[data-loyalty-balance]')) return;
        let syncing=false;
        const sync=async()=>{
            if(syncing)return;syncing=true;
            try {
                const recurring=await MeroApi.post('recurring/sync',{});
                const result=await MeroApi.post('loyalty/sync',{});
                document.querySelectorAll('[data-loyalty-balance]').forEach(node=>node.textContent=new Intl.NumberFormat().format(result.data.balance)+' LP');
                const shop=document.querySelector('.reward-shop-page');
                if(shop){shop.dataset.pointsBalance=String(result.data.balance);shop.querySelector('.shop-balance strong').textContent=new Intl.NumberFormat().format(result.data.balance)+' LP';}
                const history=document.querySelector('[data-loyalty-history-count]');
                if((history && Number(history.dataset.loyaltyHistoryCount)!==result.data.count) || recurring.data.generated>0) window.location.reload();
            } catch(error){MeroUi.showToast(error.message);}
            finally{syncing=false;}
        };
        MeroApi.on('task:updated',sync);MeroApi.on('task:deleted',sync);MeroApi.on('task:created',sync);
        MeroApi.on('recurring:updated',sync);
        sync();
        window.setInterval(()=>{if(document.visibilityState==='visible')sync();},60000);
    });
    const header = document.querySelector('.topbar');

    function updateHeaderShadow() {
        header?.classList.toggle('is-scrolled', window.scrollY > 0);
    }

    function closeDropdown(dropdown, returnFocus = false) {
        const trigger = dropdown.querySelector('[data-dropdown-trigger]');
        const panel = document.getElementById(trigger?.getAttribute('aria-controls') ?? '');

        if (!trigger || !panel) {
            return;
        }

        trigger.setAttribute('aria-expanded', 'false');
        panel.hidden = true;

        if (returnFocus) {
            trigger.focus();
        }
    }

    function closeOpenDropdowns(except = null) {
        document.querySelectorAll('.dropdown [data-dropdown-trigger][aria-expanded="true"]').forEach((trigger) => {
            const dropdown = trigger.closest('.dropdown');

            if (dropdown && dropdown !== except) {
                closeDropdown(dropdown);
            }
        });
    }

    updateHeaderShadow();
    window.addEventListener('scroll', updateHeaderShadow, { passive: true });

    document.addEventListener('click', (event) => {
        const target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        const trigger = target.closest('[data-dropdown-trigger]');

        if (trigger) {
            const dropdown = trigger.closest('.dropdown');
            const panel = document.getElementById(trigger.getAttribute('aria-controls'));

            if (!dropdown || !panel) {
                return;
            }

            const shouldOpen = trigger.getAttribute('aria-expanded') !== 'true';
            closeOpenDropdowns(dropdown);
            trigger.setAttribute('aria-expanded', String(shouldOpen));
            panel.hidden = !shouldOpen;
            return;
        }

        const dialogOpener = target.closest('[data-open-dialog]');

        if (dialogOpener) {
            const dropdown = dialogOpener.closest('.dropdown');

            if (dropdown) {
                closeDropdown(dropdown);
            } else {
                closeOpenDropdowns();
            }

            return;
        }

        const logout = target.closest('[data-logout]');
        if (logout) {
            if (logout.disabled) return;
            logout.disabled = true;
            MeroApi.post('auth/logout', {}).then(result => window.location.assign(result.data.redirect))
                .catch(error => {
                    const networkFailure = error.status === 0 || ['NETWORK_ERROR', 'REQUEST_TIMEOUT'].includes(error.code);
                    const message = networkFailure
                        ? 'Unable to connect. Please try again.'
                        : 'Something went wrong. Please try again.';
                    if (window.MeroToast) window.MeroToast.show(message, 'error');
                    else MeroUi.showToast(message, 'error');
                    logout.disabled = false;
                });
            return;
        }
        const demoAction = target.closest('[data-demo-action]');

        if (demoAction) {
            if (demoAction instanceof HTMLAnchorElement) {
                event.preventDefault();
                closeOpenDropdowns();
            } else if (demoAction.closest('.profile-dropdown')) {
                closeDropdown(demoAction.closest('.profile-dropdown'), true);
            }

            return;
        }

        if (!target.closest('.dropdown')) {
            closeOpenDropdowns();
        }
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape' || document.querySelector('dialog[open]')) {
            return;
        }

        const openTrigger = document.querySelector('.dropdown [data-dropdown-trigger][aria-expanded="true"]');

        if (openTrigger) {
            event.preventDefault();
            closeDropdown(openTrigger.closest('.dropdown'), true);
        }
    });
})();
