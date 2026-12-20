'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const test=require('node:test');
const vm=require('node:vm');
const source=fs.readFileSync(require('node:path').join(__dirname,'../../public/assets/js/break-mode.js'),'utf8');
const settle=()=>new Promise(resolve=>setImmediate(resolve));
function page({endsAt=null,confirm=async()=>({isConfirmed:true}),post}={}){
    class Node{
        constructor(tag='div'){this.tag=tag;this.children=[];this.dataset={};this.events={};this.value='';}
        set textContent(value){this.text=value;this.children=[];}get textContent(){return(this.text||'')+this.children.map(node=>node.textContent).join(' ');}
        append(...nodes){this.children.push(...nodes);}replaceChildren(...nodes){this.children=nodes;}
        addEventListener(name,callback){this.events[name]=callback;}querySelectorAll(){return[];}reportValidity(){return true;}
        closest(selector){return selector==='[data-resume-break]'&&this.dataset.resumeBreak?this:null;}
    }
    let now='2026-12-20T12:00:00Z';class Clock extends Date{constructor(...args){super(...(args.length?args:[now]));}static now(){return Date.parse(now);}}
    const period={id:'own-break',starts_at:'2026-12-20T10:00:00Z',ends_at:endsAt,timezone:'Asia/Kathmandu',reason:'A short <rest>',resumed_at:null,cancelled_at:null};
    const ids=['break-mode','break-form','break-mode-start','break-start','break-resume','break-indefinite','break-error','break-history','break-seed','break-status','break-start-field','break-active-summary','break-active-button','break-active-reason','break-active-start','break-active-resume'];
    const nodes=new Map(ids.map(id=>[id,new Node()]));const submit=new Node('button');nodes.get('break-form').querySelector=()=>submit;
    nodes.get('break-mode').dataset={enabled:'true',timezone:'Asia/Kathmandu'};nodes.get('break-active-button').dataset.breakState='Active';
    nodes.get('break-mode-start').value='immediate';nodes.get('break-indefinite').checked=true;
    nodes.get('break-seed').textContent=JSON.stringify({periods:[period],server_now:now});
    const calls=[],toasts=[],events=[];let tick;
    vm.runInNewContext(source,{Date:Clock,document:{getElementById:id=>nodes.get(id),createElement:tag=>new Node(tag),visibilityState:'visible'},window:{setInterval:callback=>{tick=callback;}},
        MeroApi:{post:async(route,body)=>{calls.push({route,body});return post?post():{data:{periods:[{...period,resumed_at:now}],server_now:now}};},emit:name=>events.push(name)},
        MeroConfirm:{confirm},MeroToast:{show:(message,type)=>toasts.push({message,type})},MeroActionLoading:{start:button=>{button.disabled=true;return{finish(){button.disabled=false;}};}},
    });
    return{nodes,submit,calls,toasts,events,click:()=>nodes.get('break-mode').events.click({target:nodes.get('break-active-button')}),expire:()=>{now='2026-12-22T12:00:00Z';tick();}};
}
test('active summary replaces the form and successful resume restores it without a read',async()=>{
    let finish;const current=page({post:()=>new Promise(resolve=>{finish=resolve;})});const node=id=>current.nodes.get(id);
    assert.equal(node('break-form').hidden,true);assert.equal(node('break-active-summary').hidden,false);assert.equal(current.submit.disabled,true);
    assert.equal(node('break-active-reason').textContent,'Reason: A short <rest>');assert.match(node('break-active-start').textContent,/Asia\/Kathmandu/);
    assert.equal(node('break-active-resume').textContent,'Until manually resumed');
    const pending=current.click();await settle();await current.click();assert.equal(current.calls.length,1);assert.equal(node('break-active-button').disabled,true);
    finish({data:{periods:[{id:'own-break',starts_at:'2026-12-20T10:00:00Z',ends_at:null,resumed_at:'2026-12-20T12:00:00Z',timezone:'Asia/Kathmandu',reason:'A short <rest>'}],server_now:'2026-12-20T12:00:00Z'}});await pending;
    assert.equal(current.calls[0].route,'breaks/resume');assert.equal(current.calls[0].body.id,'own-break');assert.equal(node('break-form').hidden,false);assert.equal(current.submit.disabled,false);
    assert.equal(node('break-active-summary').hidden,true);assert.match(node('break-history').textContent,/Resumed/);assert.deepEqual(current.events,['break:updated']);
    assert.equal(current.toasts[0].message,'System resumed successfully.');
});
test('cancel and failed resume retain the active summary and history',async()=>{
    const cancelled=page({confirm:async()=>({isConfirmed:false})});await cancelled.click();assert.equal(cancelled.calls.length,0);assert.equal(cancelled.nodes.get('break-form').hidden,true);
    const failed=page({post:async()=>{throw Error('Resume failed');}});await failed.click();assert.equal(failed.nodes.get('break-form').hidden,true);
    assert.equal(failed.nodes.get('break-active-button').disabled,false);assert.equal(failed.nodes.get('break-error').hidden,false);assert.equal(failed.events.length,0);assert.equal(failed.toasts[0].type,'error');
});
test('a finite break shows its resume date and expiry restores the form locally',()=>{
    const current=page({endsAt:'2026-12-21T00:00:00Z'});assert.match(current.nodes.get('break-active-resume').textContent,/21 Dec 2026/);
    current.expire();assert.equal(current.nodes.get('break-active-summary').hidden,true);assert.equal(current.nodes.get('break-form').hidden,false);assert.match(current.nodes.get('break-history').textContent,/Expired/);assert.equal(current.calls.length,0);
});
