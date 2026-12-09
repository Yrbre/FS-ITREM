<?php

namespace App\Services;

use App\Repositories\MasterRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

/** CRUD master tanpa aturan khusus: hapus = soft delete, boleh walau masih dipakai item. */
abstract class MasterService
{
    public function __construct(protected MasterRepository $repository) {}

    public function paginate(?string $q, ?string $sort = null): LengthAwarePaginator
    {
        return $this->repository->paginate($q, $sort);
    }

    public function create(array $data): Model
    {
        return $this->repository->create($data);
    }

    public function update(Model $row, array $data): Model
    {
        return $this->repository->update($row, $data);
    }

    public function delete(Model $row): void
    {
        $this->repository->delete($row);
    }
}
