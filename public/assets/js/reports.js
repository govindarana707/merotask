(() => {
    'use strict';

    const seed = JSON.parse(document.getElementById('report-seed').textContent);
    const reports = seed.reports;
    const byId = (id) => document.getElementById(id);
    const list = byId('report-list');
    const search = byId('report-search');
    const typeFilter = byId('report-filter-type');
    const periodFilter = byId('report-filter-period');
    const clear = byId('report-clear');
    const generateDialog = byId('report-generate-dialog');
    const previewDialog = byId('report-preview-dialog');
    const form = byId('report-form');
    const type = byId('report-type');
    const date = byId('report-date');
    const start = byId('report-start');
    const end = byId('report-end');
    const error = byId('report-form-error');
    const rowTemplate = byId('report-row-template');
    const dateText = (value) => new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeZone: 'UTC' }).format(new Date(`${value}T00:00:00Z`));
    const timestampText = (value,zone=document.querySelector('meta[name="user-timezone"]').content) => new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short', timeZone: zone }).format(new Date(value));
    const rangeText = (a, b) => a === b ? dateText(a) : `${dateText(a)} – ${dateText(b)}`;
    const notice = (message) => { byId('reports-feedback').textContent = message; };
    byId('reports-filters').addEventListener('submit', (event) => event.preventDefault());

    const newRequestId=()=>{const bytes=crypto.getRandomValues(new Uint8Array(16));bytes[6]=(bytes[6]&15)|64;bytes[8]=(bytes[8]&63)|128;const hex=[...bytes].map(x=>x.toString(16).padStart(2,'0')).join('');return `${hex.slice(0,8)}-${hex.slice(8,12)}-${hex.slice(12,16)}-${hex.slice(16,20)}-${hex.slice(20)}`;};
    let generationRequestId=newRequestId();

    function updatePeriods() {
        const selected = periodFilter.value;
        const months = new Set();
        reports.forEach((report) => {
            let month = report.start.slice(0, 7);
            const last = report.end.slice(0, 7);
            while (month <= last) {
                months.add(month);
                const next = new Date(`${month}-01T00:00:00Z`);
                next.setUTCMonth(next.getUTCMonth() + 1);
                month = next.toISOString().slice(0, 7);
            }
        });
        periodFilter.replaceChildren(new Option('All periods', ''));
        [...months].sort().reverse().forEach((month) => periodFilter.add(new Option(new Intl.DateTimeFormat('en-US', { month: 'long', year: 'numeric', timeZone: 'UTC' }).format(new Date(`${month}-01T00:00:00Z`)), month)));
        periodFilter.value = months.has(selected) ? selected : '';
    }

    function render() {
        let visible = 0;
        list.replaceChildren();
        reports.forEach((report, index) => {
            if (!report.title.toLowerCase().includes(search.value.trim().toLowerCase()) || (typeFilter.value && report.type !== typeFilter.value) || (periodFilter.value && !(report.start.slice(0, 7) <= periodFilter.value && report.end.slice(0, 7) >= periodFilter.value))) return;
            visible += 1;
            const row = rowTemplate.content.firstElementChild.cloneNode(true);
            row.dataset.index = index;
            row.querySelector('[data-report-title]').textContent = report.title;
            row.querySelector('[data-report-description]').textContent = report.description;
            const badge = row.querySelector('[data-report-type]');
            badge.textContent = seed.types[report.type][0];
            badge.className = `report-badge report-badge--${report.type}`;
            row.querySelector('[data-report-period]').textContent = report.period;
            const generated = row.querySelector('[data-report-generated]');
            generated.textContent = timestampText(report.generated,report.timezone);
            generated.dateTime = report.generated;
            const trigger = row.querySelector('[data-dropdown-trigger]');
            const menu = row.querySelector('.dropdown-panel');
            menu.id = `report-menu-${index}`;
            trigger.setAttribute('aria-controls', menu.id);
            list.appendChild(row);
        });
        byId('report-count').textContent = `Showing ${visible} of ${reports.length} reports`;
        byId('reports-empty').hidden = visible !== 0;
        byId('reports-empty').textContent = reports.length ? 'No reports match your filters. Try another name, type or period, or clear filters.' : 'No reports yet. Choose Generate Report to create your first report.';
        clear.hidden = !(search.value || typeFilter.value || periodFilter.value);
    }

    function openDialog(dialog, opener) {
        dialog._opener = opener;
        dialog.showModal();
    }
    [generateDialog, previewDialog].forEach((dialog) => {
        dialog.querySelectorAll('[data-close]').forEach((button) => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('close', () => {
            if (dialog._opener?.isConnected) dialog._opener.focus();
        });
        // Native modal dialogs provide inert background and Escape; keep Tab inside the dialog.
        dialog.addEventListener('keydown', (event) => {
            if (event.key !== 'Tab') return;
            const controls = [...dialog.querySelectorAll('button, input, select, [tabindex="0"]')].filter((item) => !item.disabled && item.getClientRects().length);
            const first = controls[0];
            const last = controls.at(-1);
            if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
            else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
        });
    });

    function updateFields() {
        const custom = type.value === 'custom';
        const monthly = ['monthly', 'loyalty', 'recurring'].includes(type.value);
        byId('report-range').hidden = !custom;
        byId('report-date-field').hidden = custom;
        date.disabled = custom;
        date.required = !custom;
        start.disabled = end.disabled = !custom;
        start.required = end.required = custom;
        date.type = monthly ? 'month' : 'date';
        date.value = monthly ? seed.today.slice(0, 7) : seed.today;
        byId('report-date-label').textContent = monthly ? 'Reporting month' : type.value === 'weekly' ? 'Any date in reporting week (Monday–Sunday)' : 'Report date';
        error.hidden = true;
        end.setCustomValidity('');
    }
    function validateRange() {
        const invalid = type.value === 'custom' && start.value && end.value && start.value > end.value;
        end.setCustomValidity(invalid ? 'End date must be on or after start date.' : '');
        error.textContent = invalid ? 'End date must be on or after start date.' : '';
        error.hidden = !invalid;
        return !invalid;
    }
    [start, end].forEach((control) => control.addEventListener('input', validateRange));
    type.addEventListener('change', updateFields);
    document.querySelectorAll('[data-generate]').forEach((button) => button.addEventListener('click', () => {
        generationRequestId=newRequestId();
        form.reset();
        type.value = button.dataset.generate;
        start.value = end.value = seed.today;
        updateFields();
        openDialog(generateDialog, button);
    }));

    function showPreview(report, opener) {
        const sample = report.snapshot;
        byId('preview-title').textContent = report.title;
        byId('preview-period').textContent = `Reporting period: ${report.period}`;
        byId('preview-generated').textContent = `Generated: ${timestampText(report.generated,report.timezone)} (${report.timezone})`;
        byId('preview-note').textContent = sample.note || '';
        byId('preview-metrics').replaceChildren(...sample.metrics.map(([label, value]) => {
            const group = document.createElement('div');
            const dt = document.createElement('dt'); dt.textContent = label;
            const dd = document.createElement('dd'); dd.textContent = value;
            group.append(dt, dd); return group;
        }));
        byId('preview-columns').replaceChildren(...sample.columns.map((title) => {
            const th = document.createElement('th'); th.scope = 'col'; th.textContent = title; return th;
        }));
        byId('preview-details').replaceChildren(...sample.rows.map((cells) => {
            const row = document.createElement('tr');
            cells.forEach((text) => { const cell = document.createElement('td'); cell.textContent = text; row.appendChild(cell); });
            return row;
        }));
        openDialog(previewDialog, opener);
    }
    list.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-report-action]');
        if (!button) return;
        const report = reports[button.closest('[data-report-row]').dataset.index];
        if (button.dataset.reportAction === 'view') showPreview(report, button);
        else if(button.dataset.reportAction==='download') window.location.assign(report.download_url);
        else {
            if(!window.confirm(`Share private report “${report.title}” for ${report.period}? It contains your task and points data.`))return;
            if(!navigator.share||!navigator.canShare){window.location.assign(report.download_url);notice('Download the PDF and attach it manually in WhatsApp or another app.');return;}
            button.disabled=true;
            try {
                const response=await fetch(report.download_url,{credentials:'same-origin'});if(!response.ok)throw new Error('Report download failed.');
                const file=new File([await response.blob()],`merotask-${report.type}-${report.start}-to-${report.end}.pdf`,{type:'application/pdf'});
                if(!navigator.canShare({files:[file]})){window.location.assign(report.download_url);notice('Download the PDF and attach it manually.');return;}
                await navigator.share({files:[file],title:report.title});notice('Share sheet closed. Delivery is handled by the app you selected.');
            }catch(failure){if(failure.name!=='AbortError')notice(failure.message+' Download the PDF for manual sharing.');}
            finally{button.disabled=false;}
        }
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!validateRange() || !form.reportValidity()) return;
        let from = start.value;
        let to = end.value;
        if (type.value !== 'custom') {
            from = date.type === 'month' ? `${date.value}-01` : date.value;
            const point = new Date(`${from}T00:00:00Z`);
            if (type.value === 'weekly') {
                point.setUTCDate(point.getUTCDate() - (point.getUTCDay() + 6) % 7);
                from = point.toISOString().slice(0, 10);
                point.setUTCDate(point.getUTCDate() + 6);
            } else if (date.type === 'month') point.setUTCMonth(point.getUTCMonth() + 1, 0);
            to = point.toISOString().slice(0, 10);
        }
        const button=form.querySelector('[type="submit"]');if(button.disabled)return;button.disabled=true;
        try {
        const response=await MeroApi.post('reports/generate',{type:type.value,date:date.value,start:start.value,end:end.value,title:byId('report-title').value,request_id:generationRequestId});
        const report=response.data.report;
        if(!reports.some(item=>item.id===report.id))reports.unshift(report);
        search.value = typeFilter.value = periodFilter.value = '';
        updatePeriods(); render();
        generateDialog.close();
        notice('Report snapshot saved. PDF download is available.');
        showPreview(report, list.querySelector('[data-report-action="view"]'));
        MeroApi.emit('report:created');
        generationRequestId=newRequestId();
        }catch(failure){error.textContent=failure.message;error.hidden=false;}
        finally{button.disabled=false;}
    });
    [search, typeFilter, periodFilter].forEach((control) => control.addEventListener(control === search ? 'input' : 'change', render));
    clear.addEventListener('click', () => { search.value = typeFilter.value = periodFilter.value = ''; render(); search.focus(); });
    byId('report-form').addEventListener('input', () => {generationRequestId=newRequestId(); if (type.value !== 'custom') error.hidden = true; });
    updatePeriods();
    render();
})();
