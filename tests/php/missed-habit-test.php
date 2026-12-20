<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Tasks.php';
require_once dirname(__DIR__,2).'/app/Support/Recurring.php';
require_once dirname(__DIR__,2).'/app/Support/Loyalty.php';
use MeroTask\Support\{Auth,ApiSecurity,ApiRequest,ApiRouter,ApiException,SupabaseException,Tasks,TaskLifecycle,Schedule,Loyalty,Recurring,SessionSecurity,Uuid};
function missed_assert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function missed_reject(callable $action):void {
    try{$action();}catch(ApiException $error){missed_assert($error->errorCode()==='HABIT_MISSED','Unexpected rejection.');return;}
    throw new RuntimeException('Missed habit mutation accepted.');
}
$boundary=['source_routine_id'=>'habit','status'=>'pending','due_date'=>'2026-12-20','due_timezone'=>'Asia/Kathmandu'];
missed_assert(!TaskLifecycle::isMissed($boundary,new DateTimeImmutable('2026-12-20T18:14:59Z')),'Habit expired before Kathmandu midnight.');
missed_assert(TaskLifecycle::isMissed($boundary,new DateTimeImmutable('2026-12-20T18:15:00Z')),'Kathmandu midnight not respected.');
missed_assert(!TaskLifecycle::isMissed(array_replace($boundary,['due_timezone'=>'UTC']),new DateTimeImmutable('2026-12-20T18:15:00Z')),'Captured timezone ignored.');
missed_assert(!TaskLifecycle::isMissed(array_replace($boundary,['status'=>'completed']),new DateTimeImmutable('2026-12-21T00:00:00Z')),'Completed habit changed to missed.');
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');$client=require dirname(__DIR__,2).'/config/supabase.php';
if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException('Local Supabase required.');
$auth=new Auth($client);$password=bin2hex(random_bytes(20)).'Aa9!';$user=null;
try {
    $auth->submit(['email'=>'missed-habit-'.bin2hex(random_bytes(12)).'@example.com','password'=>$password,'password_confirmation'=>$password,'full_name'=>'Disposable Missed Habit Test'],true);
    $user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];$tasks=new Tasks($client,$user);
    $local=new DateTimeImmutable('today',new DateTimeZone('Asia/Kathmandu'));$today=$local->format('Y-m-d');$start=$local->modify('-2 days')->format('Y-m-d');
    $normal=$tasks->save(['title'=>'Normal overdue','due_date'=>$start,'failure_penalty'=>5])[0];
    $config=Schedule::validate(['name'=>'Daily habit','frequency'=>'daily','startDate'=>$start,'failurePenalty'=>3]);
    $routine=$client->request('POST','/rest/v1/routines',['user_id'=>$user->id,'config'=>$config],$tokens->accessToken())->data[0];
    $client->request('POST','/rest/v1/rpc/generate_routine',['p_id'=>$routine['id'],'p_revision'=>0,'p_dates'=>Schedule::dates($config,null,$today,0),'p_through'=>$today,'p_timezone'=>'Asia/Kathmandu'],$tokens->accessToken());
    $past=array_values(array_filter($tasks->all(),fn($task)=>$task['source_routine_id']===$routine['id']&&$task['due_date']<$today));
    missed_assert(count($past)===2&&$past[0]['status']==='missed','Read-side missed classification missing before sync.');
    missed_reject(fn()=>$tasks->status(['id'=>$past[0]['id'],'revision'=>$past[0]['revision'],'status'=>'completed']));
    missed_reject(fn()=>$tasks->save(array_replace($past[0],['due_date'=>$local->modify('+1 day')->format('Y-m-d')])));
    try{$client->request('PATCH','/rest/v1/tasks',['status'=>'completed'],$tokens->accessToken(),['user_id'=>'eq.'.$user->id,'id'=>'eq.'.$past[0]['id']]);throw new RuntimeException('Direct late completion bypassed guard.');}
    catch(SupabaseException $error){missed_assert($error->httpStatus===400,'Unexpected direct mutation result.');}
    $timedConfig=Schedule::validate(['name'=>'Timed habit','frequency'=>'daily','startDate'=>$today]);
    $timed=$client->request('POST','/rest/v1/routines',['user_id'=>$user->id,'config'=>$timedConfig,'active'=>false,'cursor_date'=>$today],$tokens->accessToken())->data[0];
    $client->request('POST','/rest/v1/tasks',['user_id'=>$user->id,'title'=>'Expired timed habit','due_date'=>$today,'due_at'=>gmdate(DATE_ATOM,time()-60),'source_routine_id'=>$timed['id'],'scheduled_date'=>$today,'failure_penalty'=>7],$tokens->accessToken());
    $router=new ApiRouter($client);$register=require dirname(__DIR__,2).'/app/Api/routes.php';$register($router,$client);
    $request=static function(string $method,string $route,array $body=[])use($router):array{
        SessionSecurity::start();$headers=$method==='GET'?[]:['x-csrf-token'=>ApiSecurity::csrfToken()];
        return $router->dispatch(new ApiRequest($method,$route,body:$body,headers:$headers))->payload()['data'];
    };
    $request('POST','recurring/sync');$all=$tasks->all();$missed=array_values(array_filter($all,fn($task)=>$task['status']==='missed'));
    missed_assert(count($missed)===3,'Expected two old and one timed missed habits.');
    $raw=$client->request('GET','/rest/v1/tasks',accessToken:$tokens->accessToken(),query:['user_id'=>'eq.'.$user->id,'status'=>'eq.missed'])->data;
    missed_assert(count($raw)===3,'Missed statuses were not persisted by existing sync.');
    foreach($missed as $task){
        missed_assert(!task_is_overdue($task,$local)&&end($task['history'])['to']==='missed','Missed history/Overdue exclusion failed.');
        $timestamps=array_column($task['history'],'changed_at');$sorted=$timestamps;usort($sorted,fn($a,$b)=>(new DateTimeImmutable($a))<=>(new DateTimeImmutable($b)));
        missed_assert($timestamps===$sorted,'Missed history is not chronological.');
        missed_reject(fn()=>$tasks->status(['id'=>$task['id'],'revision'=>$task['revision'],'status'=>'pending']));
    }
    $dashboard=$request('GET','dashboard/data');
    foreach($missed as $task)missed_assert(!str_contains($dashboard['html'],'id="task-'.$task['id'].'"'),'Missed habit remains in an active Dashboard list.');
    missed_assert(str_contains($dashboard['html'],'id="task-'.$normal['id'].'"'),'Normal overdue task disappeared.');
    $current=array_values(array_filter($all,fn($task)=>$task['source_routine_id']===$routine['id']&&$task['due_date']===$today))[0];
    missed_assert($current['status']==='pending'&&str_contains($dashboard['html'],'id="task-'.$current['id'].'"'),'Next scheduled occurrence was not generated normally.');
    $next=array_values(array_filter((new Recurring($client,$user))->all(),fn($row)=>$row['id']===$routine['id']))[0]['nextOccurrence'];
    missed_assert($next===$local->modify('+1 day')->format('Y-m-d'),'Routine cursor/next date changed.');
    $ledger=(new Loyalty($client,$user))->snapshot();missed_assert($ledger['balance']===-18,'Penalty settlement changed.');
    $ids=array_column($all,'id');$request('POST','recurring/sync');
    missed_assert(array_column($tasks->all(),'id')===$ids&&(new Loyalty($client,$user))->snapshot()['transactions']===$ledger['transactions'],'Repeated sync duplicated tasks or penalties.');
    $report=$request('POST','reports/generate',['request_id'=>Uuid::generate(),'type'=>'custom','start'=>$start,'end'=>$today,'title'=>'Missed history check'])['report'];
    missed_assert(count(array_filter($report['snapshot']['rows'],fn($row)=>$row[1]==='Missed'))===3,'Missed occurrences were lost from report detail.');
    $tasks->status(['id'=>$normal['id'],'revision'=>$normal['revision'],'status'=>'completed']);
    missed_assert((new Loyalty($client,$user))->balance()===-18,'Normal overdue behavior or LP preservation changed.');
} finally {
    if($user!==null){$tokens=$_SESSION['_merotask_tokens'];foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);$client->request('DELETE','/rest/v1/routines',accessToken:$tokens->accessToken(),query:['user_id'=>'eq.'.$user->id]);$auth->logout();}
}
echo "Missed habit checks passed: Kathmandu/date/time boundaries, persisted state, active/Overdue exclusion, report/history retention, late-completion guards, next occurrence, unchanged normal tasks and LP/idempotency.\n";
