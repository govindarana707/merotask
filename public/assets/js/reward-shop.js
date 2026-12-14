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
        void selectImage(event.dataTransfer.files[0]);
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

        if(rewardSubmit.disabled)return;rewardSubmit.disabled=true;
        try{await MeroApi.post('shop/save',new FormData(rewardForm));MeroApi.emit('reward:updated');window.location.reload();}
        catch(error){formNotice.textContent=error.message;formNotice.hidden=false;rewardSubmit.disabled=false;}
    });
    document.querySelector('[data-confirm-redemption]').addEventListener('click',async(event)=>{
        const button=event.currentTarget;if(button.disabled||!selectedRedemption)return;button.disabled=true;
        try{await MeroApi.post('shop/redeem',selectedRedemption);MeroApi.emit('reward:redeemed');window.location.reload();}
        catch(error){redemptionMessage.textContent=error.message;button.disabled=false;}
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
            closeRewardMenus();

            if (action.dataset.rewardAction === 'edit') {
                openRewardEditor(card);
            } else {
                if(action.disabled)return;action.disabled=true;
                try{await MeroApi.post('shop/archive',{id:card.dataset.rewardId,revision:Number(card.dataset.rewardRevision)});MeroApi.emit('reward:updated');window.location.reload();}
                catch(error){showFeedback(error.message);action.disabled=false;}
            }
            return;
        }

        const redeemButton = target.closest('[data-redeem-reward]');

        if (redeemButton && !redeemButton.disabled) {
            openRedemption(redeemButton.closest('[data-reward-card]'));
            return;
        }

        if (target.closest('[data-mark-used]')) {
            const button=target.closest('[data-mark-used]');if(button.disabled)return;button.disabled=true;
            try{await MeroApi.post('shop/use',{id:button.closest('[data-redemption-id]').dataset.redemptionId});MeroApi.emit('reward:updated');window.location.reload();}
            catch(error){showFeedback(error.message);button.disabled=false;}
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
