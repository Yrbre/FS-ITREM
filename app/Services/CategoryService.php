<?php

namespace App\Services;

use App\Repositories\CategoryRepository;

class CategoryService extends MasterService
{
    public function __construct(CategoryRepository $repository)
    {
        parent::__construct($repository);
    }
}
