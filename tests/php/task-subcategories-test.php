<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Categories.php';
require_once dirname(__DIR__,2).'/app/Support/Subcategories.php';
require_once dirname(__DIR__,2).'/app/Support/Tasks.php';
use MeroTask\Support\{Auth,ApiSecurity,ApiException,Categories,Subcategories,Tasks};
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');
$client=require dirname(__DIR__,2).'/config/supabase.php';
if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException('Local Supabase required.');
function task_sub_assert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function task_sub_reject(callable $action):void {
    try {$action();} catch(ApiException $error) {task_sub_assert($error->errorCode()==='VALIDATION_ERROR','Expected validation failure.');return;}
    throw new RuntimeException('Invalid subcategory accepted.');
}
$auth=new Auth($client);$password=bin2hex(random_bytes(20)).'Aa9!';$accounts=[];
try {
    foreach(['a','b'] as $label) {
        $email='task-sub-'.$label.'-'.bin2hex(random_bytes(12)).'@example.com';
        $auth->submit(['email'=>$email,'password'=>$password,'password_confirmation'=>$password,'full_name'=>'Task Subcategory Test'],true);
        $accounts[]=$email;
        $user=ApiSecurity::requireAuthenticatedUser($client);$categories=new Categories($client,$user);$children=new Subcategories($client,$user);
        $parent=$categories->save(['name'=>'Study','icon'=>'book-open'])[0];
        $child=$children->save(['category_id'=>$parent['id'],'name'=>'Reading']);
        if($label==='a') {$ownParent=$parent;$ownChild=$child;} else {$foreignChild=$child;}
    }
    $auth->submit(['email'=>$accounts[0],'password'=>$password],false);
    $user=ApiSecurity::requireAuthenticatedUser($client);$tasks=new Tasks($client,$user);$categories=new Categories($client,$user);$children=new Subcategories($client,$user);
    $otherParents=$categories->save(['name'=>'Personal','icon'=>'user']);
    $other=array_values(array_filter($otherParents,fn($row)=>$row['name']==='Personal'))[0];
    $base=['title'=>'Subcategory test','category'=>'Study','due_date'=>gmdate('Y-m-d',time()+259200)];
    $plain=$tasks->save($base)[0];
    task_sub_assert($plain['subcategory_id']===null && $plain['subcategory']===null,'Legacy task failed.');
    $saved=$tasks->save($base+['subcategory_id'=>$ownChild['id']]);
    $task=array_values(array_filter($saved,fn($row)=>$row['subcategory_id']===$ownChild['id']))[0];
    task_sub_assert($task['category']==='Study' && $task['subcategory']==='Reading','Relationship not retrieved.');
    foreach([$foreignChild['id'],'not-a-uuid',['unexpected']] as $bad) task_sub_reject(fn()=>$tasks->save($base+['subcategory_id'=>$bad]));
    task_sub_reject(fn()=>$tasks->save(array_replace($base,['category'=>'Personal','subcategory_id'=>$ownChild['id']])));
    task_sub_reject(fn()=>$tasks->save(array_replace($base,['category'=>'Uncategorized','subcategory_id'=>$ownChild['id']])));
    $edit=fn($row,$changes)=>$tasks->save(array_replace($base,['id'=>$row['id'],'revision'=>$row['revision']],$changes));
    $latest=fn($rows,$id)=>array_values(array_filter($rows,fn($row)=>$row['id']===$id))[0];
    $task=$latest($edit($task,['title'=>'Edited']),$task['id']);
    task_sub_assert($task['subcategory_id']===$ownChild['id'],'Omitted field lost existing subcategory.');
    $task=$latest($edit($task,['subcategory_id'=>'']),$task['id']);
    task_sub_assert($task['subcategory_id']===null,'Explicit clear failed.');
    $task=$latest($edit($task,['subcategory_id'=>$ownChild['id']]),$task['id']);
    $task=$latest($edit($task,['category'=>'Personal']),$task['id']);
    task_sub_assert($task['subcategory_id']===null && $task['category']==='Personal','Parent change did not reset child.');
} finally {
    foreach($accounts as $email) {
        $auth->submit(['email'=>$email,'password'=>$password],false);$user=ApiSecurity::requireAuthenticatedUser($client);
        $tasks=new Tasks($client,$user);foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);
        $children=new Subcategories($client,$user);foreach($children->all() as $child)$children->delete(['id'=>$child['id'],'category_id'=>$child['category_id']]);
        $categories=new Categories($client,$user);foreach($categories->all() as $parent)$categories->delete(['id'=>$parent['id']]);
    }
    $auth->logout();
}
echo "Task subcategories passed: optional values, persistence, retrieval, edit, clearing, parent changes, foreign-owner and relationship rejection.\n";
