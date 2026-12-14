<?php
declare(strict_types=1);
namespace MeroTask\Support;
require_once __DIR__.'/RewardImages.php';
require_once __DIR__.'/Loyalty.php';

final class Shop
{
    public const CATEGORIES=['Food and Drinks','Entertainment','Gaming','Shopping','Personal Time','Experiences','Other'];
    public function __construct(private readonly SupabaseHttpClient $client,private readonly AuthenticatedUser $user) {}
    private function request(string $method,string $path,mixed $body=null,array $query=[]):mixed
    {
        $tokens=$_SESSION['_merotask_tokens']??null;
        if(!$tokens instanceof SessionTokens)throw ApiSecurity::authenticationRequired();
        try{return $this->client->request($method,$path,$body,$tokens->accessToken(),$query)->data;}
        catch(SupabaseException $error){
            if(in_array($error->httpStatus,[400,403,404,409],true))throw new ApiException('Reward changed, unavailable, or insufficient points. Refresh and try again.','REWARD_REJECTED',409);
            throw new ApiException('Reward service is temporarily unavailable.','REWARD_UNAVAILABLE',503);
        }
    }
    private function rows(string $table):array
    {
        $all=[];$offset=0;
        do {
            $rows=$this->request('GET','/rest/v1/'.$table,query:['user_id'=>'eq.'.$this->user->id,'order'=>'id.asc','limit'=>1000,'offset'=>$offset]);
            if(!is_array($rows)||!array_is_list($rows))throw new ApiException('Unable to load rewards.','REWARD_UNAVAILABLE',503);
            array_push($all,...$rows);$offset+=count($rows);
        }while(count($rows)===1000);
        return $all;
    }
    public function snapshot():array
    {
        $rewards=$this->rows('rewards');$redemptions=$this->rows('redemptions');
        foreach($rewards as &$row)$row['image_url']=$row['image_key']===null?'':app_url('image.php?image='.$row['image_key']);unset($row);
        foreach($redemptions as &$row){$row['name']=$row['reward_name'];$row['status']=$row['usage_status']==='used'?'Used':'Redeemed';
            $row['image_url']=$row['image_key']===null?'':app_url('image.php?image='.$row['image_key']);}unset($row);
        usort($redemptions,static fn($a,$b)=>strcmp($b['redeemed_at'],$a['redeemed_at']));
        return ['rewards'=>$rewards,'redemptions'=>$redemptions];
    }
    private function existing(array $input):array
    {
        if(!Uuid::isValid($input['id']??null))throw ApiException::validation(['id'=>'Invalid reward.']);
        $revision=filter_var($input['revision']??null,FILTER_VALIDATE_INT);
        foreach($this->rows('rewards') as $row)if($row['id']===$input['id']) {
            if($revision===false||$revision!==$row['revision'])throw new ApiException('Reward changed. Reload and try again.','REWARD_CONFLICT',409);
            return $row;
        }
        throw new ApiException('Reward not found.','REWARD_NOT_FOUND',404);
    }
    private function cleanup(?string $key):void
    {
        if($key===null)return;
        foreach(['rewards','redemptions'] as $table)foreach($this->rows($table) as $row)if($row['image_key']===$key)return;
        RewardImages::remove($this->user,$key);
    }
    public function save(array $input,array $files=[]):array
    {
        $id=$input['reward_id']??$input['id']??null;if($id==='')$id=null;
        $row=$id===null?null:$this->existing(['id'=>$id,'revision'=>$input['revision']??null]);
        $name=is_string($input['name']??null)?trim($input['name']):'';$description=$input['description']??'';
        $price=filter_var($input['price']??null,FILTER_VALIDATE_INT);$status=$input['status']??'available';$category=$input['category']??'Other';
        if(preg_match('/\A.{1,120}\z/usD',$name)!==1||!is_string($description)||preg_match('/\A.{0,300}\z/usD',$description)!==1
            ||$price===false||$price<1||$price>10000000||!in_array($category,self::CATEGORIES,true)||!in_array($status,['available','archived'],true)) {
            throw ApiException::validation(['reward'=>'Enter a name, category, whole positive price and description up to 300 characters.']);
        }
        $oldKey=$row['image_key']??null;$key=($input['remove_image']??'0')==='1'?null:$oldKey;$uploaded=null;
        if(isset($files['image'])&&($files['image']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$key=$uploaded=RewardImages::store($this->user,$files['image']);
        $body=['name'=>$name,'description'=>$description,'price'=>$price,'category'=>$category,'status'=>$status,'image_key'=>$key];
        try {
            if($row){$body['revision']=$row['revision']+1;$result=$this->request('PATCH','/rest/v1/rewards',$body,['id'=>'eq.'.$id,'user_id'=>'eq.'.$this->user->id,'revision'=>'eq.'.$row['revision']]);}
            else{$body['user_id']=$this->user->id;$result=$this->request('POST','/rest/v1/rewards',$body);}
            if(!is_array($result)||count($result)!==1)throw new ApiException('Reward changed. Reload and try again.','REWARD_CONFLICT',409);
        }catch(\Throwable $error){
            if($uploaded!==null)try{$this->cleanup($uploaded);}catch(\Throwable){error_log('MeroTask deferred image cleanup.');}
            throw $error;
        }
        if($oldKey!==$key)try{$this->cleanup($oldKey);}catch(\Throwable){error_log('MeroTask deferred image cleanup.');}
        return ['id'=>$result[0]['id']];
    }
    public function archive(array $input):array
    {
        $row=$this->existing($input);
        $result=$this->request('PATCH','/rest/v1/rewards',['status'=>'archived','revision'=>$row['revision']+1],
            ['user_id'=>'eq.'.$this->user->id,'id'=>'eq.'.$row['id'],'revision'=>'eq.'.$row['revision']]);
        if(!is_array($result)||count($result)!==1)throw new ApiException('Reward changed.','REWARD_CONFLICT',409);
        return ['id'=>$row['id']];
    }
    public function redeem(array $input):array
    {
        if(!Uuid::isValid($input['id']??null)||!Uuid::isValid($input['request_id']??null)||!is_int($input['price']??null)||!is_int($input['revision']??null))throw ApiException::validation(['reward'=>'Invalid redemption request.']);
        $id=$this->request('POST','/rest/v1/rpc/redeem_reward',['p_reward'=>$input['id'],'p_request'=>$input['request_id'],'p_price'=>$input['price'],'p_revision'=>$input['revision']]);
        return ['id'=>$id,'balance'=>(new Loyalty($this->client,$this->user))->snapshot()['balance']];
    }
    public function useReward(array $input):array
    {
        if(!Uuid::isValid($input['id']??null))throw ApiException::validation(['id'=>'Invalid redemption.']);
        if(!in_array($input['id'],array_column($this->rows('redemptions'),'id'),true))throw new ApiException('Redemption not found.','REDEMPTION_NOT_FOUND',404);
        return ['id'=>$this->request('POST','/rest/v1/rpc/use_redemption',['p_id'=>$input['id']])];
    }
}
