<?php
declare(strict_types=1);
ini_set('display_errors','0');
require_once dirname(__DIR__).'/app/Views/helpers.php';
require_once dirname(__DIR__).'/app/Support/Reports.php';
require_once dirname(__DIR__).'/app/Support/ReportPdf.php';
header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
try {
    $user=\MeroTask\Support\ApiSecurity::requireAuthenticatedUser();$id=$_GET['id']??null;
    if(!is_string($id))throw new RuntimeException();
    $report=(new \MeroTask\Support\Reports(require dirname(__DIR__).'/config/supabase.php',$user))->find($id);
    $pdf=\MeroTask\Support\ReportPdf::render($report);
    $filename='merotask-'.$report['type'].'-'.$report['start'].'-to-'.$report['end'].'.pdf';
    header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.$filename.'"');header('Content-Length: '.strlen($pdf));echo $pdf;
}catch(\MeroTask\Support\ApiException $error){http_response_code($error->status());echo 'Report unavailable.';}
catch(Throwable){http_response_code(503);echo 'Report download unavailable. Please try again.';}
