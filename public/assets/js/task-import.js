(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const dialog = $('task-import-dialog');
    const opener = $('task-import-open');
    const fileInput = $('task-import-file');
    const drop = $('task-import-drop');
    const error = $('task-import-error');
    const preview = $('task-import-preview');
    const selectStage = $('task-import-select-stage');
    const previewStage = $('task-import-preview-stage');
    const title = $('task-import-title');
    let selected = null;
    let batchId=null;
    const confirm=$('task-import-confirm');
    const sampleHtml=$('task-import-rows').innerHTML;
    const sampleCounts=Object.fromEntries(['total','valid','duplicate','invalid'].map(key=>[key,$('task-import-count-'+key).textContent]));
    function lockImportControls() {
        const controls = [...dialog.querySelectorAll('[data-import-cancel], #task-import-browse, #task-import-replace, #task-import-remove, #task-import-example, #task-import-back')];
        const previousStates = new Map(controls.map((button) => [button, button.disabled]));
        controls.forEach((button) => { button.disabled = true; });
        return () => previousStates.forEach((disabled, button) => {
            if (button.isConnected) button.disabled = disabled;
        });
    }
    function showImportFailure(failure) {
        if (failure?.errors && Object.keys(failure.errors).length > 0) return;
        const status = Number(failure?.status || 0);
        const isNetworkOrServerError = status === 0 || status >= 500
            || ['NETWORK_ERROR', 'REQUEST_TIMEOUT', 'INVALID_RESPONSE', 'UNEXPECTED_RESPONSE'].includes(failure?.code);
        window.MeroToast.show(
            isNetworkOrServerError ? 'Network or server error.'
                : (failure?.message ? `Task operation failed: ${failure.message}` : 'Task operation failed.'),
            'error'
        );
    }

    function sizeLabel(bytes) {
        return bytes < 1024 ? `${bytes} B` : bytes < 1024 * 1024 ? `${(bytes / 1024).toFixed(1)} KB` : `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
    }
    function updateFile() {
        $('task-import-selected').hidden = !selected;
        $('task-import-filename').textContent = selected?.name || '';
        $('task-import-filesize').textContent = selected ? sizeLabel(selected.size) : '';
        preview.disabled = !selected;
    }
    function selectFiles(files) {
        if (preview.dataset.actionLoading === 'true' || confirm.dataset.actionLoading === 'true') return;
        error.hidden = true;
        if (!files.length) return;
        const file = files[0];
        let message = '';
        if (files.length !== 1) message = 'Choose only one spreadsheet at a time.';
        else if (!/\.(xlsx|csv)$/i.test(file.name)) message = 'Select an Excel (.xlsx) or CSV (.csv) file.';
        else if (file.size === 0) message = 'The selected file is empty.';
        else if (file.size > 5 * 1024 * 1024) message = 'Choose a file no larger than 5 MB.';
        if (message) { error.textContent = message + (selected ? ' Previous selection retained.' : ''); error.hidden = false; }
        else {
            selected = file;
            batchId=null;
        }
        fileInput.value = '';
        updateFile();
    }
    function choose() { fileInput.click(); }
    function showSelection() {
        batchId=null;confirm.disabled=true;
        selectStage.hidden = false; previewStage.hidden = true; title.textContent = 'Import Tasks';
        error.hidden = true; updateFile();
    }
    async function showPreview(example) {
        if (!example && !selected) return;
        const loading = example ? null : window.MeroActionLoading.start(preview, 'Preparing preview...');
        if (!example && !loading) return;
        const restoreControls = loading ? lockImportControls() : null;
        try {
            if (example) {
                batchId=null;confirm.disabled=true;$('task-import-rows').innerHTML=sampleHtml;
                Object.entries(sampleCounts).forEach(([key,value])=>$('task-import-count-'+key).textContent=value);
                title.textContent='Sample Import Preview';$('task-import-preview-source').textContent='Example preview only. No file was analyzed.';$('task-import-caption').textContent='Sample rows - no file analyzed';
            } else {
                const file=selected;
                try {
                    const data=new FormData();data.append('file',file);
                    const response=await MeroApi.post('task-import/preview',data);
                    if(selected!==file)return;
                    const result=response.data;batchId=result.batch_id;
                    Object.entries(result.counts).forEach(([key,value])=>$('task-import-count-'+key).textContent=String(value));
                    $('task-import-rows').replaceChildren(...result.rows.map(row=>{
                        const tr=document.createElement('tr');
                        const values=[row.number,row.title+' ('+(row.category||'Uncategorized')+')',row.due_date,row.status[0].toUpperCase()+row.status.slice(1),row.message];
                        values.forEach((value,index)=>{
                            const td=document.createElement('td');td.dataset.label=['Row','Task','Due date','Status','Validation message'][index];
                            if(index===1){const strong=document.createElement('strong');strong.textContent=row.title;const small=document.createElement('small');small.textContent=(row.category||'Uncategorized')+(row.subcategory?' / '+row.subcategory:'');td.append(strong,small);}
                            else if(index===3){const badge=document.createElement('span');badge.className='status-badge status-badge--'+{valid:'completed',duplicate:'pending',invalid:'overdue'}[row.status];badge.textContent=value;td.append(badge);}
                            else td.textContent=String(value);tr.append(td);
                        });return tr;
                    }));
                    confirm.disabled=result.counts.valid===0;confirm.textContent=`Import Valid Tasks (${result.counts.valid})`;
                    title.textContent='Import Preview';$('task-import-preview-source').textContent=`Validated ${file.name} in ${result.timezone}. Review each rejected row before importing.`;$('task-import-caption').textContent='Server-validated file rows';
                } catch(failure) {
                    error.textContent=failure.message;error.hidden=false;showImportFailure(failure);return;
                }
            }
            selectStage.hidden = true; previewStage.hidden = false;
            dialog.scrollTop = 0; title.focus();
        } finally {
            loading?.finish();
            restoreControls?.();
            if (loading) preview.disabled = !selected;
        }
    }
    confirm.addEventListener('click',async()=>{
        if(confirm.disabled||!batchId)return;
        const loading = window.MeroActionLoading.start(confirm, 'Importing tasks...');
        if (!loading) return;
        let restoreControls = lockImportControls();
        try{
            const response=await MeroApi.post('task-import/confirm',{batch_id:batchId});
            MeroApi.emit('tasks:imported',response.data);
            if(response.data.imported>0)MeroApi.emit('task:created');
            await window.MeroTaskImportRefresh();
            loading.finish();
            restoreControls();
            restoreControls = null;
            dialog.close();window.MeroToast.show('Bulk operation completed.','success');
        }catch(failure){$('task-import-preview-source').textContent=failure.message;showImportFailure(failure);}
        finally{loading.finish();restoreControls?.();}
    });
    opener.addEventListener('click', () => { selected = null; showSelection(); dialog.showModal(); title.focus(); });
    dialog.querySelectorAll('[data-import-cancel]').forEach((button) => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('cancel', (event) => {
        if (preview.dataset.actionLoading === 'true' || confirm.dataset.actionLoading === 'true') {
            event.preventDefault();
        }
    });
    dialog.addEventListener('close', () => { selected = null; fileInput.value = ''; showSelection(); opener.focus(); });
    $('task-import-browse').addEventListener('click', choose);
    $('task-import-replace').addEventListener('click', choose);
    $('task-import-remove').addEventListener('click', () => { selected = null; error.hidden = true; updateFile(); $('task-import-browse').focus(); });
    fileInput.addEventListener('change', () => selectFiles(fileInput.files));
    drop.addEventListener('dragover', (event) => { event.preventDefault(); drop.classList.add('is-dragging'); });
    drop.addEventListener('dragleave', (event) => { if (!drop.contains(event.relatedTarget)) drop.classList.remove('is-dragging'); });
    drop.addEventListener('drop', (event) => { event.preventDefault(); drop.classList.remove('is-dragging'); selectFiles(event.dataTransfer.files); });
    preview.addEventListener('click', () => showPreview(false));
    $('task-import-example').addEventListener('click', () => showPreview(true));
    $('task-import-back').addEventListener('click', () => { showSelection(); $('task-import-browse').focus(); choose(); });
})();
