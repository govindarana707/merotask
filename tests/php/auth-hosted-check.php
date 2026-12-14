<?php
declare(strict_types=1);

// Explicit opt-in: creates one disposable hosted Auth account, without sending email.
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--create-test-account') exit(1);
require_once dirname(__DIR__, 2) . '/app/Views/helpers.php';
require_once dirname(__DIR__, 2) . '/app/Support/Auth.php';
require_once dirname(__DIR__, 2) . '/app/Support/Tasks.php';
require_once dirname(__DIR__, 2) . '/app/Support/Recurring.php';
require_once dirname(__DIR__, 2) . '/app/Support/Shop.php';
require_once dirname(__DIR__, 2) . '/app/Support/Reports.php';

putenv('MEROTASK_ENV=hosted');
$client = require dirname(__DIR__, 2) . '/config/supabase.php';
$settings = $client->request('GET', '/auth/v1/settings')->data;
if (($settings['mailer_autoconfirm'] ?? false) !== true) {
    fwrite(STDERR, "Hosted auto-confirm is not enabled; no account created.\n");
    exit(1);
}
$auth = new \MeroTask\Support\Auth($client);
$password = bin2hex(random_bytes(24)) . '!Aa9';
$input = ['email' => 'merotask-workflow-' . bin2hex(random_bytes(12)) . '@example.com',
    'password' => $password, 'password_confirmation' => $password, 'full_name' => 'Disposable Workflow Test'];
try {
    $signup = $auth->submit($input, true);
    if (($signup['authenticated'] ?? false) !== true) throw new RuntimeException();
    $user = \MeroTask\Support\ApiSecurity::requireAuthenticatedUser($client);
    $id = $user->id;
    if ((new \MeroTask\Support\Tasks($client, $user))->all() !== []) throw new RuntimeException();
    $out = $auth->logout();
    if (!$out['remote_revoked']) throw new RuntimeException();
    $login = $auth->submit($input, false);
    if (!$login['authenticated'] || \MeroTask\Support\ApiSecurity::requireAuthenticatedUser($client)->id !== $id) throw new RuntimeException();
    $pair=$_SESSION['_merotask_tokens'];
    $_SESSION['_merotask_tokens']=new \MeroTask\Support\SessionTokens($pair->accessToken(),$pair->refreshToken(),time()-1);
    $user=\MeroTask\Support\ApiSecurity::requireAuthenticatedUser($client);
    if ($user->id !== $id) throw new RuntimeException();
    $tasks=new \MeroTask\Support\Tasks($client,$user);
    $rows=$tasks->save(['title'=>'Disposable Hosted Workflow','due_date'=>gmdate('Y-m-d'),'category'=>'Uncategorized']);
    if (count($rows)!==1) throw new RuntimeException();
    $rows=$tasks->status(['id'=>$rows[0]['id'],'revision'=>$rows[0]['revision'],'status'=>'completed']);
    if ($rows[0]['status']!=='completed') throw new RuntimeException();
    $rows=$tasks->delete(['id'=>$rows[0]['id'],'revision'=>$rows[0]['revision']]);
    if ($rows!==[]) throw new RuntimeException();
    $recurring=new \MeroTask\Support\Recurring($client,$user);
    $today=(new DateTimeImmutable('now',new DateTimeZone('Asia/Kathmandu')))->format('Y-m-d');
    $routines=$recurring->save(['name'=>'Disposable Hosted Routine','frequency'=>'daily',
        'startDate'=>(new DateTimeImmutable($today))->modify('-1 day')->format('Y-m-d'),'active'=>true]);
    if(count($tasks->all())!==2||$recurring->sync()!==0)throw new RuntimeException();
    $recurring->delete(['id'=>$routines[0]['id'],'revision'=>$routines[0]['revision']]);
    if(count($tasks->all())!==2)throw new RuntimeException();
    foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);
    $fund=$tasks->save(['title'=>'Disposable Shop Funding','due_date'=>$today,'completion_reward'=>20]);
    $fund=$tasks->status(['id'=>$fund[0]['id'],'revision'=>$fund[0]['revision'],'status'=>'completed']);
    $tasks->delete(['id'=>$fund[0]['id'],'revision'=>$fund[0]['revision']]);
    $shop=new \MeroTask\Support\Shop($client,$user);
    $reward=$shop->save(['name'=>'Disposable Hosted Reward','price'=>5,'category'=>'Other']);
    $request=['id'=>$reward['id'],'price'=>5,'revision'=>0,'request_id'=>'20000000-0000-4000-8000-000000000001'];
    $redemption=$shop->redeem($request);$retry=$shop->redeem($request);
    if($redemption['id']!==$retry['id']||$retry['balance']!==15)throw new RuntimeException();
    $shop->useReward(['id'=>$redemption['id']]);$shop->archive(['id'=>$reward['id'],'revision'=>0]);
    $reports=new \MeroTask\Support\Reports($client,$user);
    $report=$reports->generate(['type'=>'daily','date'=>$today,'request_id'=>'30000000-0000-4000-8000-000000000001']);
    if($reports->find($report['id'])['snapshot']['metrics'][0][1]!==0)throw new RuntimeException();
    $batch=\MeroTask\Support\Uuid::generate();
    $import=['p_batch'=>$batch,'p_timezone'=>'Asia/Kathmandu','p_rows'=>[['title'=>'Disposable Hosted Import','description'=>'','category_id'=>null,
        'due_date'=>$today,'due_time'=>'','priority'=>'medium','completion_reward'=>0,'failure_penalty'=>0]]];
    $token=$_SESSION['_merotask_tokens']->accessToken();
    $imported=$client->request('POST','/rest/v1/rpc/import_tasks',$import,$token)->data;
    $retried=$client->request('POST','/rest/v1/rpc/import_tasks',$import,$token)->data;
    if(($imported['imported']??null)!==1||($retried['imported']??null)!==1||count($tasks->all())!==1)throw new RuntimeException();
    foreach($tasks->all() as $task)$tasks->delete(['id'=>$task['id'],'revision'=>$task['revision']]);
    $out = $auth->logout();
    if (!$out['remote_revoked']) throw new RuntimeException();
    echo "Hosted Auth/refresh, tasks, recurring catch-up and shop redemption/retry/use passed. Task/routine fixtures removed; disposable Auth and reward/ledger history retained.\n";
} catch (Throwable) {
    fwrite(STDERR, "Hosted Auth workflow failed; no credentials or provider details displayed.\n");
    exit(1);
}
