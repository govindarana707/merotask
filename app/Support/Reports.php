<?php
declare(strict_types=1);
namespace MeroTask\Support;
require_once __DIR__.'/Tasks.php';
require_once __DIR__.'/Loyalty.php';
require_once __DIR__.'/Recurring.php';

final class Reports
{
    public function __construct(private readonly SupabaseHttpClient $client,private readonly AuthenticatedUser $user) {}
    private function request(string $method,mixed $body=null,array $query=[]):mixed
    {
        $tokens=$_SESSION['_merotask_tokens']??null;if(!$tokens instanceof SessionTokens)throw ApiSecurity::authenticationRequired();
        return $this->client->request($method,'/rest/v1/reports',$body,$tokens->accessToken(),['user_id'=>'eq.'.$this->user->id]+$query)->data;
    }
    private static function format(array $row):array
    {
        return $row+['start'=>$row['starts_on'],'end'=>$row['ends_on'],'generated'=>$row['created_at'],
            'period'=>$row['starts_on']===$row['ends_on']?$row['starts_on']:$row['starts_on'].' - '.$row['ends_on'],
            'download_url'=>app_url('report.php?id='.$row['id'])];
    }
    public function all():array
    {
        $all=[];$offset=0;
        do {$rows=$this->request('GET',query:['order'=>'created_at.desc,id.desc','limit'=>1000,'offset'=>$offset]);
            if(!is_array($rows)||!array_is_list($rows))throw new SupabaseException('INVALID_RESPONSE');
            foreach($rows as $row)$all[]=self::format($row);$offset+=count($rows);
        }while(count($rows)===1000);
        return $all;
    }
    public function find(string $id):array
    {
        if(!Uuid::isValid($id))throw new ApiException('Report not found.','REPORT_NOT_FOUND',404);
        $rows=$this->request('GET',query:['id'=>'eq.'.$id,'limit'=>1]);
        if(!is_array($rows)||!isset($rows[0]))throw new ApiException('Report not found.','REPORT_NOT_FOUND',404);
        return self::format($rows[0]);
    }
    public function generate(array $input):array
    {
        $types=require dirname(__DIR__).'/Data/report_types.php';$type=$input['type']??null;
        if(!is_string($type)||!isset($types[$type])||!Uuid::isValid($input['request_id']??null))throw ApiException::validation(['type'=>'Choose a report type.']);
        $from=$input['start']??'';$to=$input['end']??'';$date=$input['date']??'';
        if($type!=='custom') {
            if(in_array($type,['monthly','loyalty','recurring'],true)) {
                if(!is_string($date)||preg_match('/\A\d{4}-\d{2}\z/D',$date)!==1||!Schedule::date($date.'-01'))throw ApiException::validation(['date'=>'Choose a valid month.']);
                $point=new \DateTimeImmutable($date.'-01');$from=$point->format('Y-m-d');$to=$point->modify('last day of this month')->format('Y-m-d');
            } else {
                if(!Schedule::date($date))throw ApiException::validation(['date'=>'Choose a valid date.']);
                $point=new \DateTimeImmutable($date);
                if($type==='weekly')$point=$point->modify('monday this week');
                $from=$point->format('Y-m-d');$to=$type==='weekly'?$point->modify('+6 days')->format('Y-m-d'):$from;
            }
        }
        if(!Schedule::date($from)||!Schedule::date($to)||$to<$from)throw ApiException::validation(['date'=>'Choose a valid reporting range.']);
        $title=$input['title']??'';
        if(!is_string($title)||preg_match('/\A.{0,100}\z/usD',$title)!==1)throw ApiException::validation(['title'=>'Use up to 100 characters.']);
        $prior=$this->request('GET',query:['request_id'=>'eq.'.$input['request_id'],'limit'=>1]);
        if(isset($prior[0]))return self::format($prior[0]);
        $timezone=(new UserSettings($this->client,$this->user))->get()['timezone'];
        (new Recurring($this->client,$this->user))->sync();
        $ledger=(new Loyalty($this->client,$this->user))->snapshot(true)['transactions'];
        $allTasks=(new Tasks($this->client,$this->user))->all();
        $suspendedIds=array_fill_keys(array_column(array_filter($allTasks,static fn($task)=>$task['status']==='suspended'),'id'),true);
        $tasks=array_values(array_filter($allTasks,static fn($task)=>$task['due_date']>=$from&&$task['due_date']<=$to&&($type!=='recurring'||$task['source_routine_id']!==null)));
        $entries=array_values(array_filter($ledger,static function($row)use($timezone,$from,$to,$suspendedIds):bool {
            if($row['kind']==='penalty'&&isset($suspendedIds[$row['task_id']??'']))return false;
            $day=(new \DateTimeImmutable($row['created_at']))->setTimezone(new \DateTimeZone($timezone))->format('Y-m-d');return $day>=$from&&$day<=$to;
        }));
        $eligible=array_filter($tasks,static fn($task)=>$task['status']!=='suspended');
        $suspended=count($tasks)-count($eligible);
        $completed=count(array_filter($eligible,static fn($task)=>$task['status']==='completed'));$net=array_sum(array_column($entries,'points'));
        $metrics=[['Tasks planned',count($eligible)],['Completed',$completed.' / '.count($eligible)],['Net LP',$net.' LP']];
        if($suspended>0)$metrics[]=['Suspended',$suspended];
        $columns=['Task','Status','Due date'];$rows=array_map(static fn($task)=>[$task['title'],ucfirst(str_replace('_',' ',$task['status'])),$task['due_date']],$tasks);
        if($type==='weekly') {
            $columns=['Date','Completed','Planned'];if($suspended>0)$columns[]='Suspended';$rows=[];
            for($day=new \DateTimeImmutable($from);$day->format('Y-m-d')<=$to;$day=$day->modify('+1 day')) {
                $group=array_filter($tasks,static fn($task)=>$task['due_date']===$day->format('Y-m-d'));
                $paused=count(array_filter($group,static fn($task)=>$task['status']==='suspended'));
                $row=[$day->format('Y-m-d'),count(array_filter($group,static fn($task)=>$task['status']==='completed')),count($group)-$paused];
                if($suspended>0)$row[]=$paused;$rows[]=$row;
            }
        } elseif(in_array($type,['monthly','recurring'],true)) {
            $groups=[];
            foreach($tasks as $task){$key=$type==='monthly'?$task['category']:$task['title'];$groups[$key]??=[0,0,0];if($task['status']==='suspended')$groups[$key][2]++;else$groups[$key][1]++;if($task['status']==='completed')$groups[$key][0]++;}
            $columns=[$type==='monthly'?'Category':'Routine','Completed','Planned'];if($suspended>0)$columns[]='Suspended';$rows=[];
            foreach($groups as $name=>[$done,$total,$paused]){$row=[$name,$done,$total];if($suspended>0)$row[]=$paused;$rows[]=$row;}
        } elseif($type==='loyalty') {
            $earned=0;$penalty=0;$spent=0;$adjustments=0;foreach($entries as $entry){if($entry['kind']==='reward')$earned+=(int)$entry['points'];elseif($entry['kind']==='penalty')$penalty-=(int)$entry['points'];elseif($entry['kind']==='adjustment')$adjustments+=(int)$entry['points'];else$spent-=(int)$entry['points'];}
            $metrics=[['Earned',$earned.' LP'],['Penalties',$penalty.' LP'],['Redeemed',$spent.' LP'],['Net LP',$net.' LP']];
            if($adjustments!==0)$metrics[]=['Adjustments',$adjustments.' LP'];
            $columns=['Activity','Kind','Points','Recorded'];$rows=array_map(static fn($row)=>[$row['task_name'],$row['kind'],$row['points'],
                (new \DateTimeImmutable($row['created_at']))->setTimezone(new \DateTimeZone($timezone))->format('Y-m-d H:i')],array_reverse($entries));
        }
        $snapshot=['metrics'=>$metrics,'columns'=>$columns,'rows'=>array_slice($rows,0,1000),
            'note'=>count($rows)>1000?'Detail limited to 1,000 rows; totals include all matches.':'Task status is current at generation; task cohorts use due dates. LP uses transaction dates.'];
        if($suspended>0&&$type!=='loyalty')$snapshot['note'].=' Suspended habits are excluded from planned/completion totals and do not count as missed or incur LP penalties.';
        $body=['user_id'=>$this->user->id,'request_id'=>$input['request_id'],'type'=>$type,'title'=>trim($title)===''?$types[$type][3]:trim($title),
            'description'=>$types[$type][4],'starts_on'=>$from,'ends_on'=>$to,'timezone'=>$timezone,'snapshot'=>$snapshot];
        try{$saved=$this->request('POST',$body);}catch(SupabaseException $error){
            if($error->httpStatus!==409)throw $error;$saved=$this->request('GET',query:['request_id'=>'eq.'.$input['request_id'],'limit'=>1]);
        }
        if(!isset($saved[0]))throw new SupabaseException('INVALID_RESPONSE');return self::format($saved[0]);
    }
}
