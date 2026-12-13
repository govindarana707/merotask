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
            // Only metadata is retained; never read, parse, or send the File itself.
            selected = {name:file.name, size:file.size};
        }
        fileInput.value = '';
        updateFile();
    }
    function choose() { fileInput.click(); }
    function showSelection() {
        selectStage.hidden = false; previewStage.hidden = true; title.textContent = 'Import Tasks';
        error.hidden = true; updateFile();
    }
    function showPreview(example) {
        if (!example && !selected) return;
        selectStage.hidden = true; previewStage.hidden = false; title.textContent = 'Sample Import Preview';
        $('task-import-preview-source').textContent = example ? 'Example preview only. No file was analyzed.' : `Selected file: ${selected.name} (${sizeLabel(selected.size)}). The rows below are fictional examples, not file contents.`;
        dialog.scrollTop = 0; title.focus();
    }
    opener.addEventListener('click', () => { selected = null; showSelection(); dialog.showModal(); title.focus(); });
    dialog.querySelectorAll('[data-import-cancel]').forEach((button) => button.addEventListener('click', () => dialog.close()));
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
