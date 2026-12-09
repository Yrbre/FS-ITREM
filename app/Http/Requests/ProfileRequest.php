<?php

namespace App\Http\Requests;

use App\Rules\UniqueWithTrashed;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Profil sendiri (M10): role tidak ada di rules sehingga tidak ikut `validated()`. */
class ProfileRequest extends FormRequest
{
    public function rules(): array
    {
        $user = $this->user();

        return [
            'name' => ['required', 'string', 'max:100'],
            // Nullable: akun Bausec bisa tanpa email; name & email ditimpa Bausec saat login berikutnya.
            'email' => ['nullable', 'email', 'max:255', new UniqueWithTrashed('users', 'email', $user->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            // Boleh mempertahankan departemen saat ini walau terhapus; memilih departemen terhapus lain ditolak.
            'department_id' => ['nullable', 'integer', Rule::when(
                $user->department_id === null || (int) $this->input('department_id') !== (int) $user->department_id,
                [Rule::exists('departments', 'id')->withoutTrashed()],
            )],
        ];
    }
}
