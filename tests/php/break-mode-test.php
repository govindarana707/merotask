<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/BreakPeriods.php';
require_once dirname(__DIR__,2).'/app/Support/Recurring.php';
require_once dirname(__DIR__,2).'/app/Support/Tasks.php';
require_once dirname(__DIR__,2).'/app/Support/Loyalty.php';
use MeroTask\Support\{Auth,ApiSecurity,ApiException,ApiRouter,ApiRequest,SessionSecurity,SupabaseException,BreakPeriods,Recurring,Tasks,Loyalty,Schedule};
function break_assert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function break_reject(string $code,callable $action):void{try{$action();}catch(ApiException $error){break_assert($error->errorCode()===$code,'Unexpected rejection: '.$error->errorCode());return;}throw new RuntimeException('Expected '.$code);}
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');$client=require dirname(__DIR__,2).'/config/supabase.php';
if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException('Local Supabase required.');
$auth=new Auth($client);$password=bin2hex(random_bytes(20)).'Aa9!';$accounts=[];
$now=new DateTimeImmutable('now',new DateTimeZone('UTC'));$day=$now->setTimezone(new DateTimeZone('Asia/Kathmandu'))->setTime(0,0);$today=$day->format('Y-m-d');
try{
    foreach(['other','owner'] as $label){$email='break-'.$label.'-'.bin2hex(random_bytes(10)).'@example.com';$auth->submit(['email'=>$email,'password'=>$password,'password_confirmation'=>$password,'full_name'=>'Disposable Break Test'],true);$accounts[]=$email;}
    $user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];$breaks=new BreakPeriods($client,$user);$tasks=new Tasks($client,$user);$routines=new Recurring($client,$user);$loyalty=new Loyalty($client,$user);
    $router=new ApiRouter($client);$register=require dirname(__DIR__,2).'/app/Api/routes.php';$register($router,$client);
    break_reject('CSRF_INVALID',fn()=>$router->dispatch(new ApiRequest('POST','breaks/create',body:['mode'=>'immediate'])));
    $request=static function(string $operation,array $body)use($router):array{
        SessionSecurity::start();return $router->dispatch(new ApiRequest('POST','breaks/'.$operation,body:$body,headers:['x-csrf-token'=>ApiSecurity::csrfToken()]))->payload()['data'];
    };
    $normal=$tasks->save(['title'=>'Normal pre-break overdue','due_date'=>$day->modify('-1 day')->format('Y-m-d'),'failure_penalty'=>5]);
    $config=Schedule::validate(['name'=>'Daily break habit','frequency'=>'daily','startDate'=>$day->modify('-1 day')->format('Y-m-d'),'failurePenalty'=>3,'completionReward'=>7]);
    $routine=$routines->save($config+['category'=>'Uncategorized','active'=>true])[0];
    $find=fn($rows,$name)=>array_values(array_filter($rows,fn($row)=>$row['title']===$name))[0];
    $done=$find($tasks->save(['title'=>'Completed before break','due_date'=>$today,'completion_reward'=>11]),'Completed before break');
    $tasks->status(['id'=>$done['id'],'revision'=>$done['revision'],'status'=>'completed']);
    $timed=$client->request('POST','/rest/v1/tasks',['user_id'=>$user->id,'title'=>'Habit deadline before break','due_date'=>$today,'due_at'=>$now->modify('-1 minute')->format(DATE_ATOM),'source_routine_id'=>'a1111111-1111-4111-8111-111111111111','scheduled_date'=>$today,'failure_penalty'=>7],$tokens->accessToken())->data[0];
    $scheduled=$request('create',['mode'=>'scheduled','start_date'=>$day->modify('+2 days')->format('Y-m-d'),'resume_date'=>$day->modify('+4 days')->format('Y-m-d'),'reason'=>'Planned leave']);$planned=$scheduled['periods'][0];
    break_assert((new DateTimeImmutable($planned['starts_at']))->getTimestamp()===$day->modify('+2 days')->getTimestamp()&&$planned['timezone']==='Asia/Kathmandu','Configured timezone not captured.');
    break_reject('BREAK_OVERLAP',fn()=>$breaks->create(['mode'=>'scheduled','start_date'=>$day->modify('+3 days')->format('Y-m-d'),'resume_date'=>$day->modify('+5 days')->format('Y-m-d')]));
    break_reject('VALIDATION_ERROR',fn()=>$breaks->create(['mode'=>'scheduled','start_date'=>$day->modify('-1 day')->format('Y-m-d')]));
    $cancelled=$request('resume',['id'=>$planned['id']]);break_assert($cancelled['periods'][0]['cancelled_at']!==null,'Scheduled cancellation failed.');
    break_assert($breaks->resume(['id'=>$planned['id']])['periods']===$cancelled['periods'],'Cancellation was not idempotent.');
    $snapshot=$breaks->create(['mode'=>'immediate','reason'=>'Rest <private>']);$active=array_values(array_filter($snapshot['periods'],fn($row)=>$row['reason']==='Rest <private>'))[0];
    break_assert($active['ends_at']===null&&strtotime($active['starts_at'])>=time()-5,'Immediate indefinite break was backdated.');
    break_reject('BREAK_OVERLAP',fn()=>$breaks->create(['mode'=>'immediate']));
    $all=$tasks->all();$protected=array_values(array_filter($all,fn($task)=>$task['source_routine_id']===$routine['id']&&$task['scheduled_date']===$today))[0];
    break_assert($protected['status']==='suspended'&&$protected['break_id']===$active['id']&&!task_is_overdue($protected,$day),'Already-generated occurrence not protected.');
    break_assert($find($all,'Habit deadline before break')['status']==='missed','Pre-break expired habit was incorrectly excused.');
    $prior=$loyalty->snapshot();break_assert($prior['balance']===-4&&$prior['earned']===11&&$prior['deducted']===15,'Pre-break penalties or earlier reward changed.');
    break_reject('HABIT_SUSPENDED',fn()=>$tasks->status(['id'=>$protected['id'],'revision'=>$protected['revision'],'status'=>'completed']));
    try{$client->request('PATCH','/rest/v1/tasks',['status'=>'completed'],$tokens->accessToken(),['id'=>'eq.'.$protected['id'],'user_id'=>'eq.'.$user->id]);throw new RuntimeException('Direct suspended completion allowed.');}catch(SupabaseException $error){break_assert($error->httpStatus===400,'Unexpected direct completion result.');}
    $normalToday=$find($tasks->save(['title'=>'Normal during break','due_date'=>$today,'completion_reward'=>2]),'Normal during break');
    $tasks->status(['id'=>$normalToday['id'],'revision'=>$normalToday['revision'],'status'=>'completed']);
    break_assert($loyalty->balance()===-2,'Normal tasks stopped awarding their configured reward.');
    // No task exists yet: generation must retain today's retry across Break Mode.
    $missing=$client->request('POST','/rest/v1/routines',['user_id'=>$user->id,'config'=>Schedule::validate([
        'name'=>'Missing during break','frequency'=>'daily','startDate'=>$today,'completionReward'=>4]),'active'=>true],$tokens->accessToken())->data[0];
    break_assert($routines->sync()===0,'Generated a missing occurrence during break.');
    break_assert(!array_filter($tasks->all(),fn($task)=>$task['source_routine_id']===$missing['id']),'Missing occurrence appeared during break.');
    $resumed=$breaks->resume(['id'=>$active['id']]);$period=array_values(array_filter($resumed['periods'],fn($row)=>$row['id']===$active['id']))[0];
    break_assert($period['resumed_at']!==null&&$period['reason']==='Rest <private>','Manual resume removed history.');
    $recovered=$find($tasks->all(),'Missing during break');
    break_assert($recovered['status']==='pending'&&$recovered['scheduled_date']===$today&&$recovered['break_id']===null,'Resume did not generate missing same-day occurrence.');
    $routines->sync();$loyalty->sync();$ids=array_column($tasks->all(),'id');$ledger=$loyalty->snapshot()['transactions'];
    $routines->sync();$loyalty->sync();break_assert(array_column($tasks->all(),'id')===$ids&&$loyalty->snapshot()['transactions']===$ledger,'Resume/repeated sync duplicated tasks or LP events.');
    $next=array_values(array_filter($routines->all(),fn($row)=>$row['id']===$routine['id']))[0]['nextOccurrence'];break_assert($next===$day->modify('+1 day')->format('Y-m-d'),'Normal next schedule changed.');
    $auth->submit(['email'=>$accounts[0],'password'=>$password],false);$other=new BreakPeriods($client,ApiSecurity::requireAuthenticatedUser($client));
    break_assert($other->snapshot()['periods']===[],'Break history leaked across owners.');break_reject('BREAK_NOT_FOUND',fn()=>$other->resume(['id'=>$active['id']]));
}finally{
    foreach($accounts as $email){$auth->submit(['email'=>$email,'password'=>$password],false);$user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];$breaks=new BreakPeriods($client,$user);foreach($breaks->snapshot()['periods'] as $period)$breaks->resume(['id'=>$period['id']]);$tasks=new Tasks($client,$user);foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);$client->request('DELETE','/rest/v1/routines',accessToken:$tokens->accessToken(),query:['user_id'=>'eq.'.$user->id]);}
    $auth->logout();
}
echo "Break Mode checks passed: immediate/scheduled/indefinite periods, timezone capture, overlap/backdate rejection, resume/cancel history, owner isolation, existing-habit protection, normal tasks and preserved pre-break LP.\n";
