'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const test=require('node:test');
const vm=require('node:vm');

test('Settings preserves scheduled and actual resume dates for every break status without reads',()=>{
    class Node{
        constructor(tag='div'){this.tag=tag;this.children=[];this.dataset={};this.value='';}
        set textContent(value){this.text=value;this.children=[];}
        get textContent(){return (this.text||'')+this.children.map(child=>child.textContent).join(' ');}
        append(...nodes){this.children.push(...nodes);}replaceChildren(...nodes){this.children=nodes;}
        addEventListener(){}
    }
    const now='2026-12-20T12:00:00Z';class Clock extends Date{constructor(...args){super(...(args.length?args:[now]));}static now(){return Date.parse(now);}}
    const base={timezone:'Asia/Kathmandu',reason:'<img src=x> Rest',starts_at:'2026-12-18T00:00:00Z',ends_at:'2026-12-22T00:00:00Z',resumed_at:null,cancelled_at:null};
    const periods=[
        {...base,id:'manual',resumed_at:'2026-12-19T06:00:00Z'},
        {...base,id:'expired',ends_at:'2026-12-19T00:00:00Z'},
        {...base,id:'active',ends_at:null},
        {...base,id:'scheduled',starts_at:'2026-12-21T00:00:00Z'},
        {...base,id:'cancelled',starts_at:'2026-12-21T00:00:00Z',cancelled_at:'2026-12-19T03:00:00Z'},
    ];
    const ids=['break-mode','break-form','break-mode-start','break-start','break-resume','break-indefinite','break-error','break-history','break-seed','break-status','break-start-field','break-active-summary','break-active-button','break-active-reason','break-active-start','break-active-resume'];
    const nodes=new Map(ids.map(id=>[id,new Node()]));nodes.get('break-seed').textContent=JSON.stringify({periods,server_now:now});nodes.get('break-mode').dataset={enabled:'true',timezone:'Asia/Kathmandu'};
    nodes.get('break-mode-start').value='immediate';nodes.get('break-indefinite').checked=true;
    nodes.get('break-form').querySelector=()=>new Node('button');
    vm.runInNewContext(fs.readFileSync(require('node:path').join(__dirname,'../../public/assets/js/break-mode.js'),'utf8'),{Date:Clock,document:{getElementById:id=>nodes.get(id),createElement:tag=>new Node(tag)},window:{setInterval(){}},MeroApi:{get(){throw Error('Unexpected request');}}});
    const history=nodes.get('break-history').children;
    const dates=index=>Object.fromEntries(history[index].children[0].children.find(node=>node.tag==='dl').children.map(group=>group.children.map(node=>node.textContent)));
    const format=date=>new Intl.DateTimeFormat('en-GB',{timeZone:'Asia/Kathmandu',dateStyle:'medium',timeStyle:'short'}).format(new Date(date));
    assert.equal(history.length,5);
    assert.equal(dates(0)['Scheduled resume'],format(base.ends_at));assert.equal(dates(0)['Actual resume'],format(periods[0].resumed_at));
    assert.equal(dates(1)['Actual resume'],format(periods[1].ends_at));
    assert.equal(dates(2)['Scheduled resume'],'Until manually resumed');assert.equal(dates(2)['Actual resume'],'Not resumed yet');
    assert.equal(dates(4)['Actual resume'],'Not resumed (cancelled)');
    ['Resumed','Expired','Active','Scheduled','Cancelled'].forEach((status,index)=>assert.equal(history[index].children[0].children[0].textContent,status));
    assert.equal(history[0].children[0].children[1].textContent,'Reason: <img src=x> Rest');
    assert.equal(history[0].children[0].children.some(node=>node.tag==='img'),false);
});
