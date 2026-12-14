<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Support/ReportPdf.php';
$rows=[];for($index=1;$index<=80;$index++)$rows[]=['Validation task '.$index.' <literal text>','Completed','2026-12-14'];
$report=['title'=>'Backend Report Verification','period'=>'2026-12-14','generated'=>'2026-12-14T06:00:00Z','timezone'=>'UTC',
    'snapshot'=>['metrics'=>[['Tasks planned',80],['Completed','80 / 80'],['Net LP','25 LP']],
        'columns'=>['Task','Status','Due date'],'rows'=>$rows,'note'=>'Fictional renderer verification data.']];
$pdf=\MeroTask\Support\ReportPdf::render($report);
if(!str_starts_with($pdf,'%PDF-')||strlen($pdf)<10000)throw new RuntimeException('PDF generation failed.');
$directory=dirname(__DIR__,2).'/.runtime/tmp/pdfs';if(!is_dir($directory))mkdir($directory,0700,true);
file_put_contents($directory.'/report-verification.pdf',$pdf);
echo "Report PDF generated for layout/text verification (80 fictional rows).\n";
