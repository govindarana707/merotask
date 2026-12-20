<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Categories.php';
require_once dirname(__DIR__,2).'/app/Support/Subcategories.php';
require_once dirname(__DIR__,2).'/app/Support/Tasks.php';
use MeroTask\Support\{Auth,ApiSecurity,ApiRequest,ApiRouter,ApiException,Categories,Subcategories,Tasks,SessionSecurity,Environment,SupabaseHttpClient,SupabaseConfig,SupabaseTransport,SupabaseCurlTransport};
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');
$values=Environment::read(dirname(__DIR__,2).'/.env.local');
$transport=new class implements SupabaseTransport {
    public array $paths=[];private SupabaseCurlTransport $inner;
    public function __construct() {$this->inner=new SupabaseCurlTransport();}
    public function send(string $url,#[SensitiveParameter] array $options):array {
        $this->paths[]=parse_url($url,PHP_URL_PATH);
        return $this->inner->send($url,$options);
    }
};
$client=new SupabaseHttpClient(new SupabaseConfig($values['SUPABASE_URL'],$values['SUPABASE_PUBLISHABLE_KEY'],'local','development'),$transport);
if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException('Local Supabase required.');
function dash_sub_assert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$auth=new Auth($client);$password=bin2hex(random_bytes(20)).'Aa9!';$accounts=[];
$today=(new DateTimeImmutable('today',new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
try {
    foreach(['a','b'] as $label){
        $email='dash-sub-'.$label.'-'.bin2hex(random_bytes(12)).'@example.com';
        $auth->submit(['email'=>$email,'password'=>$password,'password_confirmation'=>$password,'full_name'=>'Dashboard Subcategory Test'],true);$accounts[]=$email;
        $user=ApiSecurity::requireAuthenticatedUser($client);$categories=new Categories($client,$user);$children=new Subcategories($client,$user);
        $parent=$categories->save(['name'=>'Study','icon'=>'book-open'])[0];
        $child=$children->save(['category_id'=>$parent['id'],'name'=>$label==='a'?'Reading <notes>':'Foreign child']);
        if($label==='a'){$ownChild=$child;$ownParent=$parent;}
    }
    $auth->submit(['email'=>$accounts[0],'password'=>$password],false);$user=ApiSecurity::requireAuthenticatedUser($client);
    $categories=new Categories($client,$user);$children=new Subcategories($client,$user);
    $categories->save(['name'=>'Personal','icon'=>'user']);
    $second=$children->save(['category_id'=>$ownParent['id'],'name'=>'Writing']);
    $router=new ApiRouter($client);$register=require dirname(__DIR__,2).'/app/Api/routes.php';$register($router,$client);
    $request=static function(string $method,string $route,array $body=[])use($router):array{
        SessionSecurity::start();$headers=$method==='GET'?[]:['x-csrf-token'=>ApiSecurity::csrfToken()];
        return $router->dispatch(new ApiRequest($method,$route,body:$body,headers:$headers))->payload()['data'];
    };
    $base=['title'=>'Dashboard child','due_date'=>$today,'category'=>'Study','subcategory_id'=>$ownChild['id'],'completion_reward'=>7];
    $created=$request('POST','tasks/save',$base)['tasks'];$task=$created[0];
    $request('POST','tasks/save',['title'=>'Legacy task','due_date'=>$today]);
    $request('POST','tasks/save',array_replace($base,['title'=>'Overdue child','due_date'=>(new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d')]));
    for($i=1;$i<=5;$i++)$request('POST','tasks/save',array_replace($base,['title'=>'Upcoming '.$i,'due_date'=>(new DateTimeImmutable($today))->modify('+'.$i.' days')->format('Y-m-d')]));
    SessionSecurity::start();$_SESSION['_merotask_preferences']=['user_id'=>$user->id,'timezone'=>'Asia/Kathmandu'];
    $transport->paths=[];$data=$request('GET','dashboard/data');
    dash_sub_assert($transport->paths===['/rest/v1/tasks','/rest/v1/categories','/rest/v1/loyalty_transactions','/rest/v1/break_periods'],'Dashboard added an unexpected upstream request.');
    $nested=array_values(array_filter($data['categories'],fn($item)=>$item['id']===$ownParent['id']))[0]['subcategories'];
    dash_sub_assert(count($nested)===2&&!str_contains(json_encode($data['categories']),'Foreign child'),'Nested owner-scoped options failed.');
    dash_sub_assert(!array_key_exists('subcategories',$categories->all()[0]),'Non-Dashboard category payload changed.');
    dash_sub_assert(str_contains($data['html'],'Study / Reading &lt;notes&gt;')&&!str_contains($data['html'],'Study / Reading <notes>'),'Labels missing or unescaped.');
    dash_sub_assert(str_contains($data['html'],'Uncategorized'),'Legacy task label missing.');
    dash_sub_assert(str_contains($data['html'],'Showing 4 of 5 upcoming tasks')&&substr_count(explode('id="upcoming"',$data['html'])[1],'<article class="side-task-row"')===4,'Upcoming limit changed.');
    $updated=$request('POST','tasks/save',array_replace($task,['subcategory_id'=>$second['id']]))['tasks'];
    $find=fn($rows)=>array_values(array_filter($rows,fn($row)=>$row['id']===$task['id']))[0];$task=$find($updated);
    $data=$request('GET','dashboard/data');dash_sub_assert(str_contains($data['html'],'Study / Writing'),'Edited label not refreshed.');
    $task=$find($request('POST','tasks/status',['id'=>$task['id'],'revision'=>$task['revision'],'status'=>'in_progress'])['tasks']);
    $task=$find($request('POST','tasks/status',['id'=>$task['id'],'revision'=>$task['revision'],'status'=>'completed'])['tasks']);
    $request('POST','tasks/status',['id'=>$task['id'],'revision'=>$task['revision'],'status'=>'completed']);
    dash_sub_assert($request('GET','dashboard/data')['balance']===7,'Task action/LP reward idempotency changed.');
    $task=$find($request('POST','tasks/save',array_replace($task,['category'=>'Personal','subcategory_id'=>'']))['tasks']);
    dash_sub_assert($task['subcategory_id']===null,'Dashboard explicit parent reset failed.');
} finally {
    foreach($accounts as $email){
        $auth->submit(['email'=>$email,'password'=>$password],false);$user=ApiSecurity::requireAuthenticatedUser($client);
        $tasks=new Tasks($client,$user);foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);
        $children=new Subcategories($client,$user);foreach($children->all() as $child)$children->delete(['id'=>$child['id'],'category_id'=>$child['category_id']]);
        $categories=new Categories($client,$user);foreach($categories->all() as $parent)$categories->delete(['id'=>$parent['id']]);
    }
    $auth->logout();
}
echo "Dashboard subcategories passed: nested options with expected request count, ownership, escaped labels, legacy tasks, saves, actions, LP and four-task upcoming limit.\n";
