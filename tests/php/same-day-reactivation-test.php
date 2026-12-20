<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Tasks.php';
require_once dirname(__DIR__,2).'/app/Support/BreakPeriods.php';
require_once dirname(__DIR__,2).'/app/Support/Loyalty.php';
use MeroTask\Support\{Auth,ApiSecurity,Tasks,BreakPeriods,Loyalty,Uuid};
function same_day_assert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');$client=require dirname(__DIR__,2).'/config/supabase.php';
if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException('Local Supabase required.');
$auth=new Auth($client);$user=null;
try{
    $password=bin2hex(random_bytes(20)).'Aa9!';$auth->submit(['email'=>'same-day-'.bin2hex(random_bytes(10)).'@example.com','password'=>$password,'password_confirmation'=>$password,'full_name'=>'Disposable Resume Check'],true);
    $user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];$tasks=new Tasks($client,$user);$breaks=new BreakPeriods($client,$user);$loyalty=new Loyalty($client,$user);
    $now=time();$today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
    foreach([
        ['title'=>'Due after resume','due_at'=>gmdate(DATE_ATOM,$now+6),'failure_penalty'=>5],
        ['title'=>'Due during break','due_at'=>gmdate(DATE_ATOM,$now+1),'failure_penalty'=>19],
        ['title'=>'Reward after resume','completion_reward'=>7],
    ] as $row)$client->request('POST','/rest/v1/tasks',$row+['user_id'=>$user->id,'due_date'=>$today,'scheduled_date'=>$today,'source_routine_id'=>Uuid::generate()],$tokens->accessToken());
    $find=fn(string $title)=>array_values(array_filter($tasks->all(),fn($task)=>$task['title']===$title))[0];
    $snapshot=$breaks->create(['mode'=>'immediate']);$ids=array_column($tasks->all(),'id');
    sleep(2);$breaks->resume(['id'=>$snapshot['periods'][0]['id']]);
    same_day_assert($find('Due after resume')['status']==='pending','Future deadline not restored.');
    same_day_assert($find('Due during break')['status']==='suspended','Deadline missed during break lost protection.');
    $reward=$find('Reward after resume');$tasks->status(['id'=>$reward['id'],'revision'=>$reward['revision'],'status'=>'completed']);
    $reward=$find('Reward after resume');$tasks->status(['id'=>$reward['id'],'revision'=>$reward['revision'],'status'=>'pending']);
    $reward=$find('Reward after resume');$tasks->status(['id'=>$reward['id'],'revision'=>$reward['revision'],'status'=>'completed']);
    $remaining=$now+7-time();if($remaining>0)sleep($remaining);
    $loyalty->sync();$ledger=$loyalty->snapshot();
    same_day_assert($ledger['earned']===7&&$ledger['deducted']===5&&$ledger['balance']===2&&count($ledger['transactions'])===2,'Post-resume penalty/reward or break protection incorrect.');
    same_day_assert($find('Due after resume')['status']==='missed'&&$find('Due during break')['status']==='suspended','Expired lifecycle incorrect.');
    $loyalty->sync();$loyalty->sync();same_day_assert($loyalty->snapshot()['transactions']===$ledger['transactions']&&array_column($tasks->all(),'id')===$ids,'Repeated sync duplicated LP or occurrences.');
}finally{
    if($user!==null){foreach($breaks->snapshot()['periods'] as $period)$breaks->resume(['id'=>$period['id']]);foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);$auth->logout();}
}
echo "Same-day resume passed: unexpired restoration, protected break deadline, post-resume penalty, one reward/penalty and stable occurrence IDs.\n";
