<?php
declare(strict_types=1);
namespace MeroTask\Support;
require_once __DIR__.'/Schedule.php';

final class BreakPeriods
{
    public function __construct(private readonly SupabaseHttpClient $client,private readonly AuthenticatedUser $user) {}
    private function request(string $method,string $path,mixed $body=null,array $query=[]):mixed
    {
        $tokens=$_SESSION['_merotask_tokens']??null;
        if(!$tokens instanceof SessionTokens)throw ApiSecurity::authenticationRequired();
        try{return $this->client->request($method,$path,$body,$tokens->accessToken(),$query)->data;}
        catch(SupabaseException $error){
            if($error->httpStatus===409)throw new ApiException('This break overlaps another break. Choose a different period.','BREAK_OVERLAP',409);
            if($error->httpStatus===400)throw ApiException::validation(['break'=>'Choose a future start date and a later resume date. Past dates cannot be used.']);
            if($error->httpStatus===404)throw new ApiException('Break not found. Refresh and try again.','BREAK_NOT_FOUND',404);
            throw new ApiException('Break Mode is temporarily unavailable. Please try again.','BREAK_UNAVAILABLE',503);
        }
    }
    public function snapshot():array
    {
        $all=[];$offset=0;
        do{
            $rows=$this->request('GET','/rest/v1/break_periods',query:['select'=>'id,starts_at,ends_at,timezone,reason,resumed_at,cancelled_at,created_at',
                'user_id'=>'eq.'.$this->user->id,'order'=>'starts_at.desc,id.desc','limit'=>1000,'offset'=>$offset]);
            if(!is_array($rows)||!array_is_list($rows))throw new ApiException('Unable to load break history.','BREAK_UNAVAILABLE',503);
            array_push($all,...$rows);$offset+=count($rows);
        }while(count($rows)===1000);
        return ['periods'=>$all,'server_now'=>gmdate(DATE_ATOM)];
    }
    /** Only the current and nearest upcoming periods; never transfer Dashboard history. */
    public function dashboard():array
    {
        $rows=$this->request('GET','/rest/v1/break_periods',query:[
            'select'=>'id,starts_at,ends_at,reason','user_id'=>'eq.'.$this->user->id,
            'cancelled_at'=>'is.null','resumed_at'=>'is.null','or'=>'(ends_at.is.null,ends_at.gt.'.gmdate(DATE_ATOM).')',
            'order'=>'starts_at.asc,id.asc','limit'=>2,
        ]);
        if(!is_array($rows)||!array_is_list($rows))throw new ApiException('Unable to load break status.','BREAK_UNAVAILABLE',503);
        return $rows;
    }
    public function create(array $input):array
    {
        $mode=$input['mode']??null;$start=$input['start_date']??null;$resume=$input['resume_date']??null;$reason=$input['reason']??'';
        if(!in_array($mode,['immediate','scheduled'],true)||($mode==='scheduled'&&!Schedule::date($start))
            ||($resume!==null&&$resume!==''&&!Schedule::date($resume))||!is_string($reason)||preg_match('/\A.{0,300}\z/usD',trim($reason))!==1){
            throw ApiException::validation(['break'=>'Choose a start, optional resume date and a reason of up to 300 characters.']);
        }
        $this->request('POST','/rest/v1/rpc/create_break',['p_mode'=>$mode,'p_start'=>$mode==='scheduled'?$start:null,'p_resume'=>$resume===''?null:$resume,'p_reason'=>trim($reason)]);
        return $this->snapshot();
    }
    public function resume(array $input):array
    {
        if(!Uuid::isValid($input['id']??null))throw ApiException::validation(['id'=>'Choose a break.']);
        $this->request('POST','/rest/v1/rpc/resume_break',['p_id'=>$input['id']]);
        require_once __DIR__.'/Recurring.php';
        (new Recurring($this->client,$this->user))->sync();
        return $this->snapshot();
    }
}
