<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Support/TaskImport.php';
use MeroTask\Support\{ApiException,ImportFile,TaskImport};
function import_assert(bool $condition):void{if(!$condition)throw new RuntimeException('Import parser test failed.');}
$root=dirname(__DIR__,2);$rows=ImportFile::read($root.'/public/assets/templates/merotask-task-import.xlsx','xlsx');
import_assert(count($rows)===3&&$rows[0]['cells'][0]==='Review algorithms'&&$rows[0]['cells'][4]==='18:00');
[$normalized,$errors]=TaskImport::normalize(['  Example  ','','Uncategorized','2026-12-14','','Medium','0','0'],[]);
import_assert(!$errors&&$normalized['title']==='Example'&&$normalized['due_time']===''&&$normalized['category_id']===null);
import_assert(count($rows[0]['cells'])===9&&$rows[0]['cells'][8]==='');
$optional=['Example','','Study','2027-01-04','','Medium','7','3','Reading'];
[$normalized,$errors]=TaskImport::normalize($optional,['Study'=>'parent'],['parent'=>['Reading'=>'child']]);
import_assert(!$errors&&$normalized['subcategory_id']==='child');
foreach(['Missing','Other owner'] as $name){$bad=$optional;$bad[8]=$name;[, $errors]=TaskImport::normalize($bad,['Study'=>'parent'],['parent'=>['Reading'=>'child']]);import_assert(count($errors)>0);}
$bad=$optional;$bad[2]='Uncategorized';[, $errors]=TaskImport::normalize($bad,[],[]);import_assert(count($errors)>0);
$blank=$optional;$blank[8]='';[$normalized,$errors]=TaskImport::normalize($blank,['Study'=>'parent'],[]);import_assert(!$errors&&$normalized['subcategory_id']===null);
[, $errors]=TaskImport::normalize(['=SUM(A1)','','Missing','2026-02-30','25:00','Urgent','-1','x'],[]);
import_assert(count($errors)>=6);
$directory=$root.'/.runtime/import-tests';if(!is_dir($directory))mkdir($directory,0700,true);
$csv=$directory.'/valid.csv';$stream=fopen($csv,'wb');fputcsv($stream,ImportFile::HEADERS,',','"','');fputcsv($stream,['Example','','Uncategorized','2026-12-14','','High','1','2'],',','"','');fclose($stream);
import_assert(count(ImportFile::read($csv,'csv'))===1);
$stream=fopen($csv,'wb');fputcsv($stream,ImportFile::SUBCATEGORY_HEADERS,',','"','');fputcsv($stream,$optional,',','"','');fclose($stream);
$withChild=ImportFile::read($csv,'csv');import_assert($withChild[0]['cells'][8]==='Reading');
$xlsx=$directory.'/numeric.xlsx';copy($root.'/public/assets/templates/merotask-task-import.xlsx',$xlsx);$zip=new PharData($xlsx);
$xml='<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1">';
foreach(ImportFile::HEADERS as $index=>$header)$xml.='<c r="'.chr(65+$index).'1" t="inlineStr"><is><t>'.htmlspecialchars($header,ENT_XML1).'</t></is></c>';
$xml.='</row><row r="2"><c r="A2" t="inlineStr"><is><t>Numeric task</t></is></c><c r="C2" t="inlineStr"><is><t>Uncategorized</t></is></c><c r="D2"><v>45292</v></c><c r="E2"><v>0.5</v></c><c r="F2" t="inlineStr"><is><t>Low</t></is></c><c r="G2"><v>0</v></c><c r="H2"><v>0</v></c></row><row r="3"><c r="A3"><f>1+1</f><v>2</v></c></row></sheetData></worksheet>';
$zip['xl/worksheets/sheet1.xml']=$xml;unset($zip);
$numeric=ImportFile::read($xlsx,'xlsx');import_assert($numeric[0]['cells'][3]==='2024-01-01'&&$numeric[0]['cells'][4]==='12:00'&&$numeric[1]['formula']);
$zip=new PharData($xlsx);$zip['xl/vbaProject.bin']='rejected test data';unset($zip);
try{ImportFile::read($xlsx,'xlsx');throw new RuntimeException('Macro content accepted.');}catch(ApiException){}
$stream=fopen($csv,'wb');fputcsv($stream,ImportFile::HEADERS,',','"','');for($index=0;$index<501;$index++)fputcsv($stream,['Example','','Uncategorized','2026-12-14','','Low','0','0'],',','"','');fclose($stream);
try{ImportFile::read($csv,'csv');throw new RuntimeException('Row limit bypassed.');}catch(ApiException){}
echo "Import parser tests passed: actual XLSX template, CSV, numeric dates/times, formula flags, macro rejection, validation and row limit.\n";
