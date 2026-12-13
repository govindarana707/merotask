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
    const dateText = (value) => new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeZone: 'Asia/Kathmandu' }).format(new Date(`${value}T00:00:00+05:45`));
    const timestampText = (value) => new Intl.DateTimeFormat('en-US', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Kathmandu' }).format(new Date(value));
    const rangeText = (a, b) => a === b ? dateText(a) : `${dateText(a)} – ${dateText(b)}`;
    const notice = (message) => { byId('reports-feedback').textContent = message; };
    byId('reports-filters').addEventListener('submit', (event) => event.preventDefault());

    // Illustrative fixtures: these totals never represent real activity or selected-range calculations.
    const samples = {
        daily: { metrics: [['Tasks planned', '8'], ['Completed', '6 / 8'], ['Net LP', '+40 LP']], columns: ['Task', 'Status', 'LP'], rows: [['Review PHP notes', 'Completed', '+20'], ['Read a chapter', 'Completed', '+20'], ['Plan tomorrow', 'Pending', '0']] },
        weekly: { metrics: [['Completed', '32 / 40'], ['Active days', '6 / 7'], ['Net LP', '+180 LP']], columns: ['Day', 'Completed', 'Planned'], rows: [['Monday', '5', '6'], ['Tuesday', '6', '7'], ['Wednesday', '4', '5'], ['Thursday', '5', '6'], ['Friday', '6', '7'], ['Saturday', '6', '6'], ['Sunday', '0', '3']] },
        monthly: { metrics: [['Completed', '120 / 150'], ['Completion rate', '80%'], ['Net LP', '+620 LP']], columns: ['Category', 'Completed', 'Planned'], rows: [['Study', '60', '70'], ['Personal', '35', '45'], ['Health', '25', '35']] },
        loyalty: { metrics: [['Earned', '+500 LP'], ['Deducted', '−40 LP'], ['Redeemed', '200 LP']], columns: ['Activity', 'Kind', 'Points'], rows: [['Task completions', 'Earned', '+500'], ['Missed commitments', 'Deducted', '−40'], ['Reward redemption', 'Redeemed', '−200']] },
        recurring: { metrics: [['Scheduled', '60'], ['Completed', '48'], ['Consistency', '80%']], columns: ['Routine', 'Completed / due', 'Consistency'], rows: [['Morning reading', '24 / 30', '80%'], ['Evening review', '24 / 30', '80%']] },
        custom: { metrics: [['Tasks in sample', '20'], ['Completed', '15 / 20'], ['Net LP', '+75 LP']], columns: ['Status', 'Tasks', 'Share'], rows: [['Completed', '15', '75%'], ['In progress', '3', '15%'], ['Pending', '2', '10%']] },
    };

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
            generated.textContent = timestampText(report.generated);
            generated.dateTime = report.generated;
            const trigger = row.querySelector('[data-dropdown-trigger]');
            const menu = row.querySelector('.dropdown-panel');
            menu.id = `report-menu-${index}`;
            trigger.setAttribute('aria-controls', menu.id);
            list.appendChild(row);
        });
        byId('report-count').textContent = `Showing ${visible} of ${reports.length} preview reports`;
        byId('reports-empty').hidden = visible !== 0;
        byId('reports-empty').textContent = reports.length ? 'No reports match your filters. Try another name, type or period, or clear filters.' : 'No preview reports yet. Choose Generate Report to create a temporary sample.';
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
        form.reset();
        type.value = button.dataset.generate;
        start.value = end.value = seed.today;
        updateFields();
        openDialog(generateDialog, button);
    }));

    function showPreview(report, opener) {
        const sample = samples[report.type];
        byId('preview-title').textContent = report.title;
        byId('preview-period').textContent = `Reporting period: ${report.period}`;
        byId('preview-generated').textContent = `Preview prepared: ${timestampText(report.generated)} (Kathmandu)`;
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
    list.addEventListener('click', (event) => {
        const button = event.target.closest('[data-report-action]');
        if (!button) return;
        const report = reports[button.closest('[data-report-row]').dataset.index];
        if (button.dataset.reportAction === 'view') showPreview(report, button);
        else notice(button.dataset.reportAction === 'download' ? 'PDF download is not available yet. This is a sample preview; no file has been created.' : 'PDF sharing is not available yet. No WhatsApp message or file has been sent.');
    });
    form.addEventListener('submit', (event) => {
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
        const definition = seed.types[type.value];
        const report = { type: type.value, title: byId('report-title').value.trim() || definition[3], description: definition[4], start: from, end: to, period: rangeText(from, to), generated: new Date().toISOString() };
        reports.unshift(report);
        search.value = typeFilter.value = periodFilter.value = '';
        updatePeriods(); render();
        generateDialog.close();
        notice('Temporary sample preview added. No PDF created; this record resets when you leave or reload the page.');
        showPreview(report, list.querySelector('[data-report-action="view"]'));
    });
    [search, typeFilter, periodFilter].forEach((control) => control.addEventListener(control === search ? 'input' : 'change', render));
    clear.addEventListener('click', () => { search.value = typeFilter.value = periodFilter.value = ''; render(); search.focus(); });
    byId('report-form').addEventListener('input', () => { if (type.value !== 'custom') error.hidden = true; });
    updatePeriods();
    render();
})();
