'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const test = require('node:test');
const vm = require('node:vm');

const root = path.join(__dirname, '../..');
const read = (file) => fs.readFileSync(path.join(root, file), 'utf8');
const script = read('public/assets/js/reward-shop.js');
const shop = read('app/Support/Shop.php');
const images = read('app/Support/RewardImages.php');
const view = read('app/Views/shop.php');

test('drag-and-drop assigns the selected file to the multipart form before previewing it', () => {
    const start = script.indexOf("imageDrop.addEventListener('drop'");
    const end = script.indexOf("imagePreview.addEventListener('error'", start);
    const dropHandler = script.slice(start, end);
    const addFile = dropHandler.indexOf('transfer.items.add(file)');
    const assignFile = dropHandler.indexOf('rewardImageInput.files = transfer.files');
    const preview = dropHandler.indexOf('void selectImage(file)');

    assert.ok(start >= 0 && end > start);
    assert.ok(addFile >= 0 && assignFile > addFile && preview > assignFile);
    assert.match(dropHandler, /new DataTransfer\(\)/);
    assert.match(dropHandler, /rewardImageInput\.files\.length !== 1/);
    assert.match(dropHandler, /choose it using the image picker instead/i);
});

test('drop handler passes the attached file to preview and reports unsupported DataTransfer', () => {
    const handlerMatch = script.match(/imageDrop\.addEventListener\('drop', \(event\) => \{([\s\S]*?)\n\s*\}\);/);
    assert.ok(handlerMatch, 'drop listener should be present');

    function runDrop({ dataTransferSupported = true } = {}) {
        const calls = { prevented: false, removedDragging: false, selected: null, error: null, toasts: [] };
        const file = { name: 'jacket.png', size: 64 };
        const input = {
            files: [],
            value: 'jacket.png',
        };
        const context = {
            imageDrop: { classList: { remove: () => { calls.removedDragging = true; } } },
            rewardImageInput: input,
            setImageError: (message) => { calls.error = message; },
            selectImage: (selected) => { calls.selected = selected; },
            window: { MeroToast: { show: (message, type) => calls.toasts.push({ message, type }) } },
            DataTransfer: class {
                constructor() {
                    if (!dataTransferSupported) throw new Error('unsupported');
                    this.files = [];
                    this.items = { add: (item) => this.files.push(item) };
                }
            },
        };
        const handler = vm.runInNewContext(`(event) => {${handlerMatch[1]}\n}`, context);
        handler({
            preventDefault: () => { calls.prevented = true; },
            dataTransfer: { files: [file] },
        });
        return { calls, file, input };
    }

    const supported = runDrop();
    assert.equal(supported.calls.prevented, true);
    assert.equal(supported.calls.removedDragging, true);
    assert.equal(supported.input.files[0], supported.file);
    assert.equal(supported.calls.selected, supported.file);
    assert.equal(supported.calls.error, null);
    assert.equal(supported.calls.toasts.length, 0);

    const unsupported = runDrop({ dataTransferSupported: false });
    assert.equal(unsupported.calls.selected, null);
    assert.equal(unsupported.input.value, '');
    assert.match(unsupported.calls.error, /choose it using the image picker/i);
    assert.equal(unsupported.calls.toasts[0].type, 'error');
});

test('multipart submission persists the uploaded file key and returns a private image URL', () => {
    assert.match(script, /new FormData\(rewardForm\)/);
    assert.match(script, /MeroApi\.post\('shop\/save', formData\)/);
    assert.match(shop, /RewardImages::store\(\$this->user,\$files\['image'\]\)/);
    assert.match(shop, /'image_key'=>\$key/);
    assert.match(shop, /\$row\['image_key'\]===null\?'':app_url\('image\.php\?image='/);
    assert.match(images, /\.runtime\/reward-images\//);
    assert.match(read('public/image.php'), /ApiSecurity::requireAuthenticatedUser\(\)/);
});

test('SSR and AJAX cards render image URLs and reserve No image for rewards with no URL', () => {
    assert.match(view, /\$rewardImage = \(string\) \(\$reward\['image_url'\] \?\? ''\)/);
    assert.match(view, /if \(\$rewardImage !== ''\):[\s\S]*?src="<\?= e\(\$rewardImage\) \?>"[\s\S]*?else:/);
    assert.match(view, /<span>No image<\/span>/);
    assert.match(script, /if \(reward\.image_url\) \{[\s\S]*?image\.src = reward\.image_url;[\s\S]*?\} else \{[\s\S]*?No image/);
    assert.match(script, /function showBrokenImageFallback\(image\)/);
});
