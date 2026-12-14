'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const view = read('app/Views/shop.php');
const shop = read('public/assets/js/reward-shop.js');

test('Shop loads the versioned shared loading utility and styles before its controller', () => {
    assert.match(view, /js\/action-loading\.js\?v=/);
    assert.match(view, /css\/action-loading\.css\?v=/);
    const scripts = view.slice(view.indexOf('$pageScripts ='), view.indexOf('];', view.indexOf('$pageScripts =')));
    assert.ok(scripts.indexOf('js/action-loading.js') < scripts.indexOf('js/reward-shop.js'));
});

test('supported Shop actions start the requested loading labels before their existing API calls', () => {
    const flows = [
        { marker: "rewardForm.addEventListener('submit'", request: "await MeroApi.post('shop/save'", labels: ['Adding reward...', 'Saving changes...'] },
        { marker: "document.querySelector('[data-confirm-redemption]').addEventListener", request: "await MeroApi.post('shop/redeem'", labels: ['Redeeming reward...'] },
        { marker: "if (action.dataset.rewardAction === 'edit')", request: "await MeroApi.post('shop/archive'", labels: ['Archiving reward...'] },
        { marker: "if (target.closest('[data-mark-used]'))", request: "await MeroApi.post('shop/use'", labels: ['Marking as used...'] },
    ];

    for (const flow of flows) {
        const start = shop.indexOf(flow.marker);
        const end = shop.indexOf(flow.request, start);
        assert.ok(start >= 0 && end > start, `missing request flow: ${flow.request}`);
        const body = shop.slice(start, end);
        assert.ok(body.includes('startActionLoading('), `loading should begin before ${flow.request}`);
        for (const label of flow.labels) assert.ok(body.includes(label), `missing label ${label}`);
        const operationEnd = shop.indexOf('\n        }', end);
        assert.match(shop.slice(end, operationEnd + 10), /renderShopSnapshot\(result\.data\)/);
    }
});

test('duplicate reward operations and redemptions are guarded and pending dialog actions cannot be dismissed', () => {
    assert.match(shop, /const pendingRewardOperations = new Set\(\)/);
    assert.match(shop, /pendingRewardOperations\.has\(rewardId\)/);
    assert.match(shop, /pendingRewardOperations\.add\(rewardId\)/);
    assert.match(shop, /pendingRewardOperations\.delete\(rewardId\)/);
    assert.match(shop, /const redemption = selectedRedemption/);
    assert.match(shop, /MeroApi\.post\('shop\/redeem', redemption\)/);
    assert.match(shop, /redemptionDialog\.addEventListener\('cancel'/);
    assert.match(shop, /preventDialogCloseWhileLoading/);
    assert.match(shop, /const pendingUsageOperations = new Set\(\)/);
});

test('all Shop mutations keep confirmed server balance rendering and clear loading after errors', () => {
    assert.equal((shop.match(/MeroApi\.post\('shop\/(?:save|redeem|archive|use)'/g) || []).length, 4);
    assert.match(shop, /Number\.isSafeInteger\(data\.balance\)/);
    assert.match(shop, /finally \{[\s\S]*loading\.finish\(\);[\s\S]*pendingRewardOperations\.delete\(rewardId\)/);
    assert.match(shop, /finally \{[\s\S]*loading\.finish\(\);[\s\S]*pendingUsageOperations\.delete\(redemptionId\)/);
    assert.match(shop, /showShopFailure\(error, 'redeem'\)/);
    assert.match(shop, /INSUFFICIENT_POINTS/);
});
