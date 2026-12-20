(() => {
    'use strict';
    const root=document.getElementById('break-mode');
    if(!root)return;
    const form=document.getElementById('break-form'),mode=document.getElementById('break-mode-start'),start=document.getElementById('break-start');
    const resume=document.getElementById('break-resume'),indefinite=document.getElementById('break-indefinite'),error=document.getElementById('break-error');
    const submit=form.querySelector('[type="submit"]'),history=document.getElementById('break-history'),ready=root.dataset.enabled==='true';
    const summary=document.getElementById('break-active-summary'),activeButton=document.getElementById('break-active-button');
    let snapshot=JSON.parse(document.getElementById('break-seed').textContent),offset=Date.parse(snapshot.server_now)-Date.now(),busy=false;
    const element=(tag,text,className='')=>{const node=document.createElement(tag);node.textContent=text;node.className=className;return node;};
    const format=(value,zone)=>new Intl.DateTimeFormat('en-GB',{timeZone:zone,dateStyle:'medium',timeStyle:'short'}).format(new Date(value));
    function status(period){
        const now=Date.now()+offset;
        if(period.cancelled_at)return 'Cancelled';
        if(period.resumed_at)return 'Resumed';
        if(period.ends_at&&Date.parse(period.ends_at)<=now)return 'Expired';
        return Date.parse(period.starts_at)>now?'Scheduled':'Active';
    }
    function render(){
        const active=snapshot.periods.find(period=>status(period)==='Active');
        const statusMessage=document.getElementById('break-status');
        statusMessage.hidden=Boolean(active);
        statusMessage.textContent=ready?'No active break.':'Break Mode status unavailable.';
        form.hidden=Boolean(active);summary.hidden=!active;
        activeButton.disabled=!ready||busy;
        if(active){
            document.getElementById('break-active-reason').textContent='Reason: '+(active.reason||'Not provided');
            document.getElementById('break-active-start').textContent=format(active.starts_at,active.timezone)+' ('+active.timezone+')';
            document.getElementById('break-active-resume').textContent=active.ends_at?format(active.ends_at,active.timezone):'Until manually resumed';
            activeButton.dataset.resumeBreak=active.id;
        }
        history.replaceChildren();
        if(!snapshot.periods.length)history.append(element('p',ready?'No breaks recorded yet.':'Break history will be available when Break Mode is enabled.','settings-hint'));
        snapshot.periods.forEach(period=>{
            const state=status(period),row=element('div','','settings-operation'),copy=element('div');
            copy.append(element('strong',state),element('p','Reason: '+(period.reason||'Not provided'),'break-reason'));
            const dates=element('dl','','break-history-dates');
            const actual=period.resumed_at||(state==='Expired'?period.ends_at:null);
            [['Start',format(period.starts_at,period.timezone)],
                ['Scheduled resume',period.ends_at?format(period.ends_at,period.timezone):'Until manually resumed'],
                ['Actual resume',actual?format(actual,period.timezone):state==='Cancelled'?'Not resumed (cancelled)':'Not resumed yet']].forEach(([label,value])=>{
                const group=element('div');group.append(element('dt',label),element('dd',value));dates.append(group);
            });
            copy.append(dates,element('small',period.timezone));
            if(period.cancelled_at)copy.append(element('small','Cancelled '+format(period.cancelled_at,period.timezone)));
            row.append(copy);
            if(ready&&state==='Scheduled'){
                const button=element('button','Cancel','button button--neutral');button.type='button';button.dataset.resumeBreak=period.id;button.dataset.breakState=state;button.disabled=busy;row.append(button);
            }
            history.append(row);
        });
    }
    function fields(){
        const scheduled=mode.value==='scheduled';document.getElementById('break-start-field').hidden=!scheduled;start.disabled=!ready||!scheduled;start.required=scheduled;
        resume.disabled=!ready||indefinite.checked;resume.required=!indefinite.checked;
        const date=new Intl.DateTimeFormat('en-CA',{timeZone:root.dataset.timezone,year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date(Date.now()+offset));
        const next=(value)=>new Date(Date.parse(value+'T00:00:00Z')+86400000).toISOString().slice(0,10);
        start.min=next(date);resume.min=scheduled&&start.value?next(start.value):next(date);
        submit.textContent=scheduled?'Schedule Break':'Start Break';submit.disabled=!ready||busy||form.hidden;
    }
    function setSnapshot(value){snapshot=value;offset=Date.parse(value.server_now)-Date.now();render();fields();}
    function showError(failure){error.textContent=failure.message||'Unable to update break.';error.hidden=false;MeroToast.show(error.textContent,'error');}
    async function confirm(options){
        busy=true;
        try{return (await MeroConfirm.confirm({...options,confirmButtonColor:'#166534'})).isConfirmed;}
        catch(failure){showError(failure);return false;}
        finally{busy=false;}
    }
    async function mutate(button,label,route,body){
        const loading=MeroActionLoading.start(button,label);if(!loading)return;
        busy=true;submit.disabled=true;activeButton.disabled=true;history.querySelectorAll('button').forEach(node=>{node.disabled=true;});error.hidden=true;
        try{const result=await MeroApi.post(route,body);setSnapshot(result.data);MeroToast.show(button.dataset.breakState==='Active'?'System resumed successfully.':'Break updated.','success');MeroApi.emit('break:updated');}
        catch(failure){showError(failure);}
        finally{loading.finish();busy=false;render();fields();}
    }
    form.addEventListener('submit',async event=>{
        event.preventDefault();if(!ready||busy||form.hidden||!form.reportValidity())return;
        const body={mode:mode.value,start_date:mode.value==='scheduled'?start.value:null,resume_date:indefinite.checked?null:resume.value,reason:form.elements.reason.value.trim()};
        if(!await confirm({title:mode.value==='scheduled'?'Schedule Break?':'Start Break?',text:'Recurring habits on covered dates will be suspended. Earlier missed deadlines still incur penalties. Normal tasks are unaffected.',confirmButtonText:'Confirm break'}))return;
        await mutate(submit,'Saving break...','breaks/create',body);
    });
    root.addEventListener('click',async event=>{
        const button=event.target.closest('[data-resume-break]');if(!button||busy||!ready)return;
        const scheduled=button.dataset.breakState==='Scheduled';
        if(await confirm({title:scheduled?'Cancel Scheduled Break?':'Resume System?',text:scheduled?'This scheduled break will be cancelled.':'Today’s habits with time remaining return to Pending. Expired and historical habits stay suspended.',confirmButtonText:scheduled?'Confirm':'Resume System'}))await mutate(button,scheduled?'Updating...':'Resuming...','breaks/resume',{id:button.dataset.resumeBreak});
    });
    [mode,start,indefinite].forEach(node=>node.addEventListener('change',fields));
    render();fields();window.setInterval(()=>{if(!busy&&document.visibilityState==='visible'){render();fields();}},30000);
})();
