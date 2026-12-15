const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');

const source = fs.readFileSync(path.join(__dirname, '../../public/assets/js/task-import.js'), 'utf8');
function setup(options = {}) {
    const elements = new Map();
    const requests=[],events=[],loadingLabels=[],toasts=[];
    let focused;
    function element(id) {
        if (!elements.has(id)) {
            const node = new EventTarget();
            Object.assign(node, {id, hidden:false, disabled:false, value:'', textContent:'', files:[],isConnected:true,
                classList:{add(){},remove(){}}, dataset:{},children:[], contains(){return false;},
                append(...nodes){this.children.push(...nodes);},replaceChildren(...nodes){this.children=nodes;},
                focus(){focused=id;}, click(){this.dispatchEvent(new Event('click'));},
                showModal(){this.open=true;}, close(){this.open=false;this.dispatchEvent(new Event('close'));},
                querySelectorAll(){return [element('cancel')];}});
            elements.set(id,node);
        }
        return elements.get(id);
    }
    element('task-import-preview').textContent='Preview Import →';
    class FormDataStub {constructor(){this.values=new Map();}append(key,value){this.values.set(key,value);}get(key){return this.values.get(key);}}
    const actionLoading={start(button,label){
        if(!button||button.disabled)return null;
        const originalText=button.textContent,originalDisabled=button.disabled;
        loadingLabels.push(label);button.disabled=true;button.dataset.actionLoading='true';button.textContent=label;
        let active=true;
        return {finish(){if(!active)return;active=false;button.disabled=originalDisabled;delete button.dataset.actionLoading;button.textContent=originalText;}};
    }};
    vm.runInNewContext(source, {
        window:{MeroActionLoading:actionLoading,MeroTaskImportRefresh:options.refresh||(()=>Promise.resolve()),MeroToast:{show(...args){toasts.push(args);}}},
        document:{getElementById:element,createElement:(tag)=>element('created-'+tag+'-'+elements.size)},FormData:FormDataStub,
        MeroApi:{async post(route,body){requests.push({route,body});if(options.post)return options.post(route,body);return route==='task-import/preview'?{data:{batch_id:'batch-fixture',timezone:'UTC',counts:{total:1,valid:1,duplicate:0,invalid:0},rows:[{number:2,title:'Actual file row',category:'Study',due_date:'2027-01-04',status:'valid',message:'Ready to import.'}]}}:{data:{imported:1,duplicates:0}};},emit(name,detail){events.push({name,detail});}}
    });
    element('task-import-open').click();
    return {element,requests,events,loadingLabels,toasts, focus:()=>focused, select(files){const input=element('task-import-file'); input.files=files; input.dispatchEvent(new Event('change'));}, drop(files){const event=new Event('drop',{cancelable:true}); Object.defineProperty(event,'dataTransfer',{value:{files}}); element('task-import-drop').dispatchEvent(event);}};
}

test('preview displays subcategory text, blanks and relationship errors without HTML injection', async () => {
    const {element,select}=setup({post:async()=>({data:{batch_id:'subcategories',timezone:'Asia/Kathmandu',counts:{total:3,valid:2,duplicate:0,invalid:1},rows:[
        {number:2,title:'Reading',category:'Study',subcategory:'Reading <notes>',due_date:'2027-01-04',status:'valid',message:'Ready to import.'},
        {number:3,title:'Blank',category:'Study',subcategory:'',due_date:'2027-01-04',status:'valid',message:'Ready to import.'},
        {number:4,title:'Invalid',category:'Personal',subcategory:'Foreign',due_date:'2027-01-04',status:'invalid',message:'Subcategory must exist under the selected category in your account.'},
    ]}})});
    select([{name:'subcategories.csv',size:100}]);element('task-import-preview').click();await new Promise(setImmediate);
    const rows=element('task-import-rows').children;
    assert.equal(rows[0].children[1].children[1].textContent,'Study / Reading <notes>');
    assert.equal(rows[1].children[1].children[1].textContent,'Study');
    assert.match(rows[2].children[4].textContent,/Subcategory must exist/);
    assert.equal(element('task-import-confirm').disabled,false);
});

test('file selection validates metadata and uploads only on explicit preview', async () => {
    const {element,select,drop,requests,events,loadingLabels,toasts} = setup();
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
    assert.deepEqual(loadingLabels,['Preparing preview...']);
    assert.equal(events.length,0);
    assert.equal(element('task-import-count-valid').textContent,'1');
    element('task-import-confirm').click();await new Promise(setImmediate);
    assert.equal(requests[1].route,'task-import/confirm');
    assert.equal(requests[1].body.batch_id,'batch-fixture');
    assert.equal(events[0].name,'tasks:imported');
    assert.equal(loadingLabels[1],'Importing tasks...');
    assert.deepEqual(toasts,[['Bulk operation completed.','success']]);
    element('task-import-back').click();
    element('task-import-remove').click();
    assert.equal(preview.disabled,true);
    assert.equal(element('task-import-selected').hidden,true);
});

test('preview loading blocks duplicate requests and restores the button and selected file after failure', async () => {
    let settle;
    const {element,select,requests,loadingLabels} = setup({post(route){
        return new Promise((resolve,reject)=>{settle=()=>reject(Object.assign(new Error('server unavailable'),{status:503}));});
    }});
    const preview=element('task-import-preview');
    select([{name:'schedule.csv',size:128}]);
    preview.click();
    assert.equal(preview.disabled,true);
    assert.equal(preview.textContent,'Preparing preview...');
    assert.equal(element('cancel').disabled,true);
    const escape=new Event('cancel',{cancelable:true});
    element('task-import-dialog').dispatchEvent(escape);
    assert.equal(escape.defaultPrevented,true);
    preview.click();
    assert.equal(requests.length,1);
    settle();
    await new Promise(setImmediate);
    assert.equal(preview.disabled,false);
    assert.equal(element('cancel').disabled,false);
    assert.equal(preview.textContent,'Preview Import →');
    assert.equal(element('task-import-filename').textContent,'schedule.csv');
    assert.equal(element('task-import-error').hidden,false);
    assert.deepEqual(loadingLabels,['Preparing preview...']);
});

test('import loading remains active through the existing task-list refresh', async () => {
    let finishRefresh;
    const {element,select,requests,loadingLabels} = setup({refresh:()=>new Promise((resolve)=>{finishRefresh=resolve;}),post:async(route,body)=>{
        return route==='task-import/preview'
            ? {data:{batch_id:'batch-fixture',timezone:'UTC',counts:{total:1,valid:1,duplicate:0,invalid:0},rows:[]}}
            : {data:{imported:1,duplicates:0}};
    }});
    select([{name:'schedule.xlsx',size:128}]);
    element('task-import-preview').click();
    await new Promise(setImmediate);
    const confirm=element('task-import-confirm');
    confirm.click();
    await new Promise(setImmediate);
    assert.equal(confirm.disabled,true);
    assert.equal(confirm.textContent,'Importing tasks...');
    assert.equal(element('cancel').disabled,true);
    assert.equal(element('task-import-dialog').open,true);
    confirm.click();
    assert.equal(requests.filter((request)=>request.route==='task-import/confirm').length,1);
    finishRefresh();
    await new Promise(setImmediate);
    assert.equal(element('task-import-dialog').open,false);
    assert.equal(confirm.textContent,'Import Valid Tasks (1)');
    assert.equal(element('cancel').disabled,false);
    assert.deepEqual(loadingLabels,['Preparing preview...','Importing tasks...']);
    assert.equal(requests.filter((request)=>request.route==='task-import/confirm').length,1);
});

test('failed import restores the action and keeps the selected file available', async () => {
    const {element,select,loadingLabels,toasts} = setup({post:async(route)=>{
        if(route==='task-import/preview')return {data:{batch_id:'batch-fixture',timezone:'UTC',counts:{total:1,valid:1,duplicate:0,invalid:0},rows:[]}};
        throw Object.assign(new Error('network failed'),{status:0,code:'NETWORK_ERROR'});
    }});
    select([{name:'retry.csv',size:512}]);
    element('task-import-preview').click();
    await new Promise(setImmediate);
    const confirm=element('task-import-confirm');
    confirm.click();
    await new Promise(setImmediate);
    assert.equal(confirm.disabled,false);
    assert.equal(element('cancel').disabled,false);
    assert.equal(confirm.textContent,'Import Valid Tasks (1)');
    assert.equal(element('task-import-dialog').open,true);
    assert.equal(element('task-import-filename').textContent,'retry.csv');
    assert.match(element('task-import-preview-source').textContent,/network failed/);
    assert.deepEqual(loadingLabels,['Preparing preview...','Importing tasks...']);
    assert.deepEqual(toasts,[['Network or server error.','error']]);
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
