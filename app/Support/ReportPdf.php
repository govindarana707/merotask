<?php
declare(strict_types=1);
namespace MeroTask\Support;

final class ReportPdf
{
    public static function render(array $report):string
    {
        require_once dirname(__DIR__,2).'/vendor/autoload.php';
        $directory=dirname(__DIR__,2).'/.runtime/pdf-cache';
        if(!is_dir($directory)&&!@mkdir($directory,0700,true)&&!is_dir($directory))throw new \RuntimeException('PDF storage unavailable.');
        $escape=static fn($value)=>htmlspecialchars((string)$value,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
        $snapshot=$report['snapshot'];
        $html='<!doctype html><html><head><meta charset="utf-8"><style>@page{margin:22mm 18mm}body{font-family:"DejaVu Sans",sans-serif;font-size:10px;color:#17211b}h1{font-size:21px;color:#166534;margin:0 0 7px}h2{font-size:16px}p{line-height:1.5}.muted{color:#526159}.metrics{background:#eaf4ed;padding:10px;margin:14px 0}.metric{margin:5px 0}table{border-collapse:collapse;width:100%;table-layout:fixed}th,td{border-bottom:1px solid #dce3df;padding:7px 5px;text-align:left;vertical-align:top;overflow-wrap:break-word;word-wrap:break-word}th{background:#f3f6f4}thead{display:table-header-group}tr{page-break-inside:avoid}footer{font-size:9px;margin-top:18px;color:#526159}</style></head><body><h1>MeroTask</h1><h2>'.$escape($report['title']).'</h2><p>Reporting period: '.$escape($report['period']).'<br>Generated: '.$escape((new \DateTimeImmutable($report['generated']))->setTimezone(new \DateTimeZone($report['timezone']))->format('Y-m-d H:i')).' ('.$escape($report['timezone']).')</p><div class="metrics">';
        foreach($snapshot['metrics'] as [$label,$value])$html.='<div class="metric"><strong>'.$escape($label).':</strong> '.$escape($value).'</div>';
        $html.='</div><p class="muted">'.$escape($snapshot['note']??'').' Private report - '.$escape($report['timezone']).'</p><table><thead><tr>';foreach($snapshot['columns'] as $column)$html.='<th>'.$escape($column).'</th>';
        $html.='</tr></thead><tbody>';
        foreach($snapshot['rows'] as $row){$html.='<tr>';foreach($row as $cell)$html.='<td>'.$escape($cell).'</td>';$html.='</tr>';}
        if(!$snapshot['rows'])$html.='<tr><td colspan="'.count($snapshot['columns']).'">No activity in this period.</td></tr>';
        $html.='</tbody></table></body></html>';
        $options=new \Dompdf\Options(['isRemoteEnabled'=>false,'isPhpEnabled'=>false,'isJavascriptEnabled'=>false,
            'chroot'=>$directory,'tempDir'=>$directory,'fontCache'=>$directory,'defaultFont'=>'DejaVu Sans']);
        $pdf=new \Dompdf\Dompdf($options);$pdf->loadHtml($html,'UTF-8');$pdf->setPaper('A4');$pdf->render();
        $font=$pdf->getFontMetrics()->getFont('DejaVu Sans','normal');
        $pdf->getCanvas()->page_text(50,810,'Page {PAGE_NUM} of {PAGE_COUNT}',$font,8,[0.32,0.38,0.35]);
        return $pdf->output();
    }
}
