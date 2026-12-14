(() => {
    'use strict';

    const shop = document.querySelector('.reward-shop-page');

    if (!shop) {
        return;
    }

    const editorDialog = document.getElementById('reward-editor-dialog');
    const redemptionDialog = document.getElementById('redemption-dialog');
    const rewardForm = document.getElementById('reward-form');
    const rewardImageInput = document.querySelector('[data-reward-image-input]');
    const imageDrop = document.querySelector('[data-image-drop]');
    const imagePreview = document.querySelector('[data-reward-image-preview]');
    const imagePlaceholder = document.querySelector('[data-reward-image-placeholder]');
    const imageFilename = document.querySelector('[data-reward-image-filename]');
    const imageError = document.querySelector('[data-image-error]');
    const removeImageFlag = document.querySelector('[data-remove-image-flag]');
    const formNotice = document.querySelector('[data-reward-form-notice]');
    const rewardEditorTitle = document.getElementById('reward-editor-title');
    const rewardSubmit = document.querySelector('[data-reward-submit]');
    const redemptionImage = document.querySelector('[data-redemption-image]');
    const redemptionPlaceholder = document.querySelector('[data-redemption-placeholder]');
    const redemptionMessage = document.querySelector('[data-redemption-message]');
    const maxImageBytes = 5 * 1024 * 1024;
    const imageTypes = {
        jpg: 'image/jpeg',
        jpeg: 'image/jpeg',
        png: 'image/png',
        webp: 'image/webp',
    };
    let previewObjectUrl = null;
    let imageSelectionToken = 0;
    let feedbackTimeout;
    let selectedRedemption=null;
    const pendingRewardOperations = new Set();
    const pendingUsageOperations = new Set();

    function lockControls(container, activeControl) {
        const previousStates = [...container.querySelectorAll('button, input, select, textarea')]
            .filter((control) => control !== activeControl)
            .map((control) => [control, control.disabled]);
        previousStates.forEach(([control]) => { control.disabled = true; });
        let restored = false;
        return () => {
            if (restored) return;
            restored = true;
            previousStates.forEach(([control, wasDisabled]) => {
                if (control.isConnected) control.disabled = wasDisabled;
            });
        };
    }

    function startActionLoading(button, label) {
        return window.MeroActionLoading?.start(button, label) ?? null;
    }

    function preventDialogCloseWhileLoading(dialog, event) {
        if (dialog.querySelector('[data-action-loading="true"]')) event.preventDefault();
    }
    function requestId(){
        const bytes=crypto.getRandomValues(new Uint8Array(16));bytes[6]=(bytes[6]&15)|64;bytes[8]=(bytes[8]&63)|128;
        const hex=[...bytes].map(value=>value.toString(16).padStart(2,'0')).join('');
        return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;
    }

    function readCurrentBalance() {
        return shop.dataset.pointsBalance === '' ? null : Number(shop.dataset.pointsBalance);
    }

    function showFeedback(message) {
        const feedback = document.querySelector('[data-shop-feedback]');

        if (!feedback) {
            return;
        }

        feedback.textContent = message;
        feedback.hidden = false;
        window.clearTimeout(feedbackTimeout);
        feedbackTimeout = window.setTimeout(() => {
            feedback.hidden = true;
        }, 5000);
    }

    function showShopFailure(failure, operation) {
        const status = Number(failure?.status || 0);
        const networkOrServerError = status === 0 || status >= 500
            || ['NETWORK_ERROR', 'REQUEST_TIMEOUT', 'INVALID_RESPONSE', 'UNEXPECTED_RESPONSE'].includes(failure?.code);
        if (operation === 'redeem' && failure?.code === 'INSUFFICIENT_POINTS') {
            window.MeroToast.show('Insufficient loyalty points.', 'warning');
            return;
        }
        window.MeroToast.show(
            networkOrServerError ? 'Network or server error.'
                : (failure?.message ? `Reward operation failed: ${failure.message}` : 'Reward operation failed.'),
            'error'
        );
    }

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function emptyState(title, message) {
        const state = element('div', 'empty-state shop-empty-state');
        state.append(element('p', 'empty-state__title', title), element('p', 'empty-state__message', message));
        return state;
    }

    function moreIcon() {
        const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        icon.setAttribute('class', 'icon');
        icon.setAttribute('viewBox', '0 0 24 24');
        icon.setAttribute('fill', 'none');
        icon.setAttribute('stroke', 'currentColor');
        icon.setAttribute('stroke-width', '1.8');
        icon.setAttribute('stroke-linecap', 'round');
        icon.setAttribute('stroke-linejoin', 'round');
        icon.setAttribute('aria-hidden', 'true');
        icon.setAttribute('focusable', 'false');
        [5, 12, 19].forEach((x) => {
            const dot = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            dot.setAttribute('cx', String(x));
            dot.setAttribute('cy', '12');
            dot.setAttribute('r', '1');
            icon.append(dot);
        });
        return icon;
    }

    function rewardCard(reward, balance) {
        const card = element('article', 'reward-card');
        card.dataset.rewardCard = '';
        Object.assign(card.dataset, {
            rewardId: String(reward.id),
            rewardRevision: String(reward.revision),
            rewardName: String(reward.name),
            rewardDescription: String(reward.description ?? ''),
            rewardCategory: String(reward.category),
            rewardPrice: String(reward.price),
            rewardImage: String(reward.image_url ?? ''),
            rewardStatus: String(reward.status ?? 'available'),
        });

        const media = element('div', 'reward-card__media');
        if (reward.image_url) {
            const image = element('img', 'reward-card__image');
            image.src = reward.image_url;
            image.alt = reward.name;
            image.loading = 'lazy';
            image.dataset.fallbackImage = '';
            const fallback = element('div', 'reward-image-fallback', 'Image unavailable');
            fallback.hidden = true;
            fallback.setAttribute('aria-hidden', 'true');
            media.append(image, fallback);
        } else {
            const placeholder = element('div', 'reward-image-placeholder');
            placeholder.setAttribute('role', 'img');
            placeholder.setAttribute('aria-label', `No image for ${reward.name}`);
            placeholder.append(element('span', '', 'No image'));
            media.append(placeholder);
        }

        const content = element('div', 'reward-card__content');
        const topline = element('div', 'reward-card__topline');
        topline.append(element('span', 'reward-category', reward.category));
        const menu = element('div', 'reward-menu');
        const menuButton = element('button', 'reward-menu__trigger');
        menuButton.type = 'button';
        menuButton.setAttribute('aria-label', `More actions for ${reward.name}`);
        menuButton.setAttribute('aria-expanded', 'false');
        menuButton.setAttribute('aria-controls', `reward-menu-${reward.id}`);
        menuButton.dataset.rewardMenu = '';
        menuButton.append(moreIcon());
        const menuPanel = element('div', 'reward-menu__panel');
        menuPanel.id = `reward-menu-${reward.id}`;
        menuPanel.hidden = true;
        const edit = element('button', '', 'Edit');
        edit.type = 'button';
        edit.dataset.rewardAction = 'edit';
        const archive = element('button', '', 'Archive');
        archive.type = 'button';
        archive.dataset.rewardAction = 'archive';
        menuPanel.append(edit, archive);
        menu.append(menuButton, menuPanel);
        topline.append(menu);

        content.append(topline, element('h2', 'reward-card__title', reward.name), element('p', 'reward-card__description', reward.description ?? ''));
        const footer = element('div', 'reward-card__footer');
        const price = element('p', 'reward-card__price');
        price.append(document.createTextNode(Number(reward.price).toLocaleString('en-US') + ' '), element('span', '', 'LP'));
        const redeem = element('button', `button ${balance !== null && balance < Number(reward.price) ? 'button--neutral' : 'button--primary'} reward-card__redeem`);
        redeem.type = 'button';
        redeem.dataset.redeemReward = '';
        const archived = reward.status === 'archived';
        const insufficient = balance !== null && balance < Number(reward.price);
        if (archived) {
            redeem.disabled = true;
            redeem.textContent = 'Archived';
        } else if (balance === null) {
            redeem.disabled = true;
            redeem.title = 'Points balance is unavailable';
            redeem.textContent = 'Redeem';
        } else if (insufficient) {
            redeem.setAttribute('aria-label', `View ${reward.name}: not enough Loyalty Points`);
            redeem.textContent = 'Insufficient points';
        } else {
            redeem.textContent = 'Redeem';
        }
        footer.append(price, redeem);
        content.append(footer);
        if (balance === null || insufficient) {
            content.append(element('p', 'reward-card__availability', balance === null
                ? 'Points balance unavailable' : `Need ${(Number(reward.price) - balance).toLocaleString('en-US')} more LP`));
        }
        card.append(media, content);
        return card;
    }

    function formatRedemptionDate(value) {
        if (!value) return 'Not recorded';
        const timezone = document.querySelector('meta[name="user-timezone"]')?.content || 'Asia/Kathmandu';
        const parts = new Intl.DateTimeFormat('en-US', {
            timeZone: timezone, month: 'short', day: 'numeric', year: 'numeric',
            hour: 'numeric', minute: '2-digit', hourCycle: 'h12',
        }).formatToParts(new Date(value));
        const part = (type) => parts.find((item) => item.type === type)?.value ?? '';
        return `${part('month')} ${part('day')}, ${part('year')} · ${part('hour')}:${part('minute')} ${part('dayPeriod')}`;
    }

    function redemptionCard(redemption) {
        const card = element('article', 'my-reward');
        card.dataset.fallbackCard = '';
        card.dataset.redemptionId = String(redemption.id);
        const media = element('div', 'my-reward__image');
        if (redemption.image_url) {
            const image = element('img');
            image.src = redemption.image_url;
            image.alt = redemption.name;
            image.loading = 'lazy';
            image.dataset.fallbackImage = '';
            const fallback = element('div', 'reward-image-fallback', 'Image unavailable');
            fallback.hidden = true;
            fallback.setAttribute('aria-hidden', 'true');
            media.append(image, fallback);
        } else {
            const placeholder = element('div', 'reward-image-placeholder');
            placeholder.setAttribute('role', 'img');
            placeholder.setAttribute('aria-label', `No image for ${redemption.name}`);
            placeholder.append(element('span', '', 'No image'));
            media.append(placeholder);
        }
        const details = element('div', 'my-reward__details');
        details.append(
            element('h2', '', redemption.name),
            element('p', '', `Redeemed ${formatRedemptionDate(redemption.redeemed_at)} · ${Number(redemption.points_spent).toLocaleString('en-US')} LP`),
            element('span', 'usage-status', redemption.usage_status === 'used' ? 'Used' : 'Available to use')
        );
        const use = element('button', 'button button--neutral', 'Mark as Used');
        use.type = 'button';
        use.dataset.markUsed = '';
        use.disabled = redemption.usage_status === 'used';
        card.append(media, details, use);
        return card;
    }

    function ensureEmpty(panel, selector, title, message) {
        let state = panel.querySelector(selector);
        if (!state) {
            state = emptyState(title, message);
            state.dataset.shopEmpty = '';
            panel.append(state);
        }
        return state;
    }

    function renderShopSnapshot(data) {
        const snapshot = data?.snapshot;
        if (!Array.isArray(snapshot?.rewards) || !Array.isArray(snapshot?.redemptions)) {
            throw new Error('Reward data could not be refreshed. Please try again.');
        }
        const balance = Number.isSafeInteger(data.balance) ? data.balance : readCurrentBalance();
        shop.dataset.pointsBalance = balance === null ? '' : String(balance);
        const balanceText = document.querySelector('.shop-balance strong');
        if (balanceText) balanceText.textContent = balance === null ? '— LP' : `${balance.toLocaleString('en-US')} LP`;

        const rewards = snapshot.rewards;
        const grid = document.querySelector('[data-reward-grid]');
        grid.replaceChildren(...rewards.map((reward) => rewardCard(reward, balance)));
        const catalogEmpty = ensureEmpty(
            document.querySelector('[data-shop-panel="available"]'), '[data-catalog-empty]',
            'No rewards available', 'Add a reward to start building your personal catalog.'
        );
        catalogEmpty.hidden = rewards.length > 0;
        filterRewards();

        const myPanel = document.querySelector('[data-shop-panel="my-rewards"]');
        let myList = myPanel.querySelector('.my-rewards-list');
        const myEmpty = ensureEmpty(myPanel, '.shop-empty-state', 'No redeemed rewards', 'Rewards you redeem will appear here when redemption is connected.');
        if (snapshot.redemptions.length > 0) {
            myList ??= element('div', 'my-rewards-list');
            myList.replaceChildren(...snapshot.redemptions.map(redemptionCard));
            if (!myList.isConnected) myPanel.insertBefore(myList, myEmpty);
            myEmpty.remove();
        } else {
            myList?.remove();
            myEmpty.hidden = false;
        }

        const historyPanel = document.querySelector('[data-shop-panel="history"]');
        let historyWrap = historyPanel.querySelector('.shop-history-wrap');
        const historyEmpty = ensureEmpty(historyPanel, '.shop-empty-state', 'No redemption history', 'Completed redemptions will appear here when they are saved.');
        if (snapshot.redemptions.length > 0) {
            if (!historyWrap) {
                historyWrap = element('div', 'shop-history-wrap');
                const table = element('table', 'shop-history-table');
                const head = document.createElement('thead');
                const headerRow = document.createElement('tr');
                ['Date and time', 'Reward', 'Points spent', 'Redemption status'].forEach((label) => {
                    const cell = element('th', '', label);
                    cell.scope = 'col';
                    headerRow.append(cell);
                });
                head.append(headerRow);
                table.append(head, document.createElement('tbody'));
                historyWrap.append(table);
                historyPanel.insertBefore(historyWrap, historyEmpty);
            }
            const body = historyWrap.querySelector('tbody');
            body.replaceChildren(...snapshot.redemptions.map((redemption) => {
                const row = document.createElement('tr');
                row.append(element('td', '', formatRedemptionDate(redemption.redeemed_at)));
                const rewardCell = document.createElement('td');
                const reward = element('span', 'shop-history-reward');
                if (redemption.image_url) {
                    const image = element('img');
                    image.src = redemption.image_url;
                    image.alt = '';
                    image.loading = 'lazy';
                    image.dataset.fallbackImage = '';
                    const fallback = element('span', 'reward-image-fallback', '—');
                    fallback.hidden = true;
                    reward.append(image, fallback);
                } else {
                    const placeholder = element('span', 'reward-image-placeholder', '—');
                    placeholder.setAttribute('aria-hidden', 'true');
                    reward.append(placeholder);
                }
                reward.append(document.createTextNode(redemption.reward_name));
                rewardCell.append(reward);
                row.append(rewardCell, element('td', '', `${Number(redemption.points_spent).toLocaleString('en-US')} LP`), element('td', '', redemption.status));
                return row;
            }));
            historyEmpty.remove();
        } else {
            historyWrap?.remove();
            historyEmpty.hidden = false;
        }
        attachImageFallbacks();
    }

    function closeRewardMenus(except = null) {
        document.querySelectorAll('[data-reward-menu]').forEach((button) => {
            const menu = document.getElementById(button.getAttribute('aria-controls'));

            if (button !== except && menu) {
                button.setAttribute('aria-expanded', 'false');
                menu.hidden = true;
            }
        });
    }

    function clearImageError() {
        imageError.textContent = '';
        imageError.hidden = true;
        rewardImageInput.removeAttribute('aria-invalid');
    }

    function setImageError(message) {
        imageError.textContent = message;
        imageError.hidden = false;
        rewardImageInput.setAttribute('aria-invalid', 'true');
    }

    function revokePreviewUrl() {
        if (previewObjectUrl !== null) {
            URL.revokeObjectURL(previewObjectUrl);
            previewObjectUrl = null;
        }
    }

    function displayPreview(source, filename, isObjectUrl = false) {
        revokePreviewUrl();
        previewObjectUrl = isObjectUrl ? source : null;
        imagePreview.src = source;
        imagePreview.hidden = false;
        imagePlaceholder.hidden = true;
        imageFilename.textContent = filename;
        removeImageFlag.value = '0';
        document.querySelector('[data-remove-image]').disabled = false;
    }

    function clearImagePreview(markRemoved = true) {
        imageSelectionToken += 1;
        revokePreviewUrl();
        imagePreview.removeAttribute('src');
        imagePreview.hidden = true;
        imagePlaceholder.hidden = false;
        imageFilename.textContent = 'No image selected';
        rewardImageInput.value = '';
        removeImageFlag.value = markRemoved && rewardForm.elements.reward_id.value !== '' ? '1' : '0';
        document.querySelector('[data-remove-image]').disabled = true;
        clearImageError();
    }

    function resetRewardEditor() {
        revokePreviewUrl();
        rewardForm.reset();
        rewardForm.elements.reward_id.value = '';
        removeImageFlag.value = '0';
        imagePreview.removeAttribute('src');
        imagePreview.hidden = true;
        imagePlaceholder.hidden = false;
        imageFilename.textContent = 'No image selected';
        rewardImageInput.value = '';
        document.querySelector('[data-remove-image]').disabled = true;
        rewardEditorTitle.textContent = 'Add Reward';
        rewardSubmit.textContent = 'Add Reward';
        formNotice.textContent = '';
        formNotice.hidden = true;
        clearImageError();
    }

    function openRewardEditor(card = null) {
        if (card && pendingRewardOperations.has(String(card.dataset.rewardId))) return;
        resetRewardEditor();

        if (card) {
            rewardEditorTitle.textContent = 'Edit Reward';
            rewardSubmit.textContent = 'Save changes';
            rewardForm.elements.reward_id.value = card.dataset.rewardId;
            rewardForm.elements.revision.value = card.dataset.rewardRevision;
            rewardForm.elements.name.value = card.dataset.rewardName;
            rewardForm.elements.description.value = card.dataset.rewardDescription;
            rewardForm.elements.price.value = card.dataset.rewardPrice;
            rewardForm.elements.category.value = card.dataset.rewardCategory;
            rewardForm.elements.status.value = card.dataset.rewardStatus;

            if (card.dataset.rewardImage !== '') {
                displayPreview(card.dataset.rewardImage, 'Existing reward image');
            }
        }

        editorDialog.showModal();
    }

    async function selectImage(file) {
        clearImageError();

        if (!file) {
            return;
        }

        const selectionToken = ++imageSelectionToken;
        const extension = file.name.split('.').pop().toLowerCase();
        const expectedType = imageTypes[extension];
        const typeMatches = file.type === '' || file.type === expectedType;

        if (!expectedType || !typeMatches) {
            rewardImageInput.value = '';
            setImageError('Choose a JPG, PNG, or WebP image. SVG and other file types are not supported.');
            return;
        }

        if (file.size > maxImageBytes) {
            rewardImageInput.value = '';
            setImageError('The selected image is larger than 5 MB. Choose a smaller file.');
            return;
        }

        let signatureValid = false;

        try {
            const bytes = new Uint8Array(await file.slice(0, 12).arrayBuffer());
            const isJpeg = extension === 'jpg' || extension === 'jpeg'
                ? bytes[0] === 0xff && bytes[1] === 0xd8 && bytes[2] === 0xff
                : false;
            const isPng = extension === 'png'
                ? bytes[0] === 0x89 && bytes[1] === 0x50 && bytes[2] === 0x4e && bytes[3] === 0x47
                    && bytes[4] === 0x0d && bytes[5] === 0x0a && bytes[6] === 0x1a && bytes[7] === 0x0a
                : false;
            const isWebp = extension === 'webp'
                ? String.fromCharCode(...bytes.slice(0, 4)) === 'RIFF'
                    && String.fromCharCode(...bytes.slice(8, 12)) === 'WEBP'
                : false;
            signatureValid = isJpeg || isPng || isWebp;
        } catch {
            if (selectionToken === imageSelectionToken) {
                rewardImageInput.value = '';
                setImageError('The selected file could not be read. Choose a different image.');
            }
            return;
        }

        if (selectionToken !== imageSelectionToken) {
            return;
        }

        if (!signatureValid) {
            rewardImageInput.value = '';
            setImageError('The file contents do not match a supported image format.');
            return;
        }

        const objectUrl = URL.createObjectURL(file);
        displayPreview(objectUrl, file.name, true);
    }

    function showBrokenImageFallback(image) {
        image.hidden = true;
        const fallback = image.parentElement?.querySelector('.reward-image-fallback');

        if (fallback) {
            fallback.hidden = false;
        }
    }

    function attachImageFallbacks() {
        document.querySelectorAll('[data-fallback-image]').forEach((image) => {
            if (image.complete && image.naturalWidth === 0) {
                showBrokenImageFallback(image);
            }
        });
    }

    function selectShopTab(tab) {
        const tabName = tab.dataset.shopTab;

        document.querySelectorAll('[data-shop-tab]').forEach((item) => {
            const selected = item === tab;
            item.classList.toggle('is-active', selected);
            item.setAttribute('aria-selected', String(selected));
            item.tabIndex = selected ? 0 : -1;
        });

        document.querySelectorAll('[data-shop-panel]').forEach((panel) => {
            panel.hidden = panel.dataset.shopPanel !== tabName;
        });
    }

    function filterRewards() {
        const query = document.querySelector('[data-reward-search]').value.trim().toLocaleLowerCase();
        const category = document.querySelector('[data-reward-category]').value;
        const cards = [...document.querySelectorAll('[data-reward-card]')];
        let visibleCount = 0;

        cards.forEach((card) => {
            const text = `${card.dataset.rewardName} ${card.dataset.rewardDescription} ${card.dataset.rewardCategory}`.toLocaleLowerCase();
            const visible = text.includes(query) && (category === '' || card.dataset.rewardCategory === category);
            card.hidden = !visible;
            visibleCount += Number(visible);
        });

        const noMatches = document.querySelector('[data-filter-empty]');

        if (noMatches) {
            noMatches.hidden = cards.length === 0 || visibleCount !== 0;
        }
    }

    function openRedemption(card) {
        const rewardId = String(card.dataset.rewardId);
        if (pendingRewardOperations.has(rewardId)) return;
        selectedRedemption={id:card.dataset.rewardId,price:Number(card.dataset.rewardPrice),revision:Number(card.dataset.rewardRevision),request_id:requestId()};
        const name = card.dataset.rewardName;
        const price = Number(card.dataset.rewardPrice);
        const nameElement = document.querySelector('[data-redemption-name]');
        const priceElement = document.querySelector('[data-redemption-price]');
        const currentBalance = document.querySelector('[data-redemption-balance]');
        const remainingBalance = document.querySelector('[data-redemption-remaining]');
        const confirmButton = document.querySelector('[data-confirm-redemption]');
        const imageSource = card.dataset.rewardImage;
        const balance = readCurrentBalance();
        const hasInsufficientBalance = balance !== null && balance < price;

        nameElement.textContent = name;
        priceElement.textContent = `${price.toLocaleString()} LP`;
        currentBalance.textContent = balance === null ? '— LP' : `${balance.toLocaleString()} LP`;
        remainingBalance.textContent = balance === null || hasInsufficientBalance
            ? '— LP'
            : `${(balance - price).toLocaleString()} LP`;
        redemptionMessage.textContent = balance === null
            ? 'Your balance cannot be checked because Loyalty Points are not connected.'
            : hasInsufficientBalance
                ? `You need ${(price - balance).toLocaleString()} more LP.`
                : 'Confirm to redeem this reward and deduct its points.';
        confirmButton.disabled = balance===null||hasInsufficientBalance;
        if (hasInsufficientBalance) {
            window.MeroToast.show('Insufficient loyalty points.', 'warning');
        }

        if (imageSource !== '') {
            redemptionImage.src = imageSource;
            redemptionImage.alt = name;
            redemptionImage.hidden = false;
            redemptionPlaceholder.hidden = true;
        } else {
            redemptionImage.removeAttribute('src');
            redemptionImage.alt = '';
            redemptionImage.hidden = true;
            redemptionPlaceholder.hidden = false;
        }

        redemptionDialog.showModal();
    }

    document.querySelectorAll('[data-shop-tab]').forEach((tab) => {
        tab.addEventListener('click', () => selectShopTab(tab));
        tab.addEventListener('keydown', (event) => {
            if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') {
                return;
            }

            event.preventDefault();
            const tabs = [...document.querySelectorAll('[data-shop-tab]')];
            const offset = event.key === 'ArrowRight' ? 1 : -1;
            const nextTab = tabs[(tabs.indexOf(tab) + offset + tabs.length) % tabs.length];
            selectShopTab(nextTab);
            nextTab.focus();
        });
    });

    document.querySelector('[data-reward-search]').addEventListener('input', filterRewards);
    document.querySelector('[data-reward-category]').addEventListener('change', filterRewards);

    document.querySelector('[data-open-reward-editor]').addEventListener('click', () => openRewardEditor());
    document.querySelectorAll('[data-close-reward-dialog]').forEach((button) => {
        button.addEventListener('click', () => editorDialog.close());
    });
    document.querySelectorAll('[data-close-redemption]').forEach((button) => {
        button.addEventListener('click', () => redemptionDialog.close());
    });

    editorDialog.addEventListener('close', resetRewardEditor);
    editorDialog.addEventListener('cancel', (event) => preventDialogCloseWhileLoading(editorDialog, event));
    redemptionDialog.addEventListener('cancel', (event) => preventDialogCloseWhileLoading(redemptionDialog, event));
    rewardImageInput.addEventListener('change', () => {
        void selectImage(rewardImageInput.files[0]);
    });
    imageDrop.addEventListener('dragover', (event) => {
        event.preventDefault();
        imageDrop.classList.add('is-dragging');
    });
    imageDrop.addEventListener('dragleave', (event) => {
        if (!imageDrop.contains(event.relatedTarget)) {
            imageDrop.classList.remove('is-dragging');
        }
    });
    imageDrop.addEventListener('drop', (event) => {
        event.preventDefault();
        imageDrop.classList.remove('is-dragging');
        const file = event.dataTransfer.files[0];
        if (!file) return;

        try {
            const transfer = new DataTransfer();
            transfer.items.add(file);
            rewardImageInput.files = transfer.files;
            if (rewardImageInput.files.length !== 1) throw new Error('Dropped image was not attached.');
        } catch {
            rewardImageInput.value = '';
            setImageError('This browser could not attach the dropped image. Choose it using the image picker instead.');
            window.MeroToast.show('Image could not be attached. Choose it using the image picker instead.', 'error');
            return;
        }

        void selectImage(file);
    });
    imagePreview.addEventListener('error', () => {
        imagePreview.hidden = true;
        imagePlaceholder.hidden = false;
        if (previewObjectUrl !== null) {
            revokePreviewUrl();
            rewardImageInput.value = '';
            imageFilename.textContent = 'No image selected';
            document.querySelector('[data-remove-image]').disabled = true;
            setImageError('This image could not be previewed. Choose a different image.');
        } else {
            setImageError('The existing image could not be displayed. Replace or remove it before saving.');
        }
    });
    redemptionImage.addEventListener('error', () => showBrokenImageFallback(redemptionImage), { once: true });

    document.querySelector('[data-replace-image]').addEventListener('click', () => rewardImageInput.click());
    document.querySelector('[data-remove-image]').addEventListener('click', () => clearImagePreview());
    rewardForm.addEventListener('submit', async (event) => {
        event.preventDefault();

        if (!rewardForm.reportValidity() || !imageError.hidden) {
            return;
        }

        const creating = rewardForm.elements.reward_id.value === '';
        const rewardId = creating ? 'new-reward' : String(rewardForm.elements.reward_id.value);
        if (pendingRewardOperations.has(rewardId)) return;
        const loading = startActionLoading(rewardSubmit, creating ? 'Adding reward...' : 'Saving changes...');
        if (!loading) return;
        const formData = new FormData(rewardForm);
        pendingRewardOperations.add(rewardId);
        const restoreControls = lockControls(editorDialog, rewardSubmit);
        try {
            const result = await MeroApi.post('shop/save', formData);
            renderShopSnapshot(result.data);
            loading.finish();
            restoreControls();
            editorDialog.close();
            window.MeroToast.show(creating ? 'Reward added successfully.' : 'Reward updated successfully.', 'success');
            MeroApi.emit('reward:updated');
        } catch (error) {
            formNotice.textContent = error.message;
            formNotice.hidden = false;
            showShopFailure(error, 'save');
        } finally {
            loading.finish();
            restoreControls();
            pendingRewardOperations.delete(rewardId);
        }
    });
    document.querySelector('[data-confirm-redemption]').addEventListener('click', async (event) => {
        const button = event.currentTarget;
        const redemption = selectedRedemption;
        if (button.disabled || !redemption) return;
        const rewardId = String(redemption.id);
        if (pendingRewardOperations.has(rewardId)) return;
        const loading = startActionLoading(button, 'Redeeming reward...');
        if (!loading) return;
        pendingRewardOperations.add(rewardId);
        const restoreDialogControls = lockControls(redemptionDialog, button);
        const rewardCard = [...document.querySelectorAll('[data-reward-card]')]
            .find((card) => String(card.dataset.rewardId) === rewardId);
        const restoreRewardControls = rewardCard ? lockControls(rewardCard, null) : () => {};
        try {
            const result = await MeroApi.post('shop/redeem', redemption);
            renderShopSnapshot(result.data);
            loading.finish();
            restoreDialogControls();
            restoreRewardControls();
            redemptionDialog.close();
            selectedRedemption = null;
            window.MeroToast.show('Reward redeemed successfully.', 'success');
            MeroApi.emit('reward:redeemed');
        } catch (error) {
            redemptionMessage.textContent = error.message;
            showShopFailure(error, 'redeem');
        } finally {
            loading.finish();
            restoreDialogControls();
            restoreRewardControls();
            pendingRewardOperations.delete(rewardId);
        }
    });

    shop.addEventListener('click', async (event) => {
        const target = event.target;

        if (!(target instanceof Element)) {
            return;
        }

        const menuButton = target.closest('[data-reward-menu]');

        if (menuButton) {
            const menu = document.getElementById(menuButton.getAttribute('aria-controls'));
            const shouldOpen = menuButton.getAttribute('aria-expanded') !== 'true';
            closeRewardMenus(menuButton);
            menuButton.setAttribute('aria-expanded', String(shouldOpen));
            menu.hidden = !shouldOpen;
            return;
        }

        const action = target.closest('[data-reward-action]');

        if (action) {
            const card = action.closest('[data-reward-card]');

            if (action.dataset.rewardAction === 'edit') {
                closeRewardMenus();
                openRewardEditor(card);
            } else {
                const rewardId = String(card.dataset.rewardId);
                if (action.disabled || pendingRewardOperations.has(rewardId)) return;
                const loading = startActionLoading(action, 'Archiving reward...');
                if (!loading) return;
                pendingRewardOperations.add(rewardId);
                const restoreCardControls = lockControls(card, action);
                try {
                    const result = await MeroApi.post('shop/archive', {id:card.dataset.rewardId,revision:Number(card.dataset.rewardRevision)});
                    renderShopSnapshot(result.data);
                    window.MeroToast.show('Reward archived successfully.', 'success');
                    MeroApi.emit('reward:updated');
                } catch (error) {
                    showFeedback(error.message);
                    showShopFailure(error, 'archive');
                } finally {
                    loading.finish();
                    restoreCardControls();
                    pendingRewardOperations.delete(rewardId);
                }
            }
            return;
        }

        const redeemButton = target.closest('[data-redeem-reward]');

        if (redeemButton && !redeemButton.disabled) {
            openRedemption(redeemButton.closest('[data-reward-card]'));
            return;
        }

        if (target.closest('[data-mark-used]')) {
            const button = target.closest('[data-mark-used]');
            const card = button.closest('[data-redemption-id]');
            const redemptionId = String(card.dataset.redemptionId);
            if (button.disabled || pendingUsageOperations.has(redemptionId)) return;
            const loading = startActionLoading(button, 'Marking as used...');
            if (!loading) return;
            pendingUsageOperations.add(redemptionId);
            const restoreCardControls = lockControls(card, button);
            try {
                const result = await MeroApi.post('shop/use', {id: redemptionId});
                renderShopSnapshot(result.data);
                window.MeroToast.show('Reward updated successfully.', 'success');
                MeroApi.emit('reward:updated');
            } catch (error) {
                showFeedback(error.message);
                showShopFailure(error, 'use');
            } finally {
                loading.finish();
                restoreCardControls();
                pendingUsageOperations.delete(redemptionId);
            }
            return;
        }

        if (!target.closest('.reward-menu')) {
            closeRewardMenus();
        }
    });

    document.addEventListener('click', (event) => {
        if (!shop.contains(event.target)) {
            closeRewardMenus();
        }
    });

    document.addEventListener('error', (event) => {
        const image = event.target;

        if (image instanceof HTMLImageElement && image.matches('[data-fallback-image]')) {
            showBrokenImageFallback(image);
        }
    }, true);

    attachImageFallbacks();
    document.querySelector('[data-remove-image]').disabled = true;
    window.addEventListener('pagehide', revokePreviewUrl);
})();
