<?php
declare(strict_types=1);
// Run against a dedicated loopback PHP server with MEROTASK_ENV=local and APP_ENV=development.
require_once dirname(__DIR__,2).'/app/Support/ImportFile.php';
use MeroTask\Support\ImportFile;
$port=(int)($argv[1]??0);
if($port<1024||$port>65535)throw new RuntimeException('Pass the dedicated local test server port.');
$root=dirname(__DIR__,2);$directory=$root.'/.runtime/import-tests';if(!is_dir($directory))mkdir($directory,0700,true);
function import_http_assert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
final class ImportHttpSession {
    private string $cookie;
    public function __construct(private int $port,string $directory){$this->cookie=$directory.'/session-'.bin2hex(random_bytes(8)).'.txt';}
    public function request(string $route,array $body=[],?string $file=null,bool $get=false,?string $expectedError=null):array {
        $headers=['Accept: application/json'];
        if(!$get)$headers[]='X-CSRF-Token: '.$this->request('csrf',get:true)['token'];
        $curl=curl_init('http://127.0.0.1:'.$this->port.'/api.php?route='.rawurlencode($route));
        $options=[CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>20,CURLOPT_COOKIEFILE=>$this->cookie,CURLOPT_COOKIEJAR=>$this->cookie];
        if(!$get){$options[CURLOPT_POST]=true;if($file!==null)$options[CURLOPT_POSTFIELDS]=['file'=>new CURLFile($file)];else{$headers[]='Content-Type: application/json';$options[CURLOPT_POSTFIELDS]=json_encode((object)$body,JSON_THROW_ON_ERROR);}}
        $options[CURLOPT_HTTPHEADER]=$headers;curl_setopt_array($curl,$options);$raw=curl_exec($curl);curl_close($curl);
        $result=json_decode((string)$raw,true,512,JSON_THROW_ON_ERROR);
        if($expectedError!==null){import_http_assert(($result['code']??null)===$expectedError,'Expected '.$expectedError.' for '.$route);return $result;}
        import_http_assert(($result['success']??false)===true,'Request failed: '.$route.' '.($result['message']??''));return $result['data'];
    }
    public function cleanup():void {
        foreach($this->request('tasks/list',get:true)['tasks'] as $task)$this->request('tasks/delete',['id'=>$task['id'],'revision'=>$task['revision']]);
        // Subcategory IDs are retained by the test because no separate list API is needed in the application.
    }
    public function logout():void {$this->request('auth/logout');if(is_file($this->cookie))unlink($this->cookie);}
}
function import_csv_fixture(string $path,array $headers,array $rows):void {$stream=fopen($path,'wb');fputcsv($stream,$headers,',','"','');foreach($rows as $row)fputcsv($stream,$row,',','"','');fclose($stream);}
function import_xlsx_fixture(string $source,string $path,array $headers,array $row):void {
    copy($source,$path);$zip=new PharData($path);$xml='<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    foreach([$headers,$row] as $index=>$cells){$n=$index+1;$xml.='<row r="'.$n.'">';foreach($cells as $col=>$value)$xml.='<c r="'.chr(65+$col).$n.'" t="inlineStr"><is><t>'.htmlspecialchars((string)$value,ENT_XML1).'</t></is></c>';$xml.='</row>';}
    $zip['xl/worksheets/sheet1.xml']=$xml.'</sheetData></worksheet>';
}
$sessions=[];$parents=[];$children=[];$password=bin2hex(random_bytes(20)).'Aa9!';
$day=(new DateTimeImmutable('today',new DateTimeZone('Asia/Kathmandu')))->modify('+2 days')->format('Y-m-d');
try {
    foreach(['a','b'] as $label){
        $session=new ImportHttpSession($port,$directory);$sessions[]=$session;
        $session->request('auth/register',['email'=>'import-sub-'.$label.'-'.bin2hex(random_bytes(10)).'@example.com','password'=>$password,'password_confirmation'=>$password,'full_name'=>'Import Subcategory Test']);
        $parent=$session->request('categories/save',['name'=>'Study','icon'=>'book-open'])['categories'][0];$parents[$label]=[$parent['id']];
        $child=$session->request('subcategories/save',['category_id'=>$parent['id'],'name'=>$label==='a'?'Reading <notes>':'Foreign'])['subcategory'];$children[$label]=[$child];
        if($label==='a'){
            $second=$session->request('subcategories/save',['category_id'=>$parent['id'],'name'=>'Writing'])['subcategory'];$children[$label][]=$second;
            $all=$session->request('categories/save',['name'=>'Personal','icon'=>'user'])['categories'];$parents[$label]=array_column($all,'id');
        }
    }
    $session=$sessions[0];$row=['CSV Child','','Study',$day,'','Medium','7','3','Reading <notes>'];
    $blank=$row;$blank[0]='Blank child';$blank[8]='';$bad=$row;$bad[0]='Wrong parent';$bad[2]='Personal';$foreign=$row;$foreign[0]='Wrong owner';$foreign[8]='Foreign';$noParent=$row;$noParent[0]='No parent';$noParent[2]='Uncategorized';$duplicate=$row;$duplicate[8]='Writing';
    $csv=$directory.'/subcategories-'.bin2hex(random_bytes(6)).'.csv';
    import_csv_fixture($csv,ImportFile::SUBCATEGORY_HEADERS,[$row,$blank,$bad,$foreign,$noParent,$duplicate]);
    $preview=$session->request('task-import/preview',file:$csv);
    import_http_assert($preview['counts']===['total'=>6,'valid'=>2,'duplicate'=>1,'invalid'=>3],'Preview validation/duplicate counts changed.');
    import_http_assert($preview['rows'][0]['subcategory']==='Reading <notes>'&&$preview['rows'][1]['subcategory']===''&&str_contains($preview['rows'][2]['message'],'Subcategory'),'Preview subcategory values/errors missing.');
    $result=$session->request('task-import/confirm',['batch_id'=>$preview['batch_id']]);import_http_assert($result===['imported'=>2,'duplicates'=>0],'Import failed.');
    import_http_assert($session->request('task-import/confirm',['batch_id'=>$preview['batch_id']])===$result,'Batch retry changed result.');
    $saved=$session->request('tasks/list',get:true)['tasks'];import_http_assert(count($saved)===2,'Retry duplicated tasks.');
    foreach($saved as $task)import_http_assert($task['subcategory_id']===($task['title']==='CSV Child'?$children['a'][0]['id']:null),'Subcategory reference not persisted.');
    foreach(['legacy-csv','new-xlsx','legacy-xlsx'] as $type){
        $legacy=str_starts_with($type,'legacy');$cells=$row;$cells[0]=$type;if($legacy)array_pop($cells);else $cells[8]='Writing';
        $headers=$legacy?ImportFile::HEADERS:ImportFile::SUBCATEGORY_HEADERS;$file=$directory.'/'.bin2hex(random_bytes(6)).($type==='legacy-csv'?'.csv':'.xlsx');
        if($type==='legacy-csv')import_csv_fixture($file,$headers,[$cells]);else import_xlsx_fixture($root.'/public/assets/templates/merotask-task-import.xlsx',$file,$headers,$cells);
        $batch=$session->request('task-import/preview',file:$file);import_http_assert($batch['counts']['valid']===1,'File compatibility failed: '.$type);
        $session->request('task-import/confirm',['batch_id'=>$batch['batch_id']]);unlink($file);
    }
    $saved=$session->request('tasks/list',get:true)['tasks'];import_http_assert(count($saved)===5,'Expected five imported fixtures.');
    foreach($saved as $task)if(in_array($task['title'],['new-xlsx','legacy-xlsx','legacy-csv'],true))import_http_assert($task['subcategory_id']===($task['title']==='new-xlsx'?$children['a'][1]['id']:null),'XLSX/legacy reference incorrect.');
    $temp=$session->request('subcategories/save',['category_id'=>$children['a'][0]['category_id'],'name'=>'Temporary'])['subcategory'];
    $changed=$row;$changed[0]='Changed before confirm';$changed[8]='Temporary';import_csv_fixture($csv,ImportFile::SUBCATEGORY_HEADERS,[$changed]);
    $batch=$session->request('task-import/preview',file:$csv);$session->request('subcategories/delete',['id'=>$temp['id'],'category_id'=>$temp['category_id']]);
    $session->request('task-import/confirm',['batch_id'=>$batch['batch_id']],expectedError:'IMPORT_CHANGED');
    import_http_assert(count($session->request('tasks/list',get:true)['tasks'])===5,'Rejected batch modified tasks.');unlink($csv);
} finally {
    foreach($sessions as $i=>$session){$label=$i===0?'a':'b';$session->cleanup();foreach($children[$label]??[] as $child)$session->request('subcategories/delete',['id'=>$child['id'],'category_id'=>$child['category_id']]);foreach($parents[$label]??[] as $id)$session->request('categories/delete',['id'=>$id]);$session->logout();}
}
echo "Import upload checks passed: new CSV/XLSX, legacy CSV/XLSX, blank subcategories, parent/owner validation, preview errors, persistence, unchanged duplicate key, batch retry and changed-reference rejection.\n";
