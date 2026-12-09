<?php

namespace App\Repositories;

use App\Repositories\Concerns\SortsByWhitelist;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Query bersama master data (M2): cari `q`, `sort` daftar putih (default nama), 20 per halaman, soft delete. */
abstract class MasterRepository
{
    use SortsByWhitelist;

    /** @var class-string<Model> */
    protected string $model;

    /** Kolom yang dikirim ke halaman index. */
    protected array $columns;

    /** Kolom yang dicocokkan dengan `q`. */
    protected array $searchable = ['name'];

    public function paginate(?string $q, ?string $sort = null): LengthAwarePaginator
    {
        $query = $this->query()
            ->when($q, fn (Builder $query) => $query->where(function (Builder $w) use ($q) {
                foreach ($this->searchable as $column) {
                    $w->orWhere($column, 'like', "%{$q}%");
                }
            }));

        return $this->applySort($query, $sort, $this->sorts(), 'name')
            ->paginate(20)
            ->withQueryString();
    }

    /**
     * Pilihan select: baris aktif + `$keepId` walau terhapus (nilai lama data yang sedang diedit).
     *
     * @return Collection<int, array{id: int, name: string, deleted: bool}>
     */
    public function options(?int $keepId = null): Collection
    {
        return $this->model::withTrashed()
            ->where(fn ($q) => $q->whereNull('deleted_at')->orWhere('id', $keepId))
            ->orderBy('name')
            ->get(['id', 'name', 'deleted_at'])
            ->map(fn (Model $row) => ['id' => $row->id, 'name' => $row->name, 'deleted' => $row->trashed()]);
    }

    public function create(array $data): Model
    {
        return $this->model::create($data);
    }

    public function update(Model $row, array $data): Model
    {
        $row->update($data);

        return $row;
    }

    public function delete(Model $row): void
    {
        $row->delete();
    }

    /** Kunci `sort` index → kolom/subquery (plan/m16 §3). */
    protected function sorts(): array
    {
        return ['name' => 'name'];
    }

    protected function query(): Builder
    {
        return $this->model::query()->select($this->columns);
    }
}
