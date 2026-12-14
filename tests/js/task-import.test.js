const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/assets/js/task-import.js'), 'utf8');
function setup() {
    const elements = new Map();
    const requests=[],events=[];
    let focused;
    function element(id) {
        if (!elements.has(id)) {
            const node = new EventTarget();
            Object.assign(node, {id, hidden:false, disabled:false, value:'', textContent:'', files:[],
                classList:{add(){},remove(){}}, dataset:{},children:[], contains(){return false;},
                append(...nodes){this.children.push(...nodes);},replaceChildren(...nodes){this.children=nodes;},
                focus(){focused=id;}, click(){this.dispatchEvent(new Event('click'));},
                showModal(){this.open=true;}, close(){this.open=false;this.dispatchEvent(new Event('close'));},
                querySelectorAll(){return [element('cancel')];}});
            elements.set(id,node);
        }
        return elements.get(id);
    }
    class FormDataStub {constructor(){this.values=new Map();}append(key,value){this.values.set(key,value);}get(key){return this.values.get(key);}}
    vm.runInNewContext(source,{document:{getElementById:element,createElement:(tag)=>element('created-'+tag+'-'+elements.size)},FormData:FormDataStub,
        MeroApi:{async post(route,body){requests.push({route,body});return route==='task-import/preview'?{data:{batch_id:'batch-fixture',timezone:'UTC',counts:{total:1,valid:1,duplicate:0,invalid:0},rows:[{number:2,title:'Actual file row',category:'Study',due_date:'2027-01-04',status:'valid',message:'Ready to import.'}]}}:{data:{imported:1,duplicates:0}};},emit(name,detail){events.push({name,detail});}}});
    element('task-import-open').click();
    return {element,requests,events, focus:()=>focused, select(files){const input=element('task-import-file'); input.files=files; input.dispatchEvent(new Event('change'));}, drop(files){const event=new Event('drop',{cancelable:true}); Object.defineProperty(event,'dataTransfer',{value:{files}}); element('task-import-drop').dispatchEvent(event);}};
}

test('file selection validates metadata and uploads only on explicit preview', async () => {
    const {element,select,drop,requests,events} = setup();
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
    assert.equal(requests.length,0);
    preview.click();
    await new Promise(setImmediate);
    assert.equal(element('task-import-preview-stage').hidden,false);
    assert.match(element('task-import-preview-source').textContent,/Validated monthly\.CSV/);
    assert.equal(requests[0].body.get('file').name,'monthly.CSV');
    assert.equal(events.length,0);
    assert.equal(element('task-import-count-valid').textContent,'1');
    element('task-import-confirm').click();await new Promise(setImmediate);
    assert.equal(requests[1].route,'task-import/confirm');
    assert.equal(requests[1].body.batch_id,'batch-fixture');
    assert.equal(events[0].name,'tasks:imported');
    element('task-import-back').click();
    element('task-import-remove').click();
    assert.equal(preview.disabled,true);
    assert.equal(element('task-import-selected').hidden,true);
});

test('sample preview and cancellation never upload or import', () => {
    const {element,focus,requests,events} = setup();
    element('task-import-example').click();
    assert.equal(element('task-import-preview-stage').hidden,false);
    assert.match(element('task-import-preview-source').textContent,/No file was analyzed/);
    assert.equal(element('task-import-confirm').disabled,true);
    assert.equal(requests.length,0);assert.equal(events.length,0);
    element('cancel').click();
    assert.equal(element('task-import-dialog').open,false);
    assert.equal(element('task-import-preview').disabled,true);
    assert.equal(focus(),'task-import-open');
});
