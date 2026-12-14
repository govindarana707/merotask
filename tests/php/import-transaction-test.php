<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Tasks.php';
use MeroTask\Support\{Auth,ApiSecurity,Environment,SupabaseException,Tasks,Uuid};
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');
$client=require dirname(__DIR__,2).'/config/supabase.php';$auth=new Auth($client);
try {
    $password=bin2hex(random_bytes(24)).'Aa9!';
    $auth->submit(['email'=>'import-concurrency-'.bin2hex(random_bytes(12)).'@example.com','password'=>$password,
        'password_confirmation'=>$password,'full_name'=>'Disposable Import Test'],true);
    $user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];$tasks=new Tasks($client,$user);
    $today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
    $row=['title'=>'Concurrent Import','description'=>'','category_id'=>null,'due_date'=>$today,'due_time'=>'','priority'=>'medium','completion_reward'=>0,'failure_penalty'=>0];
    $values=Environment::read(dirname(__DIR__,2).'/.env.local');if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException();
    $multi=curl_multi_init();$handles=[];$bodies=[];
    for($index=0;$index<2;$index++) {
        $body=['p_batch'=>Uuid::generate(),'p_rows'=>[$row],'p_timezone'=>'Asia/Kathmandu'];$bodies[]=$body;
        $handle=curl_init($client->origin().'/rest/v1/rpc/import_tasks');
        curl_setopt_array($handle,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body),CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>5,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','apikey: '.$values['SUPABASE_PUBLISHABLE_KEY'],'Authorization: Bearer '.$tokens->accessToken()]]);
        curl_multi_add_handle($multi,$handle);$handles[]=$handle;
    }
    do{curl_multi_exec($multi,$running);if($running)curl_multi_select($multi,1);}while($running);
    $imported=0;$duplicates=0;
    foreach($handles as $handle){if(curl_getinfo($handle,CURLINFO_RESPONSE_CODE)!==200)throw new RuntimeException();$data=json_decode(curl_multi_getcontent($handle),true,512,JSON_THROW_ON_ERROR);$imported+=$data['imported'];$duplicates+=$data['duplicates'];curl_multi_remove_handle($multi,$handle);curl_close($handle);}curl_multi_close($multi);
    if($imported!==1||$duplicates!==1||count($tasks->all())!==1)throw new RuntimeException();
    $client->request('POST','/rest/v1/rpc/import_tasks',$bodies[0],$tokens->accessToken());if(count($tasks->all())!==1)throw new RuntimeException();
    $new=$row;$new['title']='Must Roll Back';$invalid=$row;$invalid['title']='';$failed=false;
    try{$client->request('POST','/rest/v1/rpc/import_tasks',['p_batch'=>Uuid::generate(),'p_rows'=>[$new,$invalid],'p_timezone'=>'Asia/Kathmandu'],$tokens->accessToken());}
    catch(SupabaseException){$failed=true;}
    if(!$failed||count($tasks->all())!==1)throw new RuntimeException();
    foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);$auth->logout();
    echo "Import transaction tests passed: concurrent duplicate batches, idempotent retry and full rollback on invalid row. Task fixtures removed; disposable receipts retained.\n";
}catch(Throwable){fwrite(STDERR,"Import transaction tests failed; sensitive details withheld.\n");exit(1);}
