'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const source=fs.readFileSync(path.join(__dirname,'../../public/assets/js/app-shell.js'),'utf8');
function shell({enabled=true,count=5,post=async()=>({data:{balance:-14,count:5,generated:0}})}={}) {
    const ready=[],events=new Map(),calls=[],errors=[];
    const balance={textContent:'0 LP'},history={dataset:{loyaltyHistoryCount:String(count)}};
    const state={reloads:0,timer:null,visible:true};
    const document={visibilityState:'visible',querySelector(selector){
        if(selector==='meta[name="automatic-sync-enabled"]')return {content:String(enabled)};
        if(selector==='[data-loyalty-balance]')return balance;
        if(selector==='[data-loyalty-history-count]')return history;
        return null;
    },querySelectorAll:()=>[balance],addEventListener(name,callback){if(name==='DOMContentLoaded')ready.push(callback);}};
    vm.runInNewContext(source,{document,window:{addEventListener(){},scrollY:0,setInterval(callback){state.timer=callback;},location:{reload(){state.reloads++;}}},
        MeroApi:{on(name,callback){events.set(name,callback);},async post(route,body){calls.push({route,body});return post();}},
        MeroUi:{showToast(message){errors.push(message);}}});
    ready.forEach(callback=>callback());
    return {balance,state,calls,events,errors,document};
}
const settle=()=>new Promise(setImmediate);
test('Dashboard and other pages keep global automatic sync disabled',async()=>{
    const page=shell({enabled:false});await settle();
    assert.equal(page.calls.length,0);assert.equal(page.state.timer,null);
});
test('ledger sync uses one combined POST and displays negative server balance',async()=>{
    const page=shell();await settle();
    assert.equal(page.calls.length,1);assert.equal(page.calls[0].route,'loyalty/sync');
    assert.equal(page.balance.textContent,'-14 LP');assert.equal(page.state.reloads,0);
    page.document.visibilityState='hidden';page.state.timer();await settle();
    assert.equal(page.calls.length,1);
});
test('pending sync blocks duplicate events and new history reloads only after confirmation',async()=>{
    let resolve;const page=shell({count:0,post:()=>new Promise(done=>{resolve=done;})});
    page.events.get('task:updated')();page.events.get('recurring:updated')();
    assert.equal(page.calls.length,1);assert.equal(page.state.reloads,0);
    resolve({data:{balance:-3,count:1,generated:0}});await settle();
    assert.equal(page.balance.textContent,'-3 LP');assert.equal(page.state.reloads,1);
});
test('failed settlement retains the current balance and permits a later retry',async()=>{
    let fail=true;const page=shell({post:async()=>{if(fail)throw Error('Settlement unavailable');return {data:{balance:-8,count:5,generated:0}};}});
    await settle();assert.equal(page.balance.textContent,'0 LP');assert.deepEqual(page.errors,['Settlement unavailable']);
    fail=false;await page.events.get('task:updated')();
    assert.equal(page.balance.textContent,'-8 LP');assert.equal(page.state.reloads,0);
});
