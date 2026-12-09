<?php

namespace App\Repositories;

use App\Models\Vendor;

class VendorRepository extends MasterRepository
{
    protected string $model = Vendor::class;

    protected array $columns = ['id', 'name', 'notes'];
}
