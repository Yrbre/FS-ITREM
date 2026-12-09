<?php

namespace App\Repositories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;

class CategoryRepository extends MasterRepository
{
    protected string $model = Category::class;

    protected array $columns = ['id', 'name', 'code', 'description'];

    protected array $searchable = ['name', 'code'];

    protected function sorts(): array
    {
        return ['name' => 'name', 'code' => 'code', 'items_count' => 'items_count'];
    }

    /** `items_count` hanya menghitung item yang belum dihapus. */
    protected function query(): Builder
    {
        return parent::query()->withCount('items');
    }
}
