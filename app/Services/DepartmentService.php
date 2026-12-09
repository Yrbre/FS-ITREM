<?php

namespace App\Services;

use App\Repositories\DepartmentRepository;

class DepartmentService extends MasterService
{
    public function __construct(DepartmentRepository $repository)
    {
        parent::__construct($repository);
    }
}
