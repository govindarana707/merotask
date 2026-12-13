const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/assets/js/task-import.js'), 'utf8');
function setup() {
    const elements = new Map();
    let focused;
    function element(id) {
        if (!elements.has(id)) {
            const node = new EventTarget();
            Object.assign(node, {id, hidden:false, disabled:false, value:'', textContent:'', files:[],
                classList:{add(){},remove(){}}, contains(){return false;},
                focus(){focused=id;}, click(){this.dispatchEvent(new Event('click'));},
                showModal(){this.open=true;}, close(){this.open=false;this.dispatchEvent(new Event('close'));},
                querySelectorAll(){return [element('cancel')];}});
            elements.set(id,node);
        }
        return elements.get(id);
    }
    vm.runInNewContext(source,{document:{getElementById:element}});
    element('task-import-open').click();
    return {element, focus:()=>focused, select(files){const input=element('task-import-file'); input.files=files; input.dispatchEvent(new Event('change'));}, drop(files){const event=new Event('drop',{cancelable:true}); Object.defineProperty(event,'dataTransfer',{value:{files}}); element('task-import-drop').dispatchEvent(event);}};
}

test('local file selection accepts supported metadata and rejects invalid replacements', () => {
    const {element,select,drop} = setup();
    const preview=element('task-import-preview');
    assert.equal(preview.disabled,true);
    for (const [file,message] of [[{name:'image.png',size:10},'Excel'],[{name:'empty.csv',size:0},'empty'],[{name:'large.xlsx',size:6*1024*1024},'5 MB']]) {
        select([file]); assert.match(element('task-import-error').textContent,new RegExp(message)); assert.equal(preview.disabled,true);
    }
    drop([{name:'schedule.xlsx',size:2048}]);
    assert.equal(preview.disabled,false);
    assert.equal(element('task-import-filename').textContent,'schedule.xlsx');
    assert.equal(element('task-import-filesize').textContent,'2.0 KB');
    select([{name:'invalid.txt',size:20}]);
    assert.match(element('task-import-error').textContent,/Previous selection retained/);
    assert.equal(element('task-import-filename').textContent,'schedule.xlsx');
    select([{name:'monthly.CSV',size:1024}]);
    preview.click();
    assert.equal(element('task-import-preview-stage').hidden,false);
    assert.match(element('task-import-preview-source').textContent,/monthly\.CSV.*fictional examples/);
    element('task-import-back').click();
    element('task-import-remove').click();
    assert.equal(preview.disabled,true);
    assert.equal(element('task-import-selected').hidden,true);
});

test('sample preview and cancellation never require a file or modify tasks', () => {
    const {element,focus} = setup();
    element('task-import-example').click();
    assert.equal(element('task-import-preview-stage').hidden,false);
    assert.match(element('task-import-preview-source').textContent,/No file was analyzed/);
    element('cancel').click();
    assert.equal(element('task-import-dialog').open,false);
    assert.equal(element('task-import-preview').disabled,true);
    assert.equal(focus(),'task-import-open');
});
