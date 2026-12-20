<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/BreakPeriods.php';
use MeroTask\Support\{Auth,ApiSecurity,ApiRouter,ApiRequest,SessionSecurity,Environment,SupabaseHttpClient,SupabaseConfig,SupabaseTransport,SupabaseCurlTransport};
function dashboard_break_assert(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');
$values=Environment::read(dirname(__DIR__,2).'/.env.local');
$transport=new class implements SupabaseTransport{
    public bool $failBreaks=false;public array $paths=[];public array $breakTimes=[];private SupabaseCurlTransport $inner;
    public function __construct(){$this->inner=new SupabaseCurlTransport();}
    public function send(string $url,#[SensitiveParameter] array $options):array{
        $path=parse_url($url,PHP_URL_PATH);$this->paths[]=$path;
        if($path==='/rest/v1/break_periods'&&$this->failBreaks)return ['body'=>'{}','status'=>503,'content_type'=>'application/json','errno'=>0];
        $start=hrtime(true);$response=$this->inner->send($url,$options);
        if($path==='/rest/v1/break_periods')$this->breakTimes[]=(hrtime(true)-$start)/1e6;
        return $response;
    }
};
$client=new SupabaseHttpClient(new SupabaseConfig($values['SUPABASE_URL'],$values['SUPABASE_PUBLISHABLE_KEY'],'local','development'),$transport);
if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException('Local Supabase required.');
$auth=new Auth($client);$password=bin2hex(random_bytes(20)).'Aa9!';$accounts=[];
$day=new DateTimeImmutable('today',new DateTimeZone('Asia/Kathmandu'));
$router=new ApiRouter($client);$register=require dirname(__DIR__,2).'/app/Api/routes.php';$register($router,$client);
$request=static function(string $method,string $route,array $body=[])use($router):array{
    SessionSecurity::start();return $router->dispatch(new ApiRequest($method,$route,body:$body,headers:$method==='GET'?[]:['x-csrf-token'=>ApiSecurity::csrfToken()]))->payload()['data'];
};
try{
    foreach(['foreign','owner'] as $label){
        $email='dashboard-break-'.$label.'-'.bin2hex(random_bytes(10)).'@example.com';
        $auth->submit(['email'=>$email,'password'=>$password,'password_confirmation'=>$password,'full_name'=>'Dashboard Break Test'],true);$accounts[]=$email;
        if($label==='foreign')$request('POST','breaks/create',['mode'=>'immediate','reason'=>'Foreign private reason']);
    }
    $user=ApiSecurity::requireAuthenticatedUser($client);SessionSecurity::start();$_SESSION['_merotask_preferences']=['user_id'=>$user->id,'timezone'=>'Asia/Kathmandu'];
    $transport->paths=[];$data=$request('GET','dashboard/data');
    dashboard_break_assert(!str_contains($data['html'],'id="dashboard-breaks"'),'No-break/foreign status displayed.');
    dashboard_break_assert($transport->paths===['/rest/v1/tasks','/rest/v1/categories','/rest/v1/loyalty_transactions','/rest/v1/break_periods'],'Unexpected upstream request count.');
    $planned=$request('POST','breaks/create',['mode'=>'scheduled','start_date'=>$day->modify('+2 days')->format('Y-m-d'),'resume_date'=>$day->modify('+3 days')->format('Y-m-d'),'reason'=>'Planned rest']);$plannedId=$planned['periods'][0]['id'];
    $request('POST','breaks/create',['mode'=>'immediate','resume_date'=>$day->modify('+1 day')->format('Y-m-d'),'reason'=>'Rest <script>alert(1)</script>']);
    $data=$request('GET','dashboard/data');$html=$data['html'];
    dashboard_break_assert(substr_count($html,'data-break-period')===2&&str_contains($html,'Break Mode is active')&&str_contains($html,'Upcoming scheduled break'),'Active/upcoming notices missing.');
    dashboard_break_assert(str_contains($html,'Rest &lt;script&gt;alert(1)&lt;/script&gt;')&&!str_contains($html,'Foreign private reason'),'Reason escaping or owner isolation failed.');
    dashboard_break_assert(str_contains($html,'Resumes '.$day->modify('+1 day')->format('j M Y'))&&str_contains($html,'Asia/Kathmandu'),'Resume date/timezone missing.');
    $activeId=(new \MeroTask\Support\BreakPeriods($client,$user))->dashboard()[0]['id'];
    $request('POST','breaks/resume',['id'=>$activeId]);$data=$request('GET','dashboard/data');
    dashboard_break_assert(!str_contains($data['html'],'Break Mode is active')&&str_contains($data['html'],'Upcoming scheduled break'),'Resume left an active notice.');
    $request('POST','breaks/resume',['id'=>$plannedId]);$request('POST','breaks/create',['mode'=>'immediate']);
    $data=$request('GET','dashboard/data');dashboard_break_assert(str_contains($data['html'],'Until manually resumed'),'Indefinite label missing.');
    $transport->failBreaks=true;$data=$request('GET','dashboard/data');
    dashboard_break_assert(str_contains($data['html'],'Break Mode status unavailable.')&&!str_contains($data['html'],'Break Mode is active')&&is_array($data['tasks'])&&$data['balance']===0,'Break read failure broke Dashboard or guessed status.');
    $transport->failBreaks=false;
}finally{
    $transport->failBreaks=false;
    foreach($accounts as $email){$auth->submit(['email'=>$email,'password'=>$password],false);$breaks=new \MeroTask\Support\BreakPeriods($client,ApiSecurity::requireAuthenticatedUser($client));foreach($breaks->snapshot()['periods'] as $period)$breaks->resume(['id'=>$period['id']]);}
    $auth->logout();
}
echo 'Dashboard Break Mode passed: active/scheduled/indefinite status, resume, timezone, escaping, owner isolation, one bounded read and failure isolation. Local break-read median: '.round((function(array $times):float{sort($times);return $times[intdiv(count($times),2)];})($transport->breakTimes),1)." ms.\n";
