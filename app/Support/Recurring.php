<?php
declare(strict_types=1);
namespace MeroTask\Support;
require_once __DIR__.'/Schedule.php';
require_once __DIR__.'/UserSettings.php';
require_once __DIR__.'/Categories.php';

final class Recurring
{
    private readonly string $timezone;
    private readonly string $today;
    public function __construct(private readonly SupabaseHttpClient $client,private readonly AuthenticatedUser $user)
    {
        $this->timezone=(new UserSettings($client,$user))->get()['timezone'];
        $this->today=(new \DateTimeImmutable('now',new \DateTimeZone($this->timezone)))->format('Y-m-d');
    }

    private function request(string $method,string $path, mixed $body=null,array $query=[]):mixed
    {
        $tokens=$_SESSION['_merotask_tokens']??null;
        if(!$tokens instanceof SessionTokens)throw ApiSecurity::authenticationRequired();
        try{return $this->client->request($method,$path,$body,$tokens->accessToken(),$query)->data;}
        catch(SupabaseException){throw new ApiException('Unable to update routines. Please try again.','ROUTINE_UNAVAILABLE',503);}
    }

    private function rows():array
    {
        // Optional retry fields arrive with the forward migration; keep older schemas readable pending deployment.
        $rows=$this->request('GET','/rest/v1/routines',query:['select'=>'*,categories(name),subcategories(name)',
            'user_id'=>'eq.'.$this->user->id,'order'=>'created_at.asc','limit'=>1000]);
        if(!is_array($rows)||!array_is_list($rows))throw new ApiException('Unable to load routines.','ROUTINE_UNAVAILABLE',503);
        return $rows;
    }

    public function all():array
    {
        return array_map(function(array $row):array {
            $config=Schedule::validate($row['config']);
            return $config+['id'=>$row['id'],'category'=>$row['categories']['name']??'Uncategorized','subcategory_id'=>$row['subcategory_id']??null,'subcategory'=>$row['subcategories']['name']??null,'active'=>$row['active'],
                'revision'=>$row['revision'],'generated_count'=>$row['generated_count'],'cursor_date'=>$row['cursor_date'],
                'nextOccurrence'=>$row['active']?Schedule::next($config,$row['cursor_date'],$this->today,$row['generated_count']):''];
        },$this->rows());
    }

    public function sync():int
    {
        $generated=0;
        foreach($this->rows() as $row) {
            $retry=($row['break_retry_date']??null)===$this->today
                &&($row['break_retry_revision']??null)===$row['revision'];
            if($row['cursor_date']!==null&&$row['cursor_date']>=$this->today&&!$retry)continue;
            $config=Schedule::validate($row['config']);
            // The RPC applies the occurrence-count cap after excluding break-covered dates.
            $candidates=$config;
            if($candidates['endCondition']==='after_occurrences')$candidates['endCondition']='never';
            $canGenerate=$row['active']&&($config['endCondition']!=='after_occurrences'||$row['generated_count']<$config['occurrenceCount']);
            $candidateCursor=$retry?(new \DateTimeImmutable($this->today))->modify('-1 day')->format('Y-m-d'):$row['cursor_date'];
            $dates=$canGenerate?Schedule::dates($candidates,$candidateCursor,$this->today,$row['generated_count']):[];
            $count=$this->request('POST','/rest/v1/rpc/generate_routine',[
                'p_id'=>$row['id'],'p_revision'=>$row['revision'],'p_dates'=>$dates,'p_through'=>$this->today,'p_timezone'=>$this->timezone
            ]);
            if(!is_int($count))throw new ApiException('Unable to generate routine tasks.','ROUTINE_UNAVAILABLE',503);
            $generated+=$count;
        }
        return $generated;
    }

    private function existing(array $input):array
    {
        if(!Uuid::isValid($input['id']??null))throw ApiException::validation(['id'=>'Invalid routine.']);
        foreach($this->rows() as $row)if($row['id']===$input['id']) {
            if(($input['revision']??null)!==$row['revision'])throw new ApiException('Routine changed. Reload and try again.','ROUTINE_CONFLICT',409);
            return $row;
        }
        throw new ApiException('Routine not found.','ROUTINE_NOT_FOUND',404);
    }

    public function save(array $input):array
    {
        $config=Schedule::validate($input);
        if(!is_bool($input['active']??null))throw ApiException::validation(['active'=>'Choose active or paused.']);
        $categoryId=null;$category=$input['category']??'Uncategorized';
        if($category!==''&&$category!=='Uncategorized') {
            foreach((new Categories($this->client,$this->user))->all() as $row)if($row['name']===$category)$categoryId=$row['id'];
            if($categoryId===null)throw ApiException::validation(['category'=>'Choose one of your categories.']);
        }
        $row=($input['id']??null)!==null ? $this->existing($input) : null;
        $subcategory=array_key_exists('subcategory_id',$input) ? $input['subcategory_id']
            : (($row['category_id']??null)===$categoryId ? ($row['subcategory_id']??null) : null);
        if ($subcategory==='') $subcategory=null;
        if ($subcategory!==null) {
            if (!Uuid::isValid($subcategory)||$categoryId===null) throw ApiException::validation(['subcategory_id'=>'Choose a subcategory belonging to the selected category.']);
            require_once __DIR__.'/Subcategories.php';
            $valid=false;
            foreach ((new Subcategories($this->client,$this->user))->all() as $child) {
                if ($child['id']===$subcategory && $child['category_id']===$categoryId) $valid=true;
            }
            if (!$valid) throw ApiException::validation(['subcategory_id'=>'Choose one of your subcategories under the selected category.']);
        }
        $body=['config'=>$config,'category_id'=>$categoryId,'subcategory_id'=>$subcategory,'active'=>$input['active']];
        if($row!==null) {
            // Materialize through today with the original template before applying future changes.
            $this->sync();
            $body['revision']=$row['revision']+1;$body['cursor_date']=$this->today;
            $result=$this->request('PATCH','/rest/v1/routines',$body,['user_id'=>'eq.'.$this->user->id,'id'=>'eq.'.$row['id'],'revision'=>'eq.'.$row['revision']]);
        } else {
            $body['user_id']=$this->user->id;
            if(!$input['active'])$body['cursor_date']=$this->today;
            $result=$this->request('POST','/rest/v1/routines',$body);
        }
        if(!is_array($result)||count($result)!==1)throw new ApiException('Routine changed. Reload and try again.','ROUTINE_CONFLICT',409);
        $this->sync();
        return $this->all();
    }

    public function toggle(array $input):array
    {
        $row=$this->existing($input);$this->sync();
        $result=$this->request('PATCH','/rest/v1/routines',['active'=>!$row['active'],'cursor_date'=>$this->today,'revision'=>$row['revision']+1],
            ['user_id'=>'eq.'.$this->user->id,'id'=>'eq.'.$row['id'],'revision'=>'eq.'.$row['revision']]);
        if(!is_array($result)||count($result)!==1)throw new ApiException('Routine changed. Reload and try again.','ROUTINE_CONFLICT',409);
        return $this->all();
    }

    public function delete(array $input):array
    {
        $row=$this->existing($input);$this->sync();
        $result=$this->request('DELETE','/rest/v1/routines',query:['user_id'=>'eq.'.$this->user->id,'id'=>'eq.'.$row['id'],'revision'=>'eq.'.$row['revision']]);
        if(!is_array($result)||count($result)!==1)throw new ApiException('Routine changed. Reload and try again.','ROUTINE_CONFLICT',409);
        return $this->all();
    }
}
