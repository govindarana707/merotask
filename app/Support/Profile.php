<?php
declare(strict_types=1);
namespace MeroTask\Support;
require_once __DIR__.'/Api.php';
final class Profile {
 public function __construct(private SupabaseHttpClient $client, private AuthenticatedUser $user) {}
 public function password(array $input): array {
  $current=$input['current_password']??null;$next=$input['new_password']??null;
  if(!is_string($current)||$current===''||strlen($current)>1024||!is_string($next)||strlen($next)<8||strlen($next)>1024||$next!==($input['confirmation']??null))throw ApiException::validation(['password'=>'Provide your current password and matching new passwords of at least 8 characters.']);
  SessionSecurity::start();$user=ApiSecurity::requireAuthenticatedUser($this->client);
  if($user->id!==$this->user->id)throw ApiSecurity::authenticationRequired();
  try {
   $account=$this->client->request('GET','/auth/v1/user',accessToken:$_SESSION['_merotask_tokens']->accessToken())->data;
   $pair=$this->client->request('POST','/auth/v1/token',['email'=>$account['email'],'password'=>$current],query:['grant_type'=>'password'])->data;
   $verified=AuthenticatedUser::verify($this->client,$pair['access_token']);
   if($verified->id!==$user->id)throw ApiSecurity::authenticationRequired();
   $this->client->request('PUT','/auth/v1/user',['password'=>$next],$pair['access_token']);
   ApiSecurity::establishSession($this->client,$pair['access_token'],$pair['refresh_token']);
  }catch(SupabaseException){throw new ApiException('Password change failed. Check your current password and try again.','PASSWORD_REJECTED',422);}
  return ['changed'=>true];
 }
 public function save(array $input): array {
  $name=is_string($input['full_name']??null)?trim($input['full_name']):'';
  if($name===''||mb_strlen($name)>80)throw ApiException::validation(['full_name'=>'Enter a name of up to 80 characters.']);
  SessionSecurity::start();
  $user=ApiSecurity::requireAuthenticatedUser($this->client);
  if($user->id!==$this->user->id)throw ApiSecurity::authenticationRequired();
  $tokens=$_SESSION['_merotask_tokens'];
  try {
   $this->client->request('PUT','/auth/v1/user',['data'=>['full_name'=>$name]],$tokens->accessToken());
   $_SESSION['_merotask_verified_user']=AuthenticatedUser::verify($this->client,$tokens->accessToken());
  } catch(SupabaseException){throw new ApiException('Unable to save profile. Please try again.','PROFILE_UNAVAILABLE',503);}
  return ['full_name'=>$name];
 }
}
