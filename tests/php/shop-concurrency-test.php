<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Tasks.php';
require_once dirname(__DIR__,2).'/app/Support/Shop.php';
use MeroTask\Support\{Auth,ApiSecurity,Environment,Loyalty,Shop,Tasks};
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');
$client=require dirname(__DIR__,2).'/config/supabase.php';$auth=new Auth($client);
try {
    $password=bin2hex(random_bytes(24)).'Aa9!';
    $auth->submit(['email'=>'shop-concurrency-'.bin2hex(random_bytes(12)).'@example.com','password'=>$password,
        'password_confirmation'=>$password,'full_name'=>'Disposable Shop Test'],true);
    $user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];$tasks=new Tasks($client,$user);$shop=new Shop($client,$user);
    $today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
    $rows=$tasks->save(['title'=>'Concurrent Shop Funding','due_date'=>$today,'completion_reward'=>100]);
    $rows=$tasks->status(['id'=>$rows[0]['id'],'revision'=>$rows[0]['revision'],'status'=>'completed']);
    $tasks->delete(['id'=>$rows[0]['id'],'revision'=>$rows[0]['revision']]);
    $reward=$shop->save(['name'=>'Concurrent Reward','price'=>70,'category'=>'Other']);
    $values=Environment::read(dirname(__DIR__,2).'/.env.local');
    if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException();
    $multi=curl_multi_init();$handles=[];$requests=[];
    foreach(['10000000-0000-4000-8000-000000000001','10000000-0000-4000-8000-000000000002'] as $request) {
        $body=['p_reward'=>$reward['id'],'p_request'=>$request,'p_price'=>70,'p_revision'=>0];$requests[]=$body;
        $handle=curl_init($client->origin().'/rest/v1/rpc/redeem_reward');
        curl_setopt_array($handle,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($body),CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>15,CURLOPT_CONNECTTIMEOUT=>5,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','apikey: '.$values['SUPABASE_PUBLISHABLE_KEY'],'Authorization: Bearer '.$tokens->accessToken()]]);
        curl_multi_add_handle($multi,$handle);$handles[]=$handle;
    }
    do{curl_multi_exec($multi,$running);if($running)curl_multi_select($multi,1);}while($running);
    $success=0;$failed=0;$winner=null;
    foreach($handles as $index=>$handle) {
        $status=curl_getinfo($handle,CURLINFO_RESPONSE_CODE);
        if($status===200){$success++;$winner=$requests[$index];}
        elseif($status===400)$failed++;else throw new RuntimeException();
        curl_multi_remove_handle($multi,$handle);curl_close($handle);
    }
    curl_multi_close($multi);
    if($success!==1||$failed!==1||(new Loyalty($client,$user))->snapshot()['balance']!==30||count($shop->snapshot()['redemptions'])!==1)throw new RuntimeException();
    $client->request('POST','/rest/v1/rpc/redeem_reward',$winner,$tokens->accessToken());
    if((new Loyalty($client,$user))->snapshot()['balance']!==30||count($shop->snapshot()['redemptions'])!==1)throw new RuntimeException();
    $shop->archive(['id'=>$reward['id'],'revision'=>0]);$auth->logout();
    echo "Shop concurrency passed: only one of two simultaneous 70-LP purchases used a 100-LP balance; retry did not charge again. Disposable history retained.\n";
}catch(Throwable){fwrite(STDERR,"Shop concurrency failed; sensitive details withheld.\n");exit(1);}
