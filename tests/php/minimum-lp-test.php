<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Tasks.php';
require_once dirname(__DIR__,2).'/app/Support/Loyalty.php';
require_once dirname(__DIR__,2).'/app/Support/BreakPeriods.php';
use MeroTask\Support\{Auth,ApiSecurity,Tasks,Loyalty,BreakPeriods,Environment,Uuid,SupabaseHttpClient,SupabaseConfig,SupabaseTransport};
function floor_assert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');$client=require dirname(__DIR__,2).'/config/supabase.php';
if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException('Local Supabase required.');
$auth=new Auth($client);$user=null;$today=new DateTimeImmutable('today',new DateTimeZone('Asia/Kathmandu'));
try{
    $password=bin2hex(random_bytes(20)).'Aa9!';$auth->submit(['email'=>'minimum-lp-'.bin2hex(random_bytes(10)).'@example.com','password'=>$password,'password_confirmation'=>$password,'full_name'=>'Disposable LP Floor'],true);
    $user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];$tasks=new Tasks($client,$user);$loyalty=new Loyalty($client,$user);$breaks=new BreakPeriods($client,$user);
    $tasks->save(['title'=>'Initial -95','due_date'=>$today->modify('-1 day')->format('Y-m-d'),'failure_penalty'=>95]);$loyalty->sync();floor_assert($loyalty->balance()===-95,'Existing negative balance not retained.');
    $tasks->save(['title'=>'Normal capped penalty','due_date'=>$today->modify('-1 day')->format('Y-m-d'),'failure_penalty'=>40]);
    $client->request('POST','/rest/v1/tasks',['user_id'=>$user->id,'title'=>'Recurring capped penalty','due_date'=>$today->modify('-1 day')->format('Y-m-d'),'scheduled_date'=>$today->modify('-1 day')->format('Y-m-d'),'source_routine_id'=>Uuid::generate(),'failure_penalty'=>30],$tokens->accessToken());
    $values=Environment::read(dirname(__DIR__,2).'/.env.local');$multi=curl_multi_init();$handles=[];
    for($i=0;$i<3;$i++){
        $handle=curl_init($client->origin().'/rest/v1/rpc/sync_loyalty');curl_setopt_array($handle,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'{}',CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,CURLOPT_FOLLOWLOCATION=>false,
            CURLOPT_HTTPHEADER=>['Content-Type: application/json','apikey: '.$values['SUPABASE_PUBLISHABLE_KEY'],'Authorization: Bearer '.$tokens->accessToken()]]);curl_multi_add_handle($multi,$handle);$handles[]=$handle;
    }
    do{curl_multi_exec($multi,$running);if($running)curl_multi_select($multi,1);}while($running);
    foreach($handles as $handle){$status=curl_getinfo($handle,CURLINFO_RESPONSE_CODE);floor_assert(in_array($status,[200,204],true),'Concurrent settlement failed (HTTP '.$status.').');curl_multi_remove_handle($multi,$handle);curl_close($handle);}curl_multi_close($multi);
    $snapshot=$loyalty->snapshot();$points=array_column($snapshot['transactions'],'points');sort($points);
    floor_assert($snapshot['balance']===-100&&$points===[-95,-5,0],'Concurrent penalties exceeded floor or lost settlement.');
    $habit=array_values(array_filter($tasks->all(),fn($task)=>$task['title']==='Recurring capped penalty'))[0];floor_assert($habit['status']==='missed','Capped habit did not become Missed.');
    $reward=array_values(array_filter($tasks->save(['title'=>'Reward at floor','due_date'=>$today->format('Y-m-d'),'completion_reward'=>20]),fn($task)=>$task['title']==='Reward at floor'))[0];
    $tasks->status(['id'=>$reward['id'],'revision'=>$reward['revision'],'status'=>'completed']);$loyalty->sync();floor_assert($loyalty->balance()===-80,'Reward altered or previously settled penalty charged later.');
    $tasks->save(['title'=>'New partial penalty','due_date'=>$today->modify('-1 day')->format('Y-m-d'),'failure_penalty'=>35]);$loyalty->sync();
    $snapshot=$loyalty->snapshot();floor_assert($snapshot['balance']===-100&&$snapshot['earned']===20&&$snapshot['deducted']===120,'New penalty headroom incorrect.');
    $history=$snapshot['transactions'];$loyalty->sync();floor_assert($loyalty->snapshot()['transactions']===$history,'Repeated sync deducted again.');
    $client->request('POST','/rest/v1/tasks',['user_id'=>$user->id,'title'=>'Break-protected habit','due_date'=>$today->format('Y-m-d'),'scheduled_date'=>$today->format('Y-m-d'),'source_routine_id'=>Uuid::generate(),'failure_penalty'=>100],$tokens->accessToken());
    $period=$breaks->create(['mode'=>'immediate'])['periods'][0];$loyalty->sync();floor_assert($loyalty->snapshot()['transactions']===$history,'Break protection changed LP.');$breaks->resume(['id'=>$period['id']]);
    // Render a known legacy audit fixture through the actual snapshot/view without adding a read.
    $transport=new class implements SupabaseTransport{public function send(string $url,#[SensitiveParameter] array $options):array{return ['body'=>json_encode([
        ['id'=>1,'task_id'=>'legacy','task_name'=>'Original penalty','kind'=>'penalty','points'=>-188,'created_at'=>'2026-12-20T12:00:00Z'],
        ['id'=>2,'task_id'=>'adjustment','task_name'=>'Minimum LP balance adjustment (floor -100)','kind'=>'adjustment','points'=>88,'created_at'=>'2026-12-21T06:00:00Z'],
    ]),'status'=>200,'content_type'=>'application/json','errno'=>0];}};
    $fixtureClient=new SupabaseHttpClient(new SupabaseConfig($values['SUPABASE_URL'],$values['SUPABASE_PUBLISHABLE_KEY'],'local','development'),$transport);
    $loyaltyData=(new Loyalty($fixtureClient,$user))->snapshot();floor_assert($loyaltyData['balance']===-100&&$loyaltyData['earned']===0&&$loyaltyData['deducted']===188&&$loyaltyData['transactions'][0]['type']==='adjustment','Adjustment was counted as a completion reward.');
    $currentUser=$user;$activeNav='loyalty-points';$userTimezone='Asia/Kathmandu';ob_start();include dirname(__DIR__,2).'/app/Views/loyalty-points.php';$html=ob_get_clean();floor_assert(str_contains($html,'Adjustment')&&str_contains($html,'88 LP')&&str_contains($html,'-100 LP'),'Audit adjustment not displayed.');
}finally{if($user!==null){foreach($breaks->snapshot()['periods'] as $period)$breaks->resume(['id'=>$period['id']]);foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);$auth->logout();}}
echo "Minimum LP passed: concurrent partial/zero settlement, Missed tracking, rewards, no deferred/duplicate deductions, Break Mode, legacy adjustment totals and audit display.\n";
