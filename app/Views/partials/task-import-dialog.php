<?php
$sampleImportRows = [
    ['2', 'Review algorithms', 'Study / Reading', '2027-01-04', 'Valid', 'Ready in sample preview.'],
    ['3', 'Morning walk', 'Health & Fitness', '2027-01-05', 'Valid', 'Ready in sample preview.'],
    ['4', 'Review algorithms', 'Study / Reading', '2027-01-04', 'Duplicate', 'Matches sample row 2.'],
    ['5', 'Plan weekly budget', 'Finance', '2027-01-08', 'Valid', 'Ready in sample preview.'],
    ['6', 'Read a chapter', 'Unknown category', '2027-01-10', 'Invalid', 'Category must exist.'],
    ['7', 'Organize desk', 'Household', '2027-01-32', 'Invalid', 'Invalid date; LP penalty must be non-negative.'],
];
$importCounts = array_count_values(array_column($sampleImportRows, 4));
$importStatusClasses = ['Valid' => 'completed', 'Duplicate' => 'pending', 'Invalid' => 'overdue'];
?>
<dialog class="task-dialog task-import-dialog" id="task-import-dialog" aria-labelledby="task-import-title" aria-describedby="task-import-notice">
    <header class="task-dialog__header"><div><p class="eyebrow">Bulk task import</p><h2 class="task-dialog__title" id="task-import-title" tabindex="-1">Import Tasks</h2></div><button class="button button--neutral" type="button" data-import-cancel>Cancel</button></header>
    <div class="task-dialog__body task-import-body">
        <p class="task-import-notice" id="task-import-notice"><?= svg_icon('info') ?><span>Upload your spreadsheet to validate rows. Import only valid, non-duplicate tasks after reviewing the results. Existing tasks are never overwritten.</span></p>
        <section id="task-import-select-stage" aria-label="Select import file">
            <div class="task-import-template"><div><strong>1. Prepare your schedule</strong><p>Use the Excel template to plan daily tasks. Subcategory is optional and must belong to the selected category. Existing eight-column files are supported.</p></div><a class="button button--outline" href="<?= e(asset_url('templates/merotask-task-import.xlsx')) ?>" download="merotask-task-import.xlsx"><?= svg_icon('download') ?>Download Excel Template</a></div>
            <h3>2. Choose your spreadsheet</h3>
            <div class="task-import-drop" id="task-import-drop">
                <span class="task-import-file-icon"><?= svg_icon('file') ?></span><strong>Drag and drop a file here</strong><p>Excel (.xlsx) or CSV (.csv), up to 5 MB</p>
                <input type="file" id="task-import-file" accept=".xlsx,.csv" hidden>
                <button class="button button--neutral" type="button" id="task-import-browse">Choose File</button>
            </div>
            <div class="task-import-selected" id="task-import-selected" hidden><span class="task-import-file-icon"><?= svg_icon('file') ?></span><div class="task-import-file-details" role="status"><strong id="task-import-filename"></strong><small id="task-import-filesize"></small></div><div class="task-import-file-actions"><button class="button button--neutral" type="button" id="task-import-replace">Replace</button><button class="button button--neutral management-penalty" type="button" id="task-import-remove">Remove</button></div></div>
            <p class="task-import-error" id="task-import-error" role="alert" hidden></p>
            <div class="task-import-footer"><button class="button button--neutral" type="button" id="task-import-example">View Sample Preview</button><button class="button button--primary" type="button" id="task-import-preview" disabled>Preview Import <?= svg_icon('arrow-right') ?></button></div>
        </section>
        <section id="task-import-preview-stage" aria-label="Sample import preview" hidden>
            <p class="task-import-preview-source" id="task-import-preview-source" role="status"></p>
            <div class="task-import-counts" aria-label="Row validation counts"><?php foreach (['Total'=> count($sampleImportRows),'Valid'=>$importCounts['Valid'],'Duplicate'=>$importCounts['Duplicate'],'Invalid'=>$importCounts['Invalid']] as $label=>$count): ?><div class="task-import-count task-import-count--<?= e(strtolower($label)) ?>"><span><?= e($label) ?> rows</span><strong id="task-import-count-<?= e(strtolower($label)) ?>"><?= e($count) ?></strong></div><?php endforeach; ?></div>
            <div class="task-import-table-wrap"><table class="task-import-table"><caption id="task-import-caption">Sample rows - no file analyzed</caption><thead><tr><th scope="col">Row</th><th scope="col">Task</th><th scope="col">Due date</th><th scope="col">Status</th><th scope="col">Validation message</th></tr></thead><tbody id="task-import-rows"><?php foreach ($sampleImportRows as [$row, $title, $category, $date, $status, $message]): ?><tr><td data-label="Row"><?= e($row) ?></td><td data-label="Task"><strong><?= e($title) ?></strong><small><?= e($category) ?></small></td><td data-label="Due date"><?= e($date) ?></td><td data-label="Status"><span class="status-badge status-badge--<?= e($importStatusClasses[$status]) ?>"><?= e($status) ?></span></td><td data-label="Validation message"><?= e($message) ?></td></tr><?php endforeach; ?></tbody></table></div>
            <p class="task-import-disabled-note" id="task-import-disabled-note">Only validated, non-duplicate rows are imported. Past-due tasks follow the normal overdue penalty rules when the app syncs.</p>
            <div class="task-import-footer"><button class="button button--neutral" type="button" data-import-cancel>Cancel</button><button class="button button--outline" type="button" id="task-import-back">Replace File</button><button class="button button--primary" type="button" id="task-import-confirm" aria-describedby="task-import-disabled-note" disabled>Import Valid Tasks</button></div>
        </section>
    </div>
</dialog>
