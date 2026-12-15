<?php
declare(strict_types=1);
require_once dirname(__DIR__,2).'/app/Views/helpers.php';
require_once dirname(__DIR__,2).'/app/Support/Auth.php';
require_once dirname(__DIR__,2).'/app/Support/Categories.php';
require_once dirname(__DIR__,2).'/app/Support/Subcategories.php';
use MeroTask\Support\{Auth,ApiSecurity,ApiException,Categories,Subcategories};
putenv('MEROTASK_ENV=local');putenv('APP_ENV=development');
$client=require dirname(__DIR__,2).'/config/supabase.php';
if($client->origin()!=='http://127.0.0.1:59421')throw new RuntimeException('Local Supabase required.');
function sub_assert(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
function sub_error(string $code,callable $action):void {
    try {$action();} catch(ApiException $error) {sub_assert($error->errorCode()===$code,'Unexpected error: '.$error->errorCode());return;}
    throw new RuntimeException('Expected '.$code);
}
$auth=new Auth($client);$password=bin2hex(random_bytes(20)).'Aa9!';
$auth->submit(['email'=>'subcategory-'.bin2hex(random_bytes(12)).'@example.com','password'=>$password,'password_confirmation'=>$password,'full_name'=>'Disposable Subcategory Test'],true);
$user=ApiSecurity::requireAuthenticatedUser($client);
$categories=new Categories($client,$user);$children=new Subcategories($client,$user);
try {
    $parents=$categories->save(['name'=>'Parent','icon'=>'layers']);$parent=$parents[0]['id'];
    $child=$children->save(['category_id'=>$parent,'name'=>'  Reading   books  ']);
    sub_assert($child['name']==='Reading books','Name normalization failed.');
    sub_assert(count($children->all())===1,'Saved child not listed.');
    sub_error('SUBCATEGORY_CONFLICT',fn()=>$children->save(['category_id'=>$parent,'name'=>'READING BOOKS']));
    sub_error('VALIDATION_ERROR',fn()=>$children->save(['category_id'=>$parent,'name'=>' ']));
    sub_error('CATEGORY_NOT_FOUND',fn()=>$children->save(['category_id'=>$child['id'],'name'=>'Third level']));
    $saved=$children->save(['category_id'=>$parent,'id'=>$child['id'],'name'=>'Books']);
    sub_assert($saved['name']==='Books','Edit failed.');
    sub_error('CATEGORY_IN_USE',fn()=>$categories->delete(['id'=>$parent]));
    $children->delete(['category_id'=>$parent,'id'=>$child['id']]);
    sub_assert($children->all()===[],'Delete failed.');
    sub_error('SUBCATEGORY_NOT_FOUND',fn()=>$children->delete(['category_id'=>$parent,'id'=>$child['id']]));
    $categories->delete(['id'=>$parent]);

} finally {
    foreach($children->all() as $child)$children->delete(['category_id'=>$child['category_id'],'id'=>$child['id']]);
    foreach($categories->all() as $parent)$categories->delete(['id'=>$parent['id']]);
    $auth->logout();
}

echo "Subcategory PHP/REST checks passed.\n";
