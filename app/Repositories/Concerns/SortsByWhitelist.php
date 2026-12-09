<?php

namespace App\Repositories\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

/** Sort index ala data table (plan/m16 §4): `sort=key` naik, `sort=-key` turun, hanya kunci daftar putih. */
trait SortsByWhitelist
{
    /** Kunci berisi teks: diurutkan tanpa membedakan huruf besar/kecil (LOWER jalan sama di SQLite & MySQL). */
    private const TEXT_SORTS = ['name', 'item', 'vendor', 'category', 'pic', 'creator', 'department', 'email', 'code', 'invoice_no'];

    /**
     * Kunci `id` selalu diterima. Kunci tak dikenal/kosong → `$default` (kunci default boleh tidak ada di `$columns`, mis. `-id` = hanya id).
     * Urutan terakhir selalu id dengan arah yang sama agar paginasi stabil.
     *
     * @param  array<string, string|Builder|array<int, string|Builder>>  $columns  kunci → kolom/subquery (array = beberapa kolom berurutan)
     */
    protected function applySort(Builder $query, ?string $sort, array $columns, string $default): Builder
    {
        $sort = (string) $sort;
        $columns += ['id' => []]; // `id` di semua index = waktu dibuat (Terbaru/Terlama mobile); urutan akhir id di bawah sudah cukup
        if (! array_key_exists(ltrim($sort, '-'), $columns) || str_starts_with($sort, '--')) {
            $sort = $default;
        }
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $key = ltrim($sort, '-');

        foreach (Arr::wrap($columns[$key] ?? []) as $column) {
            if (! in_array($key, self::TEXT_SORTS, true)) {
                $query->orderBy($column, $direction);
            } elseif ($column instanceof Builder) {
                $query->orderByRaw('LOWER(('.$column->toSql().')) '.$direction, $column->getBindings());
            } else {
                $query->orderByRaw('LOWER('.$query->getQuery()->getGrammar()->wrap($column).') '.$direction);
            }
        }

        return $query->orderBy($query->qualifyColumn('id'), $direction);
    }
}
