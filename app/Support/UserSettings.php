<?php
declare(strict_types=1);
namespace MeroTask\Support;
require_once __DIR__.'/Api.php';

final class UserSettings
{
    public const TIMEZONES=['Asia/Kathmandu','UTC','Asia/Kolkata'];
    public function __construct(private readonly SupabaseHttpClient $client,private readonly AuthenticatedUser $user) {}
    public function get(): array
    {
        $tokens=$_SESSION['_merotask_tokens']??null;
        if(!$tokens instanceof SessionTokens)throw ApiSecurity::authenticationRequired();
        $rows=$this->client->request('GET','/rest/v1/user_settings',accessToken:$tokens->accessToken(),query:[
            'select'=>'timezone','user_id'=>'eq.'.$this->user->id,'limit'=>1
        ])->data;
        if(!is_array($rows)||!array_is_list($rows))throw new SupabaseException('INVALID_RESPONSE');
        $timezone=$rows[0]['timezone']??'Asia/Kathmandu';
        if(!in_array($timezone,self::TIMEZONES,true))throw new SupabaseException('INVALID_RESPONSE');
        return ['timezone'=>$timezone];
    }
}
