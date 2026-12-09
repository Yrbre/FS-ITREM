<?php

namespace App\Repositories;

use App\Models\Department;

class DepartmentRepository extends MasterRepository
{
    protected string $model = Department::class;

    protected array $columns = ['id', 'name', 'code'];

    protected array $searchable = ['name', 'code'];

    protected function sorts(): array
    {
        return ['name' => 'name', 'code' => 'code'];
    }
}
