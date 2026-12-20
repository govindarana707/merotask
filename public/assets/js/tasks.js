(() => {
    'use strict';
    const $ = (id) => document.getElementById(id);
    const { tasks, today, categories, subcategories } = JSON.parse($('management-seed').textContent);
    const list = $('management-list'), template = $('management-row-template');
    const filters = ['task-search','task-category-filter','task-priority-filter','task-date-filter','task-subcategory-filter'].map($);
    const tabs = [...document.querySelectorAll('[data-tab]')];
    const form = $('add-task-form'), dialog = $('add-task-dialog');
    const selector = form.querySelector('[data-category-select]'), category = window.MeroTaskCategorySelect;
    const error = $('task-form-error');
    const subcategorySelect = $('add-task-subcategory');
    function setSubcategoryOptions(control, categoryName, placeholder, selected = '') {
        const parent = categories.find(item => item.name === categoryName);
        const children = parent ? subcategories.filter(item => item.category_id === parent.id) : [];
        control.replaceChildren(new Option(placeholder, ''), ...children.map(item => new Option(item.name, item.id)));
        control.disabled = children.length === 0;
        control.value = children.some(item => item.id === selected) ? selected : '';
    }
    function resetSubcategoryFilter() {
        setSubcategoryOptions($('task-subcategory-filter'), $('task-category-filter').value, 'All Subcategories');
    }
    selector.querySelector('[data-category-value]').addEventListener('change', () => {
        setSubcategoryOptions(subcategorySelect, category.getValue(selector), 'No subcategory');
    });
    $('task-category-filter').addEventListener('change', resetSubcategoryFilter);
    let tab = 'all', page = 1, nextId = 1, editing = null, deleteConfirmationPending = false;
    const pendingTaskOperations = new Set();
    const size = 4;
    function disableTaskActions(taskId, exceptControl) {
        const row = [...list.querySelectorAll('[data-id]')].find((item) => item.dataset.id === taskId);
        const previousStates = new Map();
        row?.querySelectorAll('[data-complete], [data-action]').forEach((control) => {
            if (control === exceptControl) return;
            previousStates.set(control, control.disabled);
            control.disabled = true;
        });
        return () => previousStates.forEach((disabled, control) => {
            if (control.isConnected) control.disabled = disabled;
        });
    }
    function showTaskFailure(failure) {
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
    const expired = (task) => !['completed','suspended'].includes(task.status) && (task.due_at ? Date.parse(task.due_at)<Date.now() : task.due_date < new Intl.DateTimeFormat('en-CA',{timeZone:task.due_timezone||document.querySelector('meta[name="user-timezone"]').content,year:'numeric',month:'2-digit',day:'2-digit'}).format(new Date()));
    const suspended = (task) => task.status === 'suspended';
    const missed = (task) => task.status === 'missed' || (Boolean(task.source_routine_id) && expired(task));
    const overdue = (task) => !missed(task) && expired(task);
    const matches = (task, key) => ({all:!missed(task)&&!suspended(task),today:!missed(task)&&!suspended(task)&&task.due_date === today,upcoming:!missed(task)&&!suspended(task)&&task.status !== 'completed' && task.due_date > today,completed:task.status === 'completed',overdue:overdue(task),pending:!missed(task)&&!suspended(task)&&task.status === 'pending' && !overdue(task),missed:missed(task),suspended:suspended(task)})[key];
    const dateLabel = (date) => new Intl.DateTimeFormat('en-US',{dateStyle:'medium',timeZone:'UTC'}).format(new Date(`${date}T00:00:00Z`));
    function rowFor(task) {
        const row = template.content.firstElementChild.cloneNode(true);
        row.dataset.id = task.id;
        const set = (key,value) => { row.querySelector(`[data-${key}]`).textContent = value; };
        const checkbox = row.querySelector('[data-complete]');
        checkbox.disabled = missed(task)||suspended(task);
        row.querySelector('[data-action="edit"]').disabled = missed(task)||suspended(task);
        checkbox.checked = task.status === 'completed'; checkbox.setAttribute('aria-label',`Toggle completion: ${task.title}`);
        row.querySelector('[data-icon]').replaceChildren(category.createIcon(task.category));
        set('title',task.title); set('category',task.subcategory ? task.category + ' / ' + task.subcategory : task.category); set('date',dateLabel(task.due_date));
        row.querySelector('[data-date]').dateTime = task.due_date;
        set('priority',task.priority[0].toUpperCase()+task.priority.slice(1)); row.querySelector('[data-priority]').className = `status-badge priority--${task.priority}`;
        set('reward',`+${task.completion_reward} LP`); set('penalty',`−${task.failure_penalty} LP`);
        const status = suspended(task) ? 'suspended' : missed(task) ? 'missed' : overdue(task) ? 'overdue' : task.status;
        set('status',status[0].toUpperCase()+status.slice(1)); row.querySelector('[data-status]').className = `status-badge status-badge--${status}`;
        for (const action of ['edit','delete']) row.querySelector(`[data-action="${action}"]`).setAttribute('aria-label',`${action === 'edit' ? 'Edit' : 'Delete'} ${task.title}`);
        return row;
    }
    function render(focusId, focusAction) {
        const [search,cat,priority,date,sub] = filters.map((input) => input.value);
        const filtered = tasks.filter((t) => matches(t,tab) && t.title.toLowerCase().includes(search.trim().toLowerCase()) && (!cat || t.category === cat) && (!sub || t.subcategory_id === sub) && (!priority || t.priority === priority) && (!date || (date === 'today' ? t.due_date === today : date === 'past' ? t.due_date < today : t.due_date > today)));
        const pages = Math.max(1,Math.ceil(filtered.length/size)); page = Math.min(page,pages);
        const visible = filtered.slice((page-1)*size,page*size);
        list.replaceChildren(...visible.map(rowFor));
        document.querySelectorAll('[data-summary]').forEach((card) => { card.querySelector('.summary-card__value').textContent = tasks.filter((t) => matches(t,card.dataset.summary)).length; });
        tabs.forEach((button) => { button.setAttribute('aria-pressed',String(button.dataset.tab === tab)); button.querySelector('span').textContent = tasks.filter((t) => matches(t,button.dataset.tab)).length; });
        $('management-count').textContent = `Showing ${visible.length ? (page-1)*size+1 : 0}–${Math.min(page*size,filtered.length)} of ${filtered.length} tasks`;
        $('management-empty').hidden = filtered.length > 0;
        $('management-empty').textContent = tasks.length ? 'No tasks match these filters. Choose another view or clear filters.' : 'No tasks yet. Add a task to get started.';
        $('task-clear').hidden = !filters.some((control) => control.value) && tab === 'all';
        const nav = $('management-pages'); nav.replaceChildren();
        if (pages > 1) {
            const add = (label,target,disabled=false,current=false) => { const b=document.createElement('button'); b.type='button'; b.className=`button ${current?'button--primary':'button--neutral'}`; b.textContent=label; b.disabled=disabled; if(current)b.setAttribute('aria-current','page'); b.addEventListener('click',()=>{page=target;render();nav.querySelector('[aria-current]')?.focus();}); nav.append(b); };
            add('Previous',page-1,page===1); for(let i=1;i<=pages;i++) add(String(i),i,false,i===page); add('Next',page+1,page===pages);
        }
        if (focusId) { const row = [...list.children].find((item)=>item.dataset.id===focusId); (row?.querySelector(focusAction || '[data-complete]') || $('management-add')).focus(); }
    }
    function openForm(task) {
        if (task && (missed(task)||suspended(task))) return;
        editing = task || null; form.reset(); error.hidden = true;
        $('add-task-title').textContent = task ? 'Edit Task' : 'Add Task';
        form.querySelector('[type="submit"]').textContent = task ? 'Save Changes' : 'Save task';
        for (const [name,value] of Object.entries({title:task?.title||'',description:task?.description||'',due_date:task?.due_date||today,priority:task?.priority||'medium',completion_reward:task?.completion_reward??0,failure_penalty:task?.failure_penalty??0})) form.elements.namedItem(name).value=value;
        category.setValue(selector,task?.category||'Uncategorized');
        setSubcategoryOptions(subcategorySelect,task?.category||'Uncategorized','No subcategory',task?.subcategory_id||'');
        dialog.showModal(); form.elements.title.focus();
    }
    $('management-add').addEventListener('click',()=>openForm());
    dialog.querySelector('[data-close-dialog]').addEventListener('click',()=>dialog.close());
    form.addEventListener('submit',async (event)=>{
        event.preventDefault();
        const fields = Object.fromEntries(new FormData(form)); fields.title=fields.title.trim();
        error.hidden=true;
        if (!fields.title) { error.textContent='Enter a task title.'; error.hidden=false; form.elements.title.focus(); return; }
        if (!category.validate(selector) || !form.reportValidity()) return;
        for (const key of ['completion_reward','failure_penalty']) { fields[key]=Number(fields[key]); if(!Number.isSafeInteger(fields[key])||fields[key]<0){error.textContent='Enter non-negative whole LP values.';error.hidden=false;return;} }
        const button = form.querySelector('[type="submit"]');
        const creating = !editing;
        const taskId = editing?.id;
        if (taskId && pendingTaskOperations.has(taskId)) return;
        const loading = window.MeroActionLoading.start(
            button,
            creating ? 'Adding task...' : 'Saving changes...'
        );
        if (!loading) return;
        if (taskId) pendingTaskOperations.add(taskId);
        const restoreTaskActions = taskId ? disableTaskActions(taskId, null) : () => {};
        try {
            const result = await MeroApi.post('tasks/save', {...fields,id:editing?.id??null,revision:editing?.revision});
            tasks.splice(0,tasks.length,...result.data.tasks);
            if (!editing) {tab='all';page=1;filters.forEach(control=>control.value='');resetSubcategoryFilter();}
            dialog.close(); render();
            window.MeroToast.show(creating ? 'Task added successfully.' : 'Task updated successfully.', 'success');
            MeroApi.emit('task:updated');
        } catch (failure) {
            error.textContent=failure.message;
            error.hidden=false;
            if (!failure.errors || Object.keys(failure.errors).length === 0) showTaskFailure(failure);
        }
        finally {
            loading.finish();
            restoreTaskActions();
            if (taskId) pendingTaskOperations.delete(taskId);
        }
    });
    list.addEventListener('change',async (event)=>{
        if(!event.target.matches('[data-complete]'))return;
        const row = event.target.closest('tr');
        const task=tasks.find(t=>t.id===row.dataset.id);
        if (!task) return;
        if (missed(task)||suspended(task)) { event.target.checked = false; return; }
        const completing = event.target.checked;
        if (pendingTaskOperations.has(task.id)) {
            event.target.checked = task.status === 'completed';
            return;
        }
        const loading = window.MeroActionLoading.start(
            event.target,
            completing ? 'Completing task...' : 'Reopening task...',
            { indicator: row.querySelector('[data-status]') }
        );
        if (!loading) {
            event.target.checked = task.status === 'completed';
            return;
        }
        pendingTaskOperations.add(task.id);
        const restoreTaskActions = disableTaskActions(task.id, event.target);
        try {
            const result=await MeroApi.post('tasks/status',{id:task.id,revision:task.revision,status:completing?'completed':'pending'});
            tasks.splice(0,tasks.length,...result.data.tasks);
            window.MeroToast.show(completing ? 'Task completed successfully.' : 'Task reopened successfully.', 'success');
            MeroApi.emit('task:updated');
        } catch(failure) {showTaskFailure(failure);}
        finally {
            try {
                render(task.id);
            } finally {
                loading.finish();
                restoreTaskActions();
                pendingTaskOperations.delete(task.id);
            }
        }
    });
    list.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-action]');
        if (!button) return;
        const task = tasks.find((item) => item.id === button.closest('tr').dataset.id);
        if (button.dataset.action === 'edit') {
            if (pendingTaskOperations.has(task.id)) return;
            openForm(task);
            return;
        }
        if (deleteConfirmationPending || pendingTaskOperations.has(task.id)) return;
        deleteConfirmationPending = true;
        pendingTaskOperations.add(task.id);
        let loading = null;
        let restoreTaskActions = null;
        try {
            const confirmation = await window.MeroConfirm.confirm({
                title: 'Delete Task?',
                text: 'Are you sure you want to delete this task? This action cannot be undone.',
                confirmButtonText: 'Yes, delete it',
            });
            deleteConfirmationPending = false;
            if (!confirmation.isConfirmed) return;
            loading = window.MeroActionLoading.start(button, 'Deleting task...');
            if (!loading) return;
            restoreTaskActions = disableTaskActions(task.id, button);
            const result = await MeroApi.post('tasks/delete', {id:task.id,revision:task.revision});
            tasks.splice(0, tasks.length, ...result.data.tasks);
            render();
            window.MeroToast.show('Task deleted successfully.', 'success');
            MeroApi.emit('task:deleted');
            $('management-add').focus();
        } catch (failure) {
            showTaskFailure(failure);
        } finally {
            loading?.finish();
            restoreTaskActions?.();
            pendingTaskOperations.delete(task.id);
            deleteConfirmationPending = false;
        }
    });
    filters.forEach((control)=>control.addEventListener(control===filters[0]?'input':'change',()=>{page=1;render();}));
    tabs.forEach((button)=>button.addEventListener('click',()=>{tab=button.dataset.tab;page=1;render();}));
    $('task-clear').addEventListener('click',()=>{filters.forEach(control=>control.value='');resetSubcategoryFilter();tab='all';page=1;render();filters[0].focus();});
    render();
    let importRefresh = Promise.resolve();
    MeroApi.on('tasks:imported',()=>{
        importRefresh = (async()=>{
            try{const response=await MeroApi.get('tasks/list');tasks.splice(0,tasks.length,...response.data.tasks);tab='all';page=1;render();}
            catch(failure){showTaskFailure(failure);}
        })();
    });
    window.MeroTaskImportRefresh = () => importRefresh;
})();
