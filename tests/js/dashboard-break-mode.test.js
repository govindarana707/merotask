'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const test=require('node:test');
const vm=require('node:vm');
const source=fs.readFileSync(require('node:path').join(__dirname,'../../public/assets/js/dashboard.js'),'utf8');
const settle=()=>new Promise(resolve=>setImmediate(resolve));

function page({confirm=async()=>({isConfirmed:true}),resume=async()=>({data:{}}),period=null}={}){
    const calls=[],toasts=[],events=[],listeners={};let instant='2026-12-21T06:00:00Z';
    class Clock extends Date{constructor(...args){super(...(args.length?args:[instant]));}static now(){return new Date(instant).getTime();}}
    class Element{closest(selector){return selector==='[data-resume-system]'?this:null;}}
    const button=new Element();button.dataset={resumeSystem:'owned-break'};button.disabled=false;
    const state={busy:'false',loads:0,finished:0};
    const container={setAttribute:(_,v)=>{state.busy=v;},getAttribute:()=>state.busy,replaceWith:()=>{state.loads++;},removeAttribute(){}};
    const nodes=new Map([['dashboard-data',container],['edit-task-form',{addEventListener(){}}],...['nepal-date','nepal-clock','greeting-text'].map(id=>[id,{}])]);
    if(period){
        const heading={};const notice={dataset:{breakStart:period.start,breakEnd:period.end||''},querySelector:s=>s==='[data-break-heading]'?heading:button};
        nodes.set('dashboard-breaks',{dataset:{serverNow:instant},querySelectorAll:()=>[notice]});state.notice=notice;state.heading=heading;
    }
    const context={Date:Clock,Element,document:{
        getElementById:id=>nodes.get(id)||null,
        querySelector:s=>s==='meta[name="user-timezone"]'?{content:'Asia/Kathmandu'}:s==='meta[name="user-timezone-resolved"]'?{content:period?'true':'false'}:null,
        addEventListener:(name,handler)=>{listeners[name]=handler;},importNode:node=>node,
    },window:{
        setInterval:callback=>{state.tick=callback;return 1;},location:{reload(){state.reloaded=true;}},MeroConfirm:{confirm},
        MeroActionLoading:{start:()=>{button.disabled=true;return{finish(){button.disabled=false;state.finished++;}};}},
        MeroToast:{show:(message,type)=>toasts.push({message,type})},MeroUi:{renderLoadError(){throw Error('Unexpected read error');}},
    },MeroApi:{
        post:async(route,body)=>{calls.push({route,body});return route==='breaks/resume'?resume():{data:{generated:0}};},
        get:async route=>{calls.push({route});return{data:{html:'fragment',tasks:[],categories:[],balance:0,timezone:'Asia/Kathmandu'}};},
        emit:event=>events.push(event),
    },DOMParser:class{parseFromString(){return{querySelector:()=>({getAttribute:()=>'false'})};}}};
    vm.runInNewContext(source,context);
    return{calls,toasts,events,state,button,click:()=>listeners.click({target:button}),setNow:value=>{instant=value;}};
}

test('resume confirms, blocks duplicates and refreshes through the existing Dashboard workflow',async()=>{
    let approve,finish;const current=page({confirm:()=>new Promise(resolve=>{approve=resolve;}),resume:()=>new Promise(resolve=>{finish=resolve;})});
    const pending=current.click();await current.click();assert.equal(current.calls.length,0);
    approve({isConfirmed:true});await settle();assert.equal(current.button.disabled,true);
    await current.click();assert.equal(current.calls.length,1);assert.equal(current.calls[0].body.id,'owned-break');
    finish({data:{}});await pending;
    assert.deepEqual(current.calls.map(call=>call.route),['breaks/resume','recurring/sync','dashboard/data']);
    assert.deepEqual(current.events,['break:updated']);assert.equal(current.state.loads,1);assert.equal(current.button.disabled,false);
    assert.equal(current.toasts[0].type,'success');
});
test('cancelled confirmation performs no mutation or refresh',async()=>{
    const current=page({confirm:async()=>({isConfirmed:false})});await current.click();assert.equal(current.calls.length,0);assert.equal(current.toasts.length,0);
});
test('failed resume retains status, shows an error and permits retry',async()=>{
    let fail=true;const current=page({resume:async()=>{if(fail)throw Error('Resume rejected');return{data:{}};}});
    await current.click();assert.deepEqual(current.calls.map(call=>call.route),['breaks/resume']);assert.equal(current.state.loads,0);
    assert.equal(current.toasts[0].type,'error');assert.equal(current.events.length,0);assert.equal(current.button.disabled,false);
    fail=false;await current.click();assert.equal(current.state.loads,1);
});
test('existing clock refreshes once at automatic expiry without polling',async()=>{
    const current=page({period:{start:'2026-12-21T07:00:00Z',end:'2026-12-21T08:00:00Z'}});
    assert.equal(current.state.heading.textContent,'Upcoming scheduled break');assert.equal(current.button.hidden,true);
    current.setNow('2026-12-21T07:00:00Z');current.state.tick();assert.equal(current.state.heading.textContent,'Break Mode is active');assert.equal(current.button.hidden,false);
    assert.equal(current.calls.length,0);
    current.setNow('2026-12-21T08:00:00Z');current.state.tick();assert.equal(current.state.notice.hidden,true);
    await settle();assert.deepEqual(current.calls.map(call=>call.route),['recurring/sync','dashboard/data']);
    current.state.tick();await settle();assert.equal(current.calls.length,2);
});
test('midnight expiry uses the existing daily reload without a duplicate sync',()=>{
    const current=page({period:{start:'2026-12-21T01:00:00Z',end:'2026-12-21T18:15:00Z'}});
    current.setNow('2026-12-21T18:15:00Z');current.state.tick();
    assert.equal(current.state.reloaded,true);assert.equal(current.calls.length,0);
});
