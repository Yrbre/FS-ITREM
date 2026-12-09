<?php

namespace App\Services;

use App\Repositories\VendorRepository;

class VendorService extends MasterService
{
    public function __construct(VendorRepository $repository)
    {
        parent::__construct($repository);
    }
}
