<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Reports.php';
require_once dirname(__DIR__,2).'/app/Support/BreakPeriods.php';
use MeroTask\Support\{Auth,ApiSecurity,ApiRouter,ApiRequest,SessionSecurity,Uuid,Tasks,Loyalty,BreakPeriods,Environment,SupabaseHttpClient,SupabaseConfig,SupabaseTransport,SupabaseCurlTransport};
function break_report_assert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');$values=Environment::read(dirname(__DIR__,2).'/.env.local');
$transport=new class implements SupabaseTransport{
    public array $paths=[];private SupabaseCurlTransport $inner;
    public function __construct(){$this->inner=new SupabaseCurlTransport();}
    public function send(string $url,#[SensitiveParameter] array $options):array{$this->paths[]=parse_url($url,PHP_URL_PATH);return $this->inner->send($url,$options);}
};
$client=new SupabaseHttpClient(new SupabaseConfig($values['SUPABASE_URL'],$values['SUPABASE_PUBLISHABLE_KEY'],'local','development'),$transport);
if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException('Local Supabase required.');
$auth=new Auth($client);$user=null;$today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
$router=new ApiRouter($client);$register=require dirname(__DIR__,2).'/app/Api/routes.php';$register($router,$client);
$generate=static function(array $body)use($router):array{SessionSecurity::start();return $router->dispatch(new ApiRequest('POST','reports/generate',body:$body,headers:['x-csrf-token'=>ApiSecurity::csrfToken()]))->payload()['data']['report'];};
try{
    $password=bin2hex(random_bytes(20)).'Aa9!';$auth->submit(['email'=>'break-reports-'.bin2hex(random_bytes(10)).'@example.com','password'=>$password,'password_confirmation'=>$password,'full_name'=>'Disposable Break Reports'],true);
    $user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];$tasks=new Tasks($client,$user);$loyalty=new Loyalty($client,$user);$breaks=new BreakPeriods($client,$user);
    foreach([
        ['title'=>'Normal overdue','failure_penalty'=>5,'due_at'=>gmdate(DATE_ATOM,time()-60)],
        ['title'=>'Missed habit','failure_penalty'=>7,'due_at'=>gmdate(DATE_ATOM,time()-60),'source_routine_id'=>Uuid::generate(),'scheduled_date'=>$today],
        ['title'=>'Completed habit','completion_reward'=>11,'source_routine_id'=>Uuid::generate(),'scheduled_date'=>$today],
        ['title'=>'Suspended habit','failure_penalty'=>23,'completion_reward'=>29,'source_routine_id'=>Uuid::generate(),'scheduled_date'=>$today],
    ] as $row)$client->request('POST','/rest/v1/tasks',$row+['user_id'=>$user->id,'due_date'=>$today],$tokens->accessToken());
    $done=array_values(array_filter($tasks->all(),fn($task)=>$task['title']==='Completed habit'))[0];$tasks->status(['id'=>$done['id'],'revision'=>$done['revision'],'status'=>'completed']);
    $oldRequest=['request_id'=>Uuid::generate(),'type'=>'daily','date'=>$today];$oldReport=$generate($oldRequest);
    $breaks->create(['mode'=>'immediate','reason'=>'Report fixture']);$all=$tasks->all();
    $paused=array_values(array_filter($all,fn($task)=>$task['status']==='suspended'))[0];
    break_report_assert(end($paused['history'])['to']==='suspended'&&!task_is_overdue($paused,new DateTimeImmutable($today)),'Suspended history or Overdue exclusion changed.');
    break_report_assert(count(array_filter($all,fn($task)=>$task['status']==='missed'))===1,'Suspended counted as Missed.');
    $ledger=$loyalty->snapshot();break_report_assert($ledger['balance']===-1&&$ledger['deducted']===12&&count($ledger['transactions'])===3,'Suspended received LP or prior penalties changed.');
    foreach(['daily','custom','weekly','monthly','recurring','loyalty'] as $type){
        $transport->paths=[];$report=$generate(['request_id'=>Uuid::generate(),'type'=>$type,'date'=>in_array($type,['monthly','recurring','loyalty'],true)?substr($today,0,7):$today,'start'=>$today,'end'=>$today]);
        $counts=array_count_values($transport->paths);break_report_assert(($counts['/rest/v1/tasks']??0)===1&&($counts['/rest/v1/loyalty_transactions']??0)===1&&!isset($counts['/rest/v1/break_periods']),'Reports added a task, ledger or break read.');
        $snapshot=$report['snapshot'];$metrics=array_column($snapshot['metrics'],1,0);
        if($type==='loyalty'){
            break_report_assert($metrics['Earned']==='11 LP'&&$metrics['Penalties']==='12 LP'&&$metrics['Net LP']==='-1 LP','LP reporting changed.');
        }else{
            $eligible=$type==='recurring'?2:3;
            break_report_assert($metrics['Completed']==='1 / '.$eligible&&$metrics['Tasks planned']===$eligible&&$metrics['Suspended']===1,'Completion denominator includes Suspended.');
            if(in_array($type,['daily','custom'],true))break_report_assert(count(array_filter($snapshot['rows'],fn($row)=>$row[1]==='Suspended'))===1&&count(array_filter($snapshot['rows'],fn($row)=>$row[1]==='Missed'))===1,'Task detail omitted Suspended/Missed.');
            else break_report_assert(end($snapshot['columns'])==='Suspended'&&array_sum(array_column($snapshot['rows'],1))===1&&array_sum(array_column($snapshot['rows'],2))===$eligible&&array_sum(array_column($snapshot['rows'],3))===1,'Grouped completion or Suspended totals changed.');
        }
    }
    break_report_assert($generate($oldRequest)['snapshot']===$oldReport['snapshot'],'Existing saved report was rewritten.');
    break_report_assert($loyalty->snapshot()['transactions']===$ledger['transactions'],'Report generation changed LP history.');
}finally{
    if($user!==null){foreach($breaks->snapshot()['periods'] as $period)$breaks->resume(['id'=>$period['id']]);foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);$auth->logout();}
}
echo "Break Reports passed: all six report types, eligible denominators, grouped Suspended counts, retained Missed/Completed/Overdue behavior, unchanged LP/saved snapshots, task history and no added reads.\n";
