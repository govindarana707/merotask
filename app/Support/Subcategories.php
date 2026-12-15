<?php
declare(strict_types=1);
namespace MeroTask\Support;
require_once __DIR__.'/Api.php';

final class Subcategories
{
    public function __construct(private readonly SupabaseHttpClient $client, private readonly AuthenticatedUser $user) {}

    private function request(string $method, ?array $body=null, array $query=[]): array
    {
        $tokens=$_SESSION['_merotask_tokens']??null;
        if (!$tokens instanceof SessionTokens) throw ApiSecurity::authenticationRequired();
        try {
            $rows=$this->client->request($method,'/rest/v1/subcategories',$body,$tokens->accessToken(),
                ['user_id'=>'eq.'.$this->user->id]+$query)->data;
        } catch (SupabaseException $error) {
            if ($error->httpStatus===409) throw new ApiException(
                $method==='DELETE' ? 'This subcategory is used by a task or recurring task and cannot be deleted.' : 'A subcategory with this name already exists under this category.',
                $method==='DELETE' ? 'SUBCATEGORY_IN_USE' : 'SUBCATEGORY_CONFLICT',409);
            if ($error->httpStatus===403) throw new ApiException('The category is no longer available. Refresh and try again.','SUBCATEGORY_REJECTED',403);
            throw new ApiException('Unable to update subcategories. Please try again.','SUBCATEGORY_UNAVAILABLE',503);
        }
        if (!is_array($rows)||!array_is_list($rows)) throw new ApiException('Unable to load subcategories.','SUBCATEGORY_UNAVAILABLE',503);
        return $rows;
    }

    public function all(): array
    {
        $all=[];$offset=0;
        do {
            $rows=$this->request('GET',query:['select'=>'id,category_id,name','order'=>'name.asc,id.asc','limit'=>1000,'offset'=>$offset]);
            array_push($all,...$rows);$offset+=count($rows);
        } while (count($rows)===1000);
        return $all;
    }

    private function ids(array $input): array
    {
        $parent=$input['category_id']??null;$id=$input['id']??null;
        if (!Uuid::isValid($parent)||($id!==null&&!Uuid::isValid($id))) throw ApiException::validation(['name'=>'Choose a valid category and subcategory.']);
        return [$parent,$id];
    }

    public function save(array $input): array
    {
        [$parent,$id]=$this->ids($input);
        $name=is_string($input['name']??null)?preg_replace('/\s+/u',' ',trim($input['name'])):'';
        if (!is_string($name)||preg_match('/\A.{1,60}\z/usD',$name)!==1) throw ApiException::validation(['name'=>'Enter a subcategory name of up to 60 characters.']);
        // Owner-scoped parent lookup plus composite FK/RLS also protects direct Data API operations.
        require_once __DIR__.'/Categories.php';
        if (!in_array($parent,array_column((new Categories($this->client,$this->user))->all(),'id'),true)) throw new ApiException('Category not found.','CATEGORY_NOT_FOUND',404);
        $rows=$id===null
            ? $this->request('POST',['user_id'=>$this->user->id,'category_id'=>$parent,'name'=>$name])
            : $this->request('PATCH',['name'=>$name],['category_id'=>'eq.'.$parent,'id'=>'eq.'.$id]);
        if (count($rows)!==1) throw new ApiException('Subcategory not found.','SUBCATEGORY_NOT_FOUND',404);
        return $rows[0];
    }

    public function delete(array $input): array
    {
        [$parent,$id]=$this->ids($input);
        if ($id===null) throw ApiException::validation(['id'=>'Choose a subcategory.']);
        $rows=$this->request('DELETE',query:['category_id'=>'eq.'.$parent,'id'=>'eq.'.$id]);
        if (count($rows)!==1) throw new ApiException('Subcategory not found.','SUBCATEGORY_NOT_FOUND',404);
        return ['id'=>$id];
    }
}
