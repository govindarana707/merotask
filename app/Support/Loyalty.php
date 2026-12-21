<?php
declare(strict_types=1);
namespace MeroTask\Support;
require_once __DIR__.'/Api.php';

final class Loyalty
{
    public function __construct(private readonly SupabaseHttpClient $client,private readonly AuthenticatedUser $user) {}

    /** Settle each eligible overdue task once using the existing owner-scoped, idempotent RPC. */
    public function sync(): void
    {
        $tokens=$_SESSION['_merotask_tokens']??null;
        if (!$tokens instanceof SessionTokens) throw ApiSecurity::authenticationRequired();
        try {
            $this->client->request('POST','/rest/v1/rpc/sync_loyalty',new \stdClass(),$tokens->accessToken());
        } catch (SupabaseException) {throw new ApiException('Unable to update loyalty points. Please try again.','LOYALTY_UNAVAILABLE',503);}
    }

    /** Read the current balance without transferring history columns used only by the ledger page. */
    public function balance(): int
    {
        $tokens=$_SESSION['_merotask_tokens']??null;
        if (!$tokens instanceof SessionTokens) throw ApiSecurity::authenticationRequired();
        $balance=0;$offset=0;
        try {
            do {
                $rows=$this->client->request('GET','/rest/v1/loyalty_transactions',accessToken:$tokens->accessToken(),query:[
                    'select'=>'points','user_id'=>'eq.'.$this->user->id,'order'=>'id.asc','offset'=>$offset,'limit'=>1000
                ])->data;
                if (!is_array($rows)||!array_is_list($rows)) throw new SupabaseException('INVALID_RESPONSE');
                foreach($rows as $row) {
                    if (!is_array($row) || !is_numeric($row['points'] ?? null)) throw new SupabaseException('INVALID_RESPONSE');
                    $balance+=(int)$row['points'];
                }
                $offset+=count($rows);
            } while(count($rows)===1000);
        } catch (SupabaseException) {throw new ApiException('Unable to load loyalty points. Please try again.','LOYALTY_UNAVAILABLE',503);}
        return $balance;
    }

    public function snapshot(bool $sync = false): array
    {
        $tokens=$_SESSION['_merotask_tokens']??null;
        if (!$tokens instanceof SessionTokens) throw ApiSecurity::authenticationRequired();
        try {
            if ($sync) $this->sync();
            $all=[];$offset=0;
            do {
                $rows=$this->client->request('GET','/rest/v1/loyalty_transactions',accessToken:$tokens->accessToken(),query:[
                    'select'=>'id,task_id,task_name,kind,points,created_at','user_id'=>'eq.'.$this->user->id,'order'=>'id.asc','offset'=>$offset,'limit'=>1000
                ])->data;
                if (!is_array($rows)||!array_is_list($rows)) throw new SupabaseException('INVALID_RESPONSE');
                array_push($all,...$rows);$offset+=count($rows);
            } while(count($rows)===1000);
        } catch (SupabaseException) {throw new ApiException('Unable to load loyalty points. Please try again.','LOYALTY_UNAVAILABLE',503);}
        $balance=0;$earned=0;$deducted=0;$transactions=[];
        foreach($all as $row) {
            $points=(int)$row['points'];$balance+=$points;
            if($row['kind']!=='adjustment'){$earned+=max(0,$points);$deducted+=max(0,-$points);}
            $transactions[]=$row+['type'=>$row['kind']==='adjustment'?'adjustment':($row['kind']==='reward'?'earned':'deducted'),'balance_after'=>$balance];
        }
        return ['balance'=>$balance,'earned'=>$earned,'deducted'=>$deducted,'count'=>count($transactions),'transactions'=>array_reverse($transactions)];
    }
}
