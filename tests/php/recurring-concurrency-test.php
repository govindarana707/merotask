<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Recurring.php';
require_once dirname(__DIR__,2).'/app/Support/Tasks.php';
use MeroTask\Support\{Auth,ApiSecurity,Environment,Schedule,Tasks};
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');
$client=require dirname(__DIR__,2).'/config/supabase.php';
$auth=new Auth($client);
$password=bin2hex(random_bytes(20)).'Aa9!';
try {
    $auth->submit(['email'=>'concurrency-'.bin2hex(random_bytes(12)).'@example.com','password'=>$password,
        'password_confirmation'=>$password,'full_name'=>'Disposable Concurrency Test'],true);
    $user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];
    $today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
    $start=(new DateTimeImmutable($today))->modify('-2 days')->format('Y-m-d');
    $config=Schedule::validate(['name'=>'Concurrent Routine','frequency'=>'daily','startDate'=>$start]);
    $rows=$client->request('POST','/rest/v1/routines',['user_id'=>$user->id,'config'=>$config,'active'=>true],$tokens->accessToken())->data;
    $id=$rows[0]['id'];
    $body=json_encode(['p_id'=>$id,'p_revision'=>0,'p_dates'=>Schedule::dates($config,null,$today,0),'p_through'=>$today,'p_timezone'=>'Asia/Kathmandu'],JSON_THROW_ON_ERROR);
    $values=Environment::read(dirname(__DIR__,2).'/.env.local');
    if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException();
    $multi=curl_multi_init();$handles=[];
    for($i=0;$i<2;$i++) {
        $handle=curl_init($client->origin().'/rest/v1/rpc/generate_routine');
        curl_setopt_array($handle,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$body,CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>5,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','apikey: '.$values['SUPABASE_PUBLISHABLE_KEY'],'Authorization: Bearer '.$tokens->accessToken()]]);
        curl_multi_add_handle($multi,$handle);$handles[]=$handle;
    }
    do {curl_multi_exec($multi,$running);if($running)curl_multi_select($multi,1);}while($running);
    $sum=0;
    foreach($handles as $handle) {
        if(curl_getinfo($handle,CURLINFO_RESPONSE_CODE)!==200)throw new RuntimeException();
        $result=json_decode(curl_multi_getcontent($handle),true,512,JSON_THROW_ON_ERROR);
        if(!is_int($result))throw new RuntimeException();$sum+=$result;
        curl_multi_remove_handle($multi,$handle);curl_close($handle);
    }
    curl_multi_close($multi);
    $tasks=new Tasks($client,$user);$occurrences=$tasks->all();
    if($sum!==3||count($occurrences)!==3)throw new RuntimeException();
    foreach($occurrences as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);
    $client->request('DELETE','/rest/v1/routines',accessToken:$tokens->accessToken(),query:['id'=>'eq.'.$id,'user_id'=>'eq.'.$user->id]);
    $auth->logout();
    echo "Concurrent routine generation passed: two simultaneous RPCs produced exactly three unique scheduled tasks. Task/routine fixtures removed; disposable Auth/ledger records retained.\n";
}catch(Throwable){fwrite(STDERR,"Concurrent routine generation failed; sensitive details withheld.\n");exit(1);}
