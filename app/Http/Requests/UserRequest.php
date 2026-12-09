<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Edit user oleh Admin (M14): name, email, role & password milik Bausec (ditimpa tiap login), jadi tidak ada di rules. */
class UserRequest extends FormRequest
{
    public function rules(): array
    {
        $user = $this->route('user');

        return [
            // Edit boleh mempertahankan departemen saat ini walau terhapus; memilih departemen terhapus lain ditolak.
            'department_id' => ['nullable', 'integer', Rule::when(
                $user->department_id === null || (int) $this->input('department_id') !== (int) $user->department_id,
                [Rule::exists('departments', 'id')->withoutTrashed()],
            )],
            'phone' => ['nullable', 'string', 'max:30'],
        ];
    }
}
