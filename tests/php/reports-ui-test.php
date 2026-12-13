<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/app/Support/Timezone.php';
require dirname(__DIR__, 2) . '/app/Views/helpers.php';

function verify(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = dirname(__DIR__, 2);
$utcNow = new DateTimeImmutable('2028-03-01 00:00:00', new DateTimeZone('UTC'));
$nepalNow = $utcNow->setTimezone(new DateTimeZone('Asia/Kathmandu'));
$today = $nepalNow->setTime(0, 0);
[$types, $reports] = require $root . '/app/Data/demo_reports.php';
verify(count($types) === 6 && count($reports) === 5, 'Expected six types and five sample reports.');
verify($reports[1]['start'] === '2028-02-28' && $reports[1]['end'] === '2028-03-05', 'Weekly sample must span calendar boundaries correctly.');
verify($reports[2]['start'] === '2028-02-01' && $reports[2]['end'] === '2028-02-29', 'Monthly sample must handle leap years.');
verify($reports[3]['start'] === '2028-03-01' && $reports[3]['end'] === '2028-03-31', 'LP reporting period must cover its month.');
verify($reports[0]['generated'] === '2028-03-01T00:00:00Z', 'Fixture timestamps must remain UTC.');

$_SERVER['SCRIPT_NAME'] = '/merotask/public/index.php';
$activeNav = 'reports';
ob_start();
require $root . '/app/Views/reports.php';
$html = ob_get_clean();
verify(str_contains($html, '/merotask/public/index.php?page=reports'), 'Reports link must support subdirectory hosting.');
verify(str_contains($html, '/merotask/public/assets/js/reports.js'), 'Page asset URLs must support subdirectories.');
verify(substr_count($html, 'class="report-type-card"') === 6, 'Six type cards must be server-rendered.');
verify(str_contains($html, 'Reports preview only. PDF generation, report storage and file sharing are not yet connected.'), 'Preview limitations must be explicit.');
verify(substr_count($html, '<dialog ') === 2, 'Generation and preview dialogs must exist.');
verify(str_contains($html, 'aria-current="page"'), 'Active navigation must be accessible.');

// The shared row partial must escape report titles supplied by a future caller.
$reportTypes = $types;
$report = $reports[0];
$report['title'] = '<script>alert(1)</script>';
$index = 0;
ob_start();
include $root . '/app/Views/partials/report-row.php';
$row = ob_get_clean();
verify(str_contains($row, '&lt;script&gt;alert(1)&lt;/script&gt;'), 'Report titles must be escaped.');
echo "PASS: Reports fixtures, calendar boundaries, UTC timestamps, subdirectory URLs, markup and escaping.\n";
