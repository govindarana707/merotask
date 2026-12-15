<?php
declare(strict_types=1);

namespace MeroTask\Support;
require_once __DIR__ . '/Api.php';

final class Categories
{
    public const ICONS = ['book-open','dumbbell','sprout','briefcase','wallet','home','user','layers'];
    public function __construct(private readonly SupabaseHttpClient $client, private readonly AuthenticatedUser $user) {}

    private function request(string $method, ?array $body = null, array $query = []): mixed
    {
        $tokens = $_SESSION['_merotask_tokens'] ?? null;
        if (!$tokens instanceof SessionTokens) throw ApiSecurity::authenticationRequired();
        try {
            return $this->client->request($method, '/rest/v1/categories', $body, $tokens->accessToken(),
                ['user_id' => 'eq.' . $this->user->id] + $query)->data;
        } catch (SupabaseException $error) {
            if (in_array($error->httpStatus,[400,409],true) && $method === 'DELETE') throw new ApiException('Delete the subcategories under this category first.','CATEGORY_IN_USE',409);
            if ($error->httpStatus === 409) throw new ApiException('A category with this name already exists.', 'CATEGORY_CONFLICT', 409);
            throw new ApiException('Unable to update categories. Please try again.', 'CATEGORY_UNAVAILABLE', 503);
        }
    }

    public function all(bool $withSubcategories = false): array
    {
        $rows = $this->request('GET', query: ['select' => $withSubcategories ? 'id,name,icon,subcategories(id,name)' : 'id,name,icon','order' => 'name.asc','limit' => 1000]);
        if (!is_array($rows) || !array_is_list($rows)) throw new ApiException('Unable to load categories.', 'CATEGORY_UNAVAILABLE', 503);
        return $rows;
    }

    public function save(array $input): array
    {
        $name = is_string($input['name'] ?? null) ? preg_replace('/\s+/u',' ',trim($input['name'])) : '';
        $icon = $input['icon'] ?? null;
        if (is_string($name) && strcasecmp($name,'Uncategorized') === 0) throw ApiException::validation(['name'=>'Uncategorized is reserved for tasks without a category.']);
        if (!is_string($name) || preg_match('/\A.{1,60}\z/usD', $name) !== 1 || !in_array($icon,self::ICONS,true)) {
            throw ApiException::validation(['name' => 'Enter a name up to 60 characters and choose an icon.']);
        }
        $id = $input['id'] ?? null;
        if ($id !== null && !Uuid::isValid($id)) throw ApiException::validation(['id' => 'Invalid category.']);
        if ($id !== null) {
            if (!in_array($id,array_column($this->all(),'id'),true)) throw new ApiException('Category not found.','CATEGORY_NOT_FOUND',404);
            $this->request('PATCH', ['name'=>$name,'icon'=>$icon], ['id'=>'eq.'.$id]);
        } else {
            $this->request('POST',['user_id'=>$this->user->id,'name'=>$name,'icon'=>$icon]);
        }
        return $this->all();
    }

    public function delete(array $input): array
    {
        $id = $input['id'] ?? null;
        if (!Uuid::isValid($id)) throw ApiException::validation(['id'=>'Invalid category.']);
        if (!in_array($id,array_column($this->all(),'id'),true)) throw new ApiException('Category not found.','CATEGORY_NOT_FOUND',404);
        $this->request('DELETE',query:['id'=>'eq.'.$id]);
        return $this->all();
    }
}
