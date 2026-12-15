<?php
declare(strict_types=1);
namespace MeroTask\Support;
require_once __DIR__.'/Api.php';

final class ImportFile
{
    public const HEADERS=['Task Name','Description (optional)','Category','Due Date','Due Time (optional)','Priority','LP Reward','LP Penalty'];
    public const SUBCATEGORY_HEADERS=[...self::HEADERS,'Subcategory'];
    private static function xml(string $value):\SimpleXMLElement
    {
        if(strlen($value)>8*1024*1024||preg_match('/<!DOCTYPE|<!ENTITY/i',$value))throw ApiException::validation(['file'=>'Unsupported or oversized workbook XML.']);
        $old=libxml_use_internal_errors(true);
        try{$xml=simplexml_load_string($value,\SimpleXMLElement::class,LIBXML_NONET|LIBXML_COMPACT);}
        finally{libxml_clear_errors();libxml_use_internal_errors($old);}
        if($xml===false)throw ApiException::validation(['file'=>'Workbook XML is malformed.']);return $xml;
    }
    private static function text(\SimpleXMLElement $element):string
    {
        return implode('',array_map(static fn($node)=>(string)$node,$element->xpath('.//*[local-name()="t"]')));
    }
    public static function read(string $path,string $extension):array
    {
        if(!is_file($path)||filesize($path)===0||filesize($path)>5*1024*1024)throw ApiException::validation(['file'=>'Choose a nonempty file up to 5 MB.']);
        if($extension==='csv') {
            $stream=fopen($path,'rb');$rows=[];
            try{while(($cells=fgetcsv($stream,0,',','"',''))!==false){if(!array_filter($cells,static fn($value)=>trim((string)$value)!==''))continue;if(count($rows)>500)throw ApiException::validation(['file'=>'Use at most 500 task rows.']);$rows[]=['cells'=>$cells,'formula'=>false];}}
            finally{fclose($stream);}
        } elseif($extension==='xlsx') {
            if(file_get_contents($path,false,null,0,4)!=="PK\x03\x04")throw ApiException::validation(['file'=>'This is not an XLSX workbook.']);
            try {
                $zip=new \PharData($path);$count=0;$size=0;
                foreach(new \RecursiveIteratorIterator($zip) as $entry) {
                    if(++$count>128||$entry->getSize()>8*1024*1024||($size+=$entry->getSize())>20*1024*1024||str_ends_with(strtolower($entry->getFilename()),'.bin'))throw ApiException::validation(['file'=>'Workbook is too large or contains unsupported binary/macros.']);
                }
                $workbook=self::xml($zip['xl/workbook.xml']->getContent());$rid=null;$date1904=false;
                foreach($workbook->xpath('//*[local-name()="workbookPr"]') as $property)$date1904=in_array((string)$property['date1904'],['1','true'],true);
                foreach($workbook->xpath('//*[local-name()="sheet"]') as $sheet)if((string)$sheet['name']==='Tasks')$rid=(string)$sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                $target=null;$rels=self::xml($zip['xl/_rels/workbook.xml.rels']->getContent());
                foreach($rels->xpath('//*[local-name()="Relationship"]') as $relationship)if((string)$relationship['Id']===$rid) {
                    if((string)$relationship['TargetMode']==='External')throw new \RuntimeException();
                    $value=(string)$relationship['Target'];$target=str_starts_with($value,'/')?ltrim($value,'/'):'xl/'.$value;
                }
                if(!is_string($target)||preg_match('~\Axl/worksheets/[A-Za-z0-9_.-]+\.xml\z~D',$target)!==1)throw ApiException::validation(['file'=>'Workbook must contain a Tasks sheet.']);
                $strings=[];
                if(isset($zip['xl/sharedStrings.xml']))foreach(self::xml($zip['xl/sharedStrings.xml']->getContent())->xpath('//*[local-name()="si"]') as $string) {
                    if(count($strings)>=5000)throw ApiException::validation(['file'=>'Workbook has too many strings.']);$strings[]=self::text($string);
                }
                $sheet=self::xml($zip[$target]->getContent());$rows=[];
                foreach($sheet->xpath('//*[local-name()="sheetData"]/*[local-name()="row"]') as $row) {
                    $cells=array_fill(0,9,'');$formula=false;
                    foreach($row->xpath('./*[local-name()="c"]') as $cell) {
                        if(preg_match('/\A([A-Z]+)\d+\z/D',(string)$cell['r'],$match)!==1)throw new \RuntimeException();
                        $column=0;foreach(str_split($match[1]) as $letter)$column=$column*26+ord($letter)-64;$column--;
                        if($column>8)throw ApiException::validation(['file'=>'Workbook has unexpected extra columns.']);
                        $formula=$formula||count($cell->xpath('./*[local-name()="f"]'))>0;
                        $values=$cell->xpath('./*[local-name()="v"]');$value=isset($values[0])?(string)$values[0]:'';$type=(string)$cell['t'];
                        if($type==='s')$value=$strings[(int)$value]??'';elseif($type==='inlineStr')$value=self::text($cell);
                        elseif($value!==''&&$type!=='str'&&count($rows)>0&&is_numeric($value)) {
                            if($column===3) {
                                $serial=(float)$value;
                                if(floor($serial)!==$serial||$serial<0||$serial>2958465||(!$date1904&&$serial===60.0))$value='Invalid Excel date';
                                else{$base=$date1904?'1904-01-01':($serial<60?'1899-12-31':'1899-12-30');$value=(new \DateTimeImmutable($base))->modify('+'.(int)$serial.' days')->format('Y-m-d');}
                            }elseif($column===4){$seconds=(int)round((float)$value*86400);$value=$seconds>=0&&$seconds<86400&&$seconds%60===0?sprintf('%02d:%02d',intdiv($seconds,3600),intdiv($seconds%3600,60)):'Invalid Excel time';}
                        }
                        $cells[$column]=$value;
                    }
                    if(!$formula&&!array_filter($cells,static fn($value)=>trim((string)$value)!==''))continue;
                    if(count($rows)>500)throw ApiException::validation(['file'=>'Use at most 500 task rows.']);
                    $rows[]=['cells'=>$cells,'formula'=>$formula,'number'=>(int)$row['r']];
                }
            }catch(ApiException $error){throw $error;}catch(\Throwable){throw ApiException::validation(['file'=>'The workbook could not be read. Use the supplied XLSX template or UTF-8 CSV.']);}
        } else throw ApiException::validation(['file'=>'Choose XLSX or UTF-8 CSV.']);
        if(!$rows)throw ApiException::validation(['file'=>'The spreadsheet is empty.']);
        $first=array_shift($rows);if($first['formula'])throw ApiException::validation(['file'=>'Formula headers are not supported.']);
        $header=$first['cells'];$header[0]=preg_replace('/\A\xEF\xBB\xBF/','',(string)($header[0]??''));
        $legacy=$header===self::HEADERS||($extension==='xlsx'&&$header===[...self::HEADERS,'']);
        if(!$legacy&&$header!==self::SUBCATEGORY_HEADERS)throw ApiException::validation(['file'=>'Use the supplied column headers, with optional Subcategory after LP Penalty. Existing eight-column files are supported.']);
        if($legacy&&$extension==='xlsx')foreach($rows as &$row) {
            if($row['cells'][8]!=='')throw ApiException::validation(['file'=>'A Subcategory header is required for values in column I.']);
            array_pop($row['cells']);
        }unset($row);
        if($legacy&&$extension==='csv')foreach($rows as $row) {
            if(count($row['cells'])>8)throw ApiException::validation(['file'=>'Use the Subcategory header for a ninth CSV column.']);
        }
        return $rows;
    }
}
