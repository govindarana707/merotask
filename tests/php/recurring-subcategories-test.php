<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Subcategories.php';
require_once dirname(__DIR__,2).'/app/Support/Recurring.php';
require_once dirname(__DIR__,2).'/app/Support/Tasks.php';
use MeroTask\Support\{Auth,ApiSecurity,ApiException,Categories,Subcategories,Recurring,Schedule,Tasks};
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');
$client=require dirname(__DIR__,2).'/config/supabase.php';
if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException('Local Supabase required.');
function routine_sub_assert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function routine_sub_reject(callable $action,string $code='VALIDATION_ERROR'):void {
    try {$action();} catch(ApiException $error) {routine_sub_assert($error->errorCode()===$code,'Unexpected error '.$error->errorCode());return;}
    throw new RuntimeException('Invalid routine operation accepted.');
}
$auth=new Auth($client);$password=bin2hex(random_bytes(20)).'Aa9!';$accounts=[];
$today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
$yesterday=(new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d');
try {
    foreach(['a','b'] as $label) {
        $email='routine-sub-'.$label.'-'.bin2hex(random_bytes(12)).'@example.com';
        $auth->submit(['email'=>$email,'password'=>$password,'password_confirmation'=>$password,'full_name'=>'Routine Subcategory Test'],true);$accounts[]=$email;
        $user=ApiSecurity::requireAuthenticatedUser($client);$categories=new Categories($client,$user);$children=new Subcategories($client,$user);
        $parent=$categories->save(['name'=>'Study','icon'=>'book-open'])[0];
        $child=$children->save(['category_id'=>$parent['id'],'name'=>'Reading']);
        if($label==='a'){$ownChild=$child;$ownParent=$parent;}else{$foreignChild=$child;}
    }
    $auth->submit(['email'=>$accounts[0],'password'=>$password],false);$user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];
    $service=new Recurring($client,$user);$tasks=new Tasks($client,$user);$children=new Subcategories($client,$user);$categories=new Categories($client,$user);
    $second=$children->save(['category_id'=>$ownParent['id'],'name'=>'Writing']);
    $categories->save(['name'=>'Personal','icon'=>'user']);
    $base=['name'=>'Daily reading','frequency'=>'daily','startDate'=>$yesterday,'active'=>true,'category'=>'Study','completionReward'=>7,'failurePenalty'=>3,'dueTime'=>'23:59'];
    $routine=$service->save($base+['subcategory_id'=>$ownChild['id']])[0];
    routine_sub_assert($routine['subcategory']==='Reading'&&$routine['generated_count']===2,'Routine selection or catch-up failed.');
    $original=$tasks->all();routine_sub_assert(count($original)===2,'Unexpected catch-up count.');
    foreach($original as $task)routine_sub_assert($task['subcategory_id']===$ownChild['id']&&$task['subcategory']==='Reading'&&$task['scheduled_date']===$task['due_date']&&$task['due_timezone']==='Asia/Kathmandu'&&$task['completion_reward']===7&&$task['failure_penalty']===3,'Occurrence inheritance changed schedule, timezone or LP.');
    $lookup=fn($rows,$id)=>array_values(array_filter($rows,fn($item)=>$item['id']===$id))[0];
    $edit=fn($row,$changes)=>$service->save(array_replace($base,['id'=>$row['id'],'revision'=>$row['revision']],$changes));
    $routine=$lookup($edit($routine,['subcategory_id'=>$second['id']]),$routine['id']);
    routine_sub_assert($tasks->all()===$original,'Editing changed already generated tasks.');
    routine_sub_assert($service->sync()===0,'Repeated sync duplicated occurrences.');
    $routine=$lookup($edit($routine,[]),$routine['id']);
    routine_sub_assert($routine['subcategory_id']===$second['id'],'Omitted field lost selection.');
    foreach([$foreignChild['id'],'bad-id',[]] as $bad)routine_sub_reject(fn()=>$service->save($base+['subcategory_id'=>$bad]));
    routine_sub_reject(fn()=>$service->save(array_replace($base,['category'=>'Personal','subcategory_id'=>$ownChild['id']])));
    routine_sub_reject(fn()=>$service->save(array_replace($base,['category'=>'Uncategorized','subcategory_id'=>$ownChild['id']])));
    $routine=$lookup($edit($routine,['subcategory_id'=>'']),$routine['id']);routine_sub_assert($routine['subcategory_id']===null,'Clear failed.');
    $routine=$lookup($edit($routine,['subcategory_id'=>$second['id']]),$routine['id']);
    $routine=$lookup($edit($routine,['category'=>'Personal']),$routine['id']);routine_sub_assert($routine['subcategory_id']===null,'Parent change did not clear selection.');
    $legacy=$service->save(array_replace($base,['name'=>'Legacy routine','startDate'=>$today,'category'=>'Uncategorized']));
    $legacy=array_values(array_filter($legacy,fn($item)=>$item['name']==='Legacy routine'))[0];routine_sub_assert($legacy['subcategory_id']===null,'Legacy routine failed.');
    // Model an edit after yesterday, then today's generation, without changing the system clock.
    $config=Schedule::validate($base);
    $row=$client->request('POST','/rest/v1/routines',['user_id'=>$user->id,'config'=>$config,'category_id'=>$ownParent['id'],'subcategory_id'=>$ownChild['id']],$tokens->accessToken())->data[0];
    $rpc=fn(array $dates,string $through,int $revision)=>$client->request('POST','/rest/v1/rpc/generate_routine',['p_id'=>$row['id'],'p_revision'=>$revision,'p_dates'=>$dates,'p_through'=>$through,'p_timezone'=>'Asia/Kathmandu'],$tokens->accessToken())->data;
    routine_sub_assert($rpc([$yesterday],$yesterday,0)===1,'Prior day generation failed.');
    $client->request('PATCH','/rest/v1/routines',['subcategory_id'=>$second['id'],'revision'=>1],$tokens->accessToken(),['user_id'=>'eq.'.$user->id,'id'=>'eq.'.$row['id']]);
    routine_sub_assert($rpc([$today],$today,1)===1&&$rpc([$today],$today,1)===0,'Next-day generation/idempotency failed.');
    $generated=array_values(array_filter($tasks->all(),fn($task)=>$task['source_routine_id']===$row['id']));
    foreach($generated as $task)routine_sub_assert($task['subcategory_id']===($task['scheduled_date']===$yesterday?$ownChild['id']:$second['id']),'Future occurrence did not inherit edited subcategory.');
    // Completing an on-time generated occurrence still uses the existing reward rule.
    $onTime=array_values(array_filter($generated,fn($task)=>$task['scheduled_date']===$today))[0];
    $tasks->status(['id'=>$onTime['id'],'revision'=>$onTime['revision'],'status'=>'completed']);
    $points=$client->request('GET','/rest/v1/loyalty_transactions',accessToken:$tokens->accessToken(),query:['user_id'=>'eq.'.$user->id,'task_id'=>'eq.'.$onTime['id'],'kind'=>'eq.reward'])->data;
    routine_sub_assert(count($points)===1&&$points[0]['points']===7,'Generated task LP reward changed.');
    $auth->submit(['email'=>$accounts[1],'password'=>$password],false);$other=new Recurring($client,ApiSecurity::requireAuthenticatedUser($client));
    routine_sub_reject(fn()=>$other->save(array_replace($base,['id'=>$routine['id'],'revision'=>$routine['revision']])),'ROUTINE_NOT_FOUND');
} finally {
    foreach($accounts as $email){
        $auth->submit(['email'=>$email,'password'=>$password],false);$user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];
        $tasks=new Tasks($client,$user);foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);
        $client->request('DELETE','/rest/v1/routines',accessToken:$tokens->accessToken(),query:['user_id'=>'eq.'.$user->id]);
        $children=new Subcategories($client,$user);foreach($children->all() as $child)$children->delete(['id'=>$child['id'],'category_id'=>$child['category_id']]);
        $categories=new Categories($client,$user);foreach($categories->all() as $parent)$categories->delete(['id'=>$parent['id']]);
    }
    $auth->logout();
}
echo "Recurring subcategories passed: selection, ownership, inheritance, legacy routines, future-only edits, duplicate prevention, dates, timezones and LP rewards.\n";
