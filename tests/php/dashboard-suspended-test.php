<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Tasks.php';
require_once dirname(__DIR__,2).'/app/Support/BreakPeriods.php';
require_once dirname(__DIR__,2).'/app/Support/Loyalty.php';
use MeroTask\Support\{Auth,ApiSecurity,ApiRouter,ApiRequest,SessionSecurity,Uuid,Tasks,Loyalty,BreakPeriods,Environment,SupabaseHttpClient,SupabaseConfig,SupabaseTransport,SupabaseCurlTransport};
function suspended_assert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');$values=Environment::read(dirname(__DIR__,2).'/.env.local');
$transport=new class implements SupabaseTransport{
    public array $paths=[];private SupabaseCurlTransport $inner;
    public function __construct(){$this->inner=new SupabaseCurlTransport();}
    public function send(string $url,#[SensitiveParameter] array $options):array{$this->paths[]=parse_url($url,PHP_URL_PATH);return $this->inner->send($url,$options);}
};
$client=new SupabaseHttpClient(new SupabaseConfig($values['SUPABASE_URL'],$values['SUPABASE_PUBLISHABLE_KEY'],'local','development'),$transport);
if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException('Local Supabase required.');
$auth=new Auth($client);$user=null;$day=new DateTimeImmutable('today',new DateTimeZone('Asia/Kathmandu'));$today=$day->format('Y-m-d');
$router=new ApiRouter($client);$register=require dirname(__DIR__,2).'/app/Api/routes.php';$register($router,$client);
$read=static function()use($router):array{SessionSecurity::start();return $router->dispatch(new ApiRequest('GET','dashboard/data'))->payload()['data'];};
try{
    $password=bin2hex(random_bytes(20)).'Aa9!';$auth->submit(['email'=>'dashboard-suspended-'.bin2hex(random_bytes(10)).'@example.com','password'=>$password,'password_confirmation'=>$password,'full_name'=>'Disposable Suspended Dashboard'],true);
    $user=ApiSecurity::requireAuthenticatedUser($client);$tokens=$_SESSION['_merotask_tokens'];$tasks=new Tasks($client,$user);$breaks=new BreakPeriods($client,$user);$loyalty=new Loyalty($client,$user);
    foreach([
        ['title'=>'Normal completed','completion_reward'=>7],['title'=>'Normal pending'],
        ['title'=>'Normal overdue','due_date'=>$day->modify('-1 day')->format('Y-m-d'),'failure_penalty'=>5],
        ['title'=>'Old missed habit','due_date'=>$day->modify('-1 day')->format('Y-m-d'),'scheduled_date'=>$day->modify('-1 day')->format('Y-m-d'),'source_routine_id'=>Uuid::generate(),'failure_penalty'=>3],
        ['title'=>'Today suspended habit','source_routine_id'=>Uuid::generate(),'scheduled_date'=>$today,'failure_penalty'=>23],
    ] as $row)$client->request('POST','/rest/v1/tasks',$row+['user_id'=>$user->id,'due_date'=>$today],$tokens->accessToken());
    $done=array_values(array_filter($tasks->all(),fn($task)=>$task['title']==='Normal completed'))[0];$tasks->status(['id'=>$done['id'],'revision'=>$done['revision'],'status'=>'completed']);
    $snapshot=$breaks->create(['mode'=>'immediate']);$active=$snapshot['periods'][0];$ledger=$loyalty->snapshot()['transactions'];
    SessionSecurity::start();$_SESSION['_merotask_preferences']=['user_id'=>$user->id,'timezone'=>'Asia/Kathmandu'];
    $transport->paths=[];$data=$read();
    suspended_assert($transport->paths===['/rest/v1/tasks','/rest/v1/categories','/rest/v1/loyalty_transactions','/rest/v1/break_periods'],'Dashboard request count changed.');
    $paused=array_values(array_filter($data['tasks'],fn($task)=>$task['status']==='suspended'))[0];
    $check=static function(array $data)use($paused):void{
        $html=$data['html'];$document=new DOMDocument();@$document->loadHTML($html);$xpath=new DOMXPath($document);
        $row=$xpath->query('//*[@id="task-'.$paused['id'].'"]')->item(0);
        suspended_assert($row!==null&&str_contains($row->textContent,'Suspended')&&str_contains($row->textContent,'No LP penalty applies.'),'Suspended row or explanation missing.');
        suspended_assert($xpath->query('.//*[@data-demo-action="start" or @data-demo-action="complete" or @data-demo-action="reopen" or @data-open-task-edit]',$row)->length===0,'Suspended actions still available.');
        suspended_assert(str_contains($html,'1 of 2 completed')&&str_contains($html,'50%'),'Suspended included in progress.');
        suspended_assert(trim($xpath->query('//article[.//h2="Pending"]/p')->item(0)->textContent)==='1','Pending count changed.');
        suspended_assert(trim($xpath->query('//article[.//h2="Overdue"]/p')->item(0)->textContent)==='1','Overdue count changed.');
        suspended_assert(str_contains($xpath->query('//*[@id="today-heading"]')->item(0)->textContent,'(3)'),'Visible task count incorrect.');
        suspended_assert(!str_contains($xpath->query('//*[@id="today-tasks"]')->item(0)->textContent,'Old missed habit'),'Missed habit leaked into Today.');
    };
    $check($data);$breaks->resume(['id'=>$active['id']]);$resumed=$read();
    $restored=array_values(array_filter($resumed['tasks'],fn($task)=>$task['id']===$paused['id']))[0];
    suspended_assert($restored['status']==='pending'&&str_contains($resumed['html'],'1 of 3 completed')&&str_contains($resumed['html'],'33%'),'Same-day resume did not restore task/progress.');
    $document=new DOMDocument();@$document->loadHTML($resumed['html']);$xpath=new DOMXPath($document);
    suspended_assert($xpath->query('//*[@id="task-'.$paused['id'].'"]//*[@data-demo-action="start"]')->length>0,'Restored Start action missing.');
    suspended_assert($loyalty->snapshot()['transactions']===$ledger,'Rendering/resume changed LP transactions.');
    $breaks->create(['mode'=>'immediate']);
    foreach($tasks->all() as $task)if($task['status']!=='suspended')$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);
    $html=$read()['html'];suspended_assert(str_contains($html,'No active tasks due today')&&str_contains($html,'Today suspended habit')&&!str_contains($html,'0 of 0 completed'),'Suspended-only empty progress state incorrect.');
}finally{
    if($user!==null){foreach($breaks->snapshot()['periods'] as $period)$breaks->resume(['id'=>$period['id']]);foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);$auth->logout();}
}
echo "Suspended Dashboard passed: visible during break, same-day restoration/actions after resume, independent progress counts, Missed/Overdue behavior, unchanged LP and no added reads.\n";
