<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/** Unique yang ikut menghitung baris soft-deleted (index unique DB juga begitu), dengan pesan berbeda untuk keduanya. */
class UniqueWithTrashed implements ValidationRule
{
    public function __construct(private string $table, private string $column, private ?int $ignoreId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $row = DB::table($this->table)
            ->where($this->column, $value)
            ->when($this->ignoreId, fn ($q) => $q->where('id', '!=', $this->ignoreId))
            ->first(['deleted_at']);

        if ($row) {
            $row->deleted_at
                ? $fail(':attribute sudah dipakai oleh data yang dihapus.')
                : $fail('validation.unique')->translate();
        }
    }
}
