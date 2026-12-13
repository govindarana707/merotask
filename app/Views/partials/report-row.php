<tr data-report-row data-index="<?= e($index) ?>">
    <td><div class="report-name"><?= svg_icon('file', 'icon report-file') ?><div><strong data-report-title><?= e($report['title']) ?></strong><small data-report-description><?= e($report['description']) ?></small><small class="report-sample">Sample · preview only</small></div></div></td>
    <td data-label="Type"><span class="report-badge report-badge--<?= e($report['type']) ?>" data-report-type><?= e($reportTypes[$report['type']][0]) ?></span></td>
    <td data-label="Period" data-report-period><?= e($report['period']) ?></td>
    <td data-label="Generated on"><time data-report-generated datetime="<?= e($report['generated']) ?>"><?= e(format_kathmandu_timestamp($report['generated'], 'M j, Y · g:i A')) ?></time><small>Kathmandu · sample</small></td>
    <td><div class="report-actions">
        <button class="button button--neutral" type="button" data-report-action="view"><?= svg_icon('eye') ?>View</button>
        <button class="button button--neutral" type="button" data-report-action="download" aria-label="Download PDF (not connected)"><?= svg_icon('download') ?><span>Download</span></button>
        <button class="button button--neutral report-share" type="button" data-report-action="share" aria-label="Share via WhatsApp (not connected)"><?= svg_icon('whatsapp') ?><span>Share</span></button>
        <div class="dropdown"><button class="button button--neutral" type="button" data-dropdown-trigger aria-expanded="false" aria-controls="report-menu-<?= e($index) ?>" aria-label="More report actions"><?= svg_icon('more-vertical') ?></button><div class="dropdown-panel dropdown-panel--right" id="report-menu-<?= e($index) ?>" hidden><p class="dropdown-panel__label">Secondary actions coming later.</p></div></div>
    </div></td>
</tr>
