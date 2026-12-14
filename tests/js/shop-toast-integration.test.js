'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const shopScript = read('public/assets/js/reward-shop.js');
const routes = read('app/Api/routes.php');

test('Shop loads the shared toast assets through the existing authenticated page shell', () => {
    const head = read('app/Views/partials/document-head.php');
    const controller = read('public/index.php');
    assert.match(head, /logoutToastNotificationsEnabled[\s\S]*toast-notifications\.css/);
    assert.match(head, /logoutToastNotificationsEnabled[\s\S]*toast-notifications\.js/);
    assert.match(controller, /\$logoutToastNotificationsEnabled\s*=\s*true/);
    assert.match(read('app/Views/shop.php'), /js\/reward-shop\.js/);
});

test('Supported Shop mutations return current server data for in-place rendering', () => {
    assert.match(routes, /if\(\$operation!=='list'\)\$data\['snapshot'\]=\$shop->snapshot\(\)/);
    assert.match(shopScript, /function renderShopSnapshot\(data\)/);
    assert.match(shopScript, /rewards\.map\(\(reward\) => rewardCard\(reward, balance\)\)/);
    assert.match(shopScript, /Number\.isSafeInteger\(data\.balance\)/);
    assert.doesNotMatch(shopScript, /window\.location\.reload/);
});

test('Reward operation toasts follow successful API calls and preserve balance and error handling', () => {
    const operations = [
        ["await MeroApi.post('shop/save'", 'Reward added successfully.', 'Reward updated successfully.'],
        ["await MeroApi.post('shop/redeem'", 'Reward redeemed successfully.'],
        ["await MeroApi.post('shop/archive'", 'Reward archived successfully.'],
        ["await MeroApi.post('shop/use'", 'Reward updated successfully.'],
    ];
    for (const [request, ...messages] of operations) {
        const requestIndex = shopScript.indexOf(request);
        assert.notEqual(requestIndex, -1, `missing supported request ${request}`);
        for (const message of messages) {
            assert.ok(shopScript.indexOf(message, requestIndex) > requestIndex, `${message} must follow ${request}`);
        }
    }
    assert.match(shopScript, /Insufficient loyalty points\./);
    assert.match(shopScript, /Reward operation failed/);
    assert.match(shopScript, /Network or server error\./);
    assert.match(shopScript, /rewardForm\.reportValidity\(\)/);
    assert.match(shopScript, /redemptionDialog\.showModal\(\)/);
    assert.match(shopScript, /emit\('reward:redeemed'\)/);
});
