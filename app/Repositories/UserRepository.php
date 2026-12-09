<?php

namespace App\Repositories;

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class UserRepository extends MasterRepository
{
    protected string $model = User::class;

    protected array $columns = ['id', 'name', 'email', 'role', 'phone', 'department_id'];

    protected array $searchable = ['name', 'email'];

    /** Buat user bila email belum pernah dipakai, termasuk oleh user terhapus (dipakai seeder). */
    public function firstOrCreateByEmail(string $email, array $attributes): User
    {
        return User::withTrashed()->firstOrCreate(['email' => $email], $attributes);
    }

    /** Login Bausec: hanya lewat NIK, termasuk user terhapus. Jangan lewat email: email bisa diubah sendiri di Profil (plan/m15 §2). */
    public function findForLogin(string $nik): ?User
    {
        return User::withTrashed()->where('nik', $nik)->first();
    }

    /** Email dipakai user lain (termasuk terhapus); `$exceptId` null = semua user. */
    public function emailTaken(string $email, ?int $exceptId): bool
    {
        return User::withTrashed()->where('email', $email)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists();
    }

    protected function sorts(): array
    {
        return [
            'name' => 'users.name',
            'email' => 'users.email',
            'role' => 'users.role',
            'department' => Department::withTrashed()->select('name')->whereColumn('departments.id', 'users.department_id'),
        ];
    }

    protected function query(): Builder
    {
        return parent::query()->with('department:id,name');
    }
}
