<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Tasks.php';
require_once dirname(__DIR__,2).'/app/Support/Loyalty.php';
require_once dirname(__DIR__,2).'/app/Support/Schedule.php';
use MeroTask\Support\{Auth,ApiSecurity,ApiRequest,ApiRouter,ApiException,Tasks,Loyalty,Schedule,SessionSecurity,Environment,SupabaseHttpClient,SupabaseConfig,SupabaseTransport,SupabaseCurlTransport};
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');
$values=Environment::read(dirname(__DIR__,2).'/.env.local');
$transport=new class implements SupabaseTransport {
    public array $paths=[];private SupabaseCurlTransport $inner;
    public function __construct(){$this->inner=new SupabaseCurlTransport();}
    public function send(string $url,#[SensitiveParameter] array $options):array{$this->paths[]=parse_url($url,PHP_URL_PATH);return $this->inner->send($url,$options);}
};
$client=new SupabaseHttpClient(new SupabaseConfig($values['SUPABASE_URL'],$values['SUPABASE_PUBLISHABLE_KEY'],'local','development'),$transport);
if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException('Local Supabase required.');
function penalty_assert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
$auth=new Auth($client);$password=bin2hex(random_bytes(20)).'Aa9!';$accounts=[];
$now=new DateTimeImmutable('now',new DateTimeZone('UTC'));$local=$now->setTimezone(new DateTimeZone('Asia/Kathmandu'));$today=$local->format('Y-m-d');
$yesterday=$local->modify('-1 day')->format('Y-m-d');$start=$local->modify('-3 days')->format('Y-m-d');
try {
    foreach(['foreign','owner'] as $label){
        $email='penalty-'.$label.'-'.bin2hex(random_bytes(12)).'@example.com';
        $auth->submit(['email'=>$email,'password'=>$password,'password_confirmation'=>$password,'full_name'=>'Disposable Penalty Test'],true);$accounts[]=$email;
        $user=ApiSecurity::requireAuthenticatedUser($client);
        if($label==='foreign')(new Tasks($client,$user))->save(['title'=>'Foreign overdue','due_date'=>$yesterday,'failure_penalty'=>13]);
    }
    $tokens=$_SESSION['_merotask_tokens'];$tasks=new Tasks($client,$user);$loyalty=new Loyalty($client,$user);
    $tasks->save(['title'=>'Normal missed penalty','due_date'=>$start,'failure_penalty'=>5]);
    $tasks->save(['title'=>'Date-only today','due_date'=>$today,'failure_penalty'=>99]);
    foreach([['Timed overdue',$now->modify('-1 minute'),$today,7],['Timed not yet due',$now->modify('+1 hour'),$yesterday,99]] as [$name,$deadline,$date,$penalty]){
        $client->request('POST','/rest/v1/tasks',['user_id'=>$user->id,'title'=>$name,'due_date'=>$date,'due_at'=>$deadline->format(DATE_ATOM),'failure_penalty'=>$penalty],$tokens->accessToken());
    }
    $completed=$tasks->save(['title'=>'Completed on time','due_date'=>$local->modify('+2 days')->format('Y-m-d'),'failure_penalty'=>99,'completion_reward'=>11]);
    $find=static fn(array $rows,string $name):array=>array_values(array_filter($rows,static fn($task)=>$task['title']===$name))[0];
    $completed=$find($completed,'Completed on time');
    $completed=$find($tasks->status(['id'=>$completed['id'],'revision'=>$completed['revision'],'status'=>'completed']),'Completed on time');
    // Model an older completed task without changing the clock; it must remain excluded from penalties.
    $tasks->save(array_replace($completed,['due_date'=>$yesterday]));
    $config=Schedule::validate(['name'=>'Daily overdue habit','frequency'=>'daily','startDate'=>$start,'failurePenalty'=>3,'completionReward'=>50]);
    $routine=$client->request('POST','/rest/v1/routines',['user_id'=>$user->id,'config'=>$config,'active'=>true],$tokens->accessToken())->data[0];
    penalty_assert($loyalty->balance()===11,'Fixture should reproduce missed settlement before sync.');
    $router=new ApiRouter($client);$register=require dirname(__DIR__,2).'/app/Api/routes.php';$register($router,$client);
    $request=static function(string $method,string $route,array $body=[])use($router):array{
        SessionSecurity::start();$headers=$method==='GET'?[]:['x-csrf-token'=>ApiSecurity::csrfToken()];
        return $router->dispatch(new ApiRequest($method,$route,body:$body,headers:$headers))->payload()['data'];
    };
    try{$router->dispatch(new ApiRequest('POST','recurring/sync'));throw new RuntimeException('Missing CSRF accepted.');}
    catch(ApiException $error){penalty_assert($error->status()===403,'Incorrect CSRF response.');}
    $transport->paths=[];$sync=$request('POST','recurring/sync');
    penalty_assert($sync['generated']===4,'Habit catch-up dates changed.');
    penalty_assert(count(array_filter($transport->paths,fn($path)=>$path==='/rest/v1/rpc/sync_loyalty'))===1
        &&!in_array('/rest/v1/loyalty_transactions',$transport->paths,true),'Dashboard sync must settle once without fetching history.');
    $snapshot=$loyalty->snapshot();
    penalty_assert($snapshot['balance']===-10&&$snapshot['earned']===11&&$snapshot['deducted']===21,'Normal, timed or missed recurring penalties were not settled.');
    $penalties=array_values(array_filter($snapshot['transactions'],fn($row)=>$row['kind']==='penalty'));
    penalty_assert(count($penalties)===5,'Expected one normal, one timed and three habit penalties.');
    penalty_assert(count(array_filter($penalties,fn($row)=>$row['task_name']==='Daily overdue habit'&&$row['points']===-3))===3,'Each overdue occurrence must use its captured penalty.');
    penalty_assert(!array_filter($penalties,fn($row)=>in_array($row['task_name'],['Completed on time','Date-only today','Timed not yet due','Foreign overdue'],true)),'Ineligible or foreign task penalized.');
    $history=$snapshot['transactions'];
    for($i=0;$i<2;$i++){
        $request('POST','recurring/sync');$dashboard=$request('GET','dashboard/data');
        penalty_assert($dashboard['balance']===-10&&$loyalty->snapshot()['transactions']===$history,'Refresh duplicated penalties or changed history.');
    }
    $habit=array_values(array_filter($tasks->all(),fn($task)=>$task['source_routine_id']===$routine['id']&&$task['due_date']<$today));
    try{$tasks->status(['id'=>$habit[0]['id'],'revision'=>$habit[0]['revision'],'status'=>'completed']);throw new RuntimeException('Missed habit completed late.');}
    catch(ApiException $error){penalty_assert($error->errorCode()==='HABIT_MISSED','Expected missed habit rejection.');}
    $tasks->delete(['id'=>$habit[1]['id'],'revision'=>$habit[1]['revision']]);
    $request('POST','recurring/sync');penalty_assert($loyalty->snapshot()['transactions']===$history,'Completion/deletion reversed a penalty or rewarded late completion.');
    $tasks->save(['title'=>'Missed before ledger visit','due_date'=>$yesterday,'failure_penalty'=>4]);
    $ledger=$request('POST','loyalty/sync');
    penalty_assert($ledger['balance']===-14&&$ledger['count']===7&&$ledger['generated']===0,'Ledger-only catch-up did not settle/read current history.');
    penalty_assert($request('POST','loyalty/sync')['transactions']===$ledger['transactions'],'Repeated ledger sync duplicated deductions.');
    $running=0;foreach(array_reverse($ledger['transactions']) as $row){$running+=$row['points'];penalty_assert($row['balance_after']===$running,'History running balance is incorrect.');}
    $loyaltyData=$ledger;$currentUser=$user;$activeNav='loyalty-points';$userTimezone='Asia/Kathmandu';
    ob_start();include dirname(__DIR__,2).'/app/Views/loyalty-points.php';$html=ob_get_clean();
    penalty_assert(str_contains($html,'-14 LP')&&str_contains($html,'Missed before ledger visit')&&str_contains($html,'Deducted'),'Negative balance/history not rendered.');
    $auth->submit(['email'=>$accounts[0],'password'=>$password],false);
    penalty_assert((new Loyalty($client,ApiSecurity::requireAuthenticatedUser($client)))->snapshot()['count']===0,'Owner sync touched a foreign ledger.');
} finally {
    foreach($accounts as $email){
        $auth->submit(['email'=>$email,'password'=>$password],false);$user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];
        $tasks=new Tasks($client,$user);foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);
        $client->request('DELETE','/rest/v1/routines',accessToken:$tokens->accessToken(),query:['user_id'=>'eq.'.$user->id]);
    }
    $auth->logout();
}
echo "Overdue penalty checks passed: normal/recurring catch-up, captured amounts, due date/time rules, negative balance, no duplicates/reversals, on-time exclusion, ownership and history rendering.\n";
