<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ItemRequest extends FormRequest
{
    public function rules(): array
    {
        $item = $this->route('item');

        // Pilihan harus tidak terhapus, kecuali nilai lama item yang sedang diedit.
        $activeOrCurrent = fn (string $field, string $table) => ['integer', Rule::when(
            $item?->{$field} === null || (int) $this->input($field) !== (int) $item->{$field},
            [Rule::exists($table, 'id')->withoutTrashed()],
        )];

        return [
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['required', ...$activeOrCurrent('category_id', 'categories')],
            'vendor_id' => ['nullable', ...$activeOrCurrent('vendor_id', 'vendors')],
            'department_id' => ['nullable', ...$activeOrCurrent('department_id', 'departments')],
            'pic_id' => ['required', ...$activeOrCurrent('pic_id', 'users')],
            'start_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:expiry_date'],
            'expiry_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string'],
            'schedules' => ['required', 'array', 'min:1'],
            'schedules.*' => ['required', 'integer', 'between:0,365', 'distinct'],
        ];
    }
}
