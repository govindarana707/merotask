<?php
declare(strict_types=1);
namespace MeroTask\Support;
require_once __DIR__.'/ImportFile.php';
require_once __DIR__.'/Tasks.php';
require_once __DIR__.'/UserSettings.php';
require_once __DIR__.'/Categories.php';
require_once __DIR__.'/Schedule.php';
require_once __DIR__.'/Subcategories.php';

final class TaskImport
{
    public function __construct(private readonly SupabaseHttpClient $client,private readonly AuthenticatedUser $user) {}
    public static function normalize(array $cells,array $categories,array $subcategories=[]):array
    {
        $errors=[];
        if(!in_array(count($cells),[8,9],true))$errors[]='Expected eight columns, with optional Subcategory as the ninth column.';
        $cells=array_map(static fn($value)=>trim((string)$value),array_pad($cells,9,''));
        foreach($cells as &$value) {
            if(!mb_check_encoding($value,'UTF-8')){$errors[]='Use UTF-8 text.';$value=mb_convert_encoding($value,'UTF-8','UTF-8');}
            if(str_contains($value,"\0")||preg_match('/\A[=+@-]/u',$value))$errors[]='Formulas and null bytes are unsupported; use plain text.';
        }unset($value);
        [$title,$description,$category,$date,$time,$priority,$reward,$penalty,$subcategory]=$cells;
        if(preg_match('/\A.{1,200}\z/usD',$title)!==1)$errors[]='Task name must contain 1-200 characters.';
        if(preg_match('/\A.{0,10000}\z/usD',$description)!==1)$errors[]='Description exceeds 10,000 characters.';
        $categoryId=null;
        if($category!==''&&$category!=='Uncategorized') {
            if(!array_key_exists($category,$categories))$errors[]='Category must exist in your account.';else$categoryId=$categories[$category];
        }
        $subcategoryId=null;
        if($subcategory!=='') {
            if($categoryId===null)$errors[]='Choose a saved parent category for the subcategory.';
            elseif(!isset($subcategories[$categoryId][$subcategory]))$errors[]='Subcategory must exist under the selected category in your account.';
            else $subcategoryId=$subcategories[$categoryId][$subcategory];
        }
        if(!Schedule::date($date))$errors[]='Due date must be a real YYYY-MM-DD date.';
        if($time!==''&&preg_match('/\A(?:[01]\d|2[0-3]):[0-5]\d\z/D',$time)!==1)$errors[]='Due time must be blank or HH:MM.';
        $priority=strtolower($priority);if(!in_array($priority,['low','medium','high'],true))$errors[]='Priority must be Low, Medium or High.';
        foreach(['reward'=>$reward,'penalty'=>$penalty] as $key=>$value){$number=filter_var($value,FILTER_VALIDATE_INT);if($number===false||$number<0||$number>10000000)$errors[]='LP '.$key.' must be a whole number from 0 to 10,000,000.';else${$key}=$number;}
        return [['title'=>$title,'description'=>$description,'category_id'=>$categoryId,'subcategory_id'=>$subcategoryId,'due_date'=>$date,'due_time'=>$time,'priority'=>$priority,
            'completion_reward'=>$reward,'failure_penalty'=>$penalty],$errors];
    }
    private static function key(array $task):string
    {
        return hash('sha256',json_encode([mb_strtolower(trim($task['title']),'UTF-8'),$task['category_id']??'', $task['due_date'],$task['due_time']??''],JSON_THROW_ON_ERROR));
    }
    public function preview(array $file):array
    {
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||!is_string($file['name']??null))throw ApiException::validation(['file'=>'Choose an XLSX or UTF-8 CSV file up to 5 MB.']);
        $rows=ImportFile::read($file['tmp_name'],strtolower(pathinfo($file['name'],PATHINFO_EXTENSION)));
        $categoryRows=(new Categories($this->client,$this->user))->all();$categories=array_column($categoryRows,'id','name');
        $subcategories=[];
        foreach((new Subcategories($this->client,$this->user))->all() as $child)$subcategories[$child['category_id']][$child['name']]=$child['id'];
        $seen=[];
        foreach((new Tasks($this->client,$this->user))->all() as $task){$task['due_time']=$task['due_at']===null?'':(new \DateTimeImmutable($task['due_at']))->setTimezone(new \DateTimeZone($task['due_timezone']))->format('H:i');$seen[self::key($task)]='Matches an existing saved task.';}
        $counts=['total'=>0,'valid'=>0,'duplicate'=>0,'invalid'=>0];$results=[];$valid=[];
        foreach($rows as $index=>$row) {
            [$task,$errors]=self::normalize($row['cells'],$categories,$subcategories);
            if($row['formula'])$errors[]='Spreadsheet formulas cannot be imported.';
            $status='valid';$message='Ready to import.';
            if($errors){$status='invalid';$message=implode(' ',array_unique($errors));}
            else{$key=self::key($task);if(isset($seen[$key])){$status='duplicate';$message=$seen[$key];}else{$seen[$key]='Matches an earlier row in this file.';$valid[]=$task;}}
            $counts['total']++;$counts[$status]++;
            $results[]=['number'=>$row['number']??$index+2,'title'=>mb_substr($task['title'],0,200),'category'=>mb_substr(mb_convert_encoding((string)($row['cells'][2]??''),'UTF-8','UTF-8'),0,60),'subcategory'=>mb_substr(mb_convert_encoding((string)($row['cells'][8]??''),'UTF-8','UTF-8'),0,60),'due_date'=>mb_substr($task['due_date'],0,30),'status'=>$status,'message'=>$message];
        }
        $timezone=(new UserSettings($this->client,$this->user))->get()['timezone'];$id=Uuid::generate();
        $_SESSION['_merotask_import']=['id'=>$id,'owner'=>$this->user->id,'created'=>time(),'timezone'=>$timezone,'rows'=>$valid];
        return ['batch_id'=>$id,'counts'=>$counts,'rows'=>$results,'timezone'=>$timezone];
    }
    public function confirm(array $input):array
    {
        $batch=$_SESSION['_merotask_import']??null;
        if(!is_array($batch)||($input['batch_id']??null)!==$batch['id']||$batch['owner']!==$this->user->id||time()-$batch['created']>1200)throw new ApiException('Import preview expired. Choose the file and preview it again.','IMPORT_EXPIRED',422);
        $timezone=(new UserSettings($this->client,$this->user))->get()['timezone'];
        if($timezone!==$batch['timezone'])throw new ApiException('Timezone changed. Preview the file again.','IMPORT_CHANGED',409);
        $categoryRows=(new Categories($this->client,$this->user))->all();$names=array_column($categoryRows,'name','id');$categories=array_column($categoryRows,'id','name');$rows=[];
        $subcategories=[];$subcategoryNames=[];
        foreach((new Subcategories($this->client,$this->user))->all() as $child){$subcategories[$child['category_id']][$child['name']]=$child['id'];$subcategoryNames[$child['id']]=$child;}
        foreach($batch['rows'] as $row) {
            if($row['category_id']!==null&&!isset($names[$row['category_id']]))throw new ApiException('A category changed. Preview the file again.','IMPORT_CHANGED',409);
            $childId=$row['subcategory_id']??null;
            if($childId!==null&&(!isset($subcategoryNames[$childId])||$subcategoryNames[$childId]['category_id']!==$row['category_id']))throw new ApiException('A subcategory changed. Preview the file again.','IMPORT_CHANGED',409);
            [$normalized,$errors]=self::normalize([$row['title'],$row['description'],$row['category_id']===null?'Uncategorized':$names[$row['category_id']],
                $row['due_date'],$row['due_time'],$row['priority'],(string)$row['completion_reward'],(string)$row['failure_penalty'],$childId===null?'':$subcategoryNames[$childId]['name']],$categories,$subcategories);
            if($errors)throw new ApiException('Import rows changed. Preview the file again.','IMPORT_CHANGED',409);$rows[]=$normalized;
        }
        $tokens=$_SESSION['_merotask_tokens']??null;if(!$tokens instanceof SessionTokens)throw ApiSecurity::authenticationRequired();
        try{$result=$this->client->request('POST','/rest/v1/rpc/import_tasks',['p_batch'=>$batch['id'],'p_rows'=>$rows,'p_timezone'=>$timezone],$tokens->accessToken())->data;}
        catch(SupabaseException){throw new ApiException('Import could not be confirmed. Reload tasks or preview again before retrying.','IMPORT_UNAVAILABLE',503);}
        if(!is_array($result)||!is_int($result['imported']??null)||!is_int($result['duplicates']??null))throw new ApiException('Import confirmation unavailable. Reload tasks before retrying.','IMPORT_UNAVAILABLE',503);
        return $result;
    }
}
