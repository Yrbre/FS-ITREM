<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\User;
use App\Repositories\DepartmentRepository;
use App\Repositories\UserRepository;
use DomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class UserService
{
    public function __construct(private UserRepository $users, private DepartmentRepository $departments) {}

    public function paginate(?string $q, ?string $sort = null): LengthAwarePaginator
    {
        return $this->users->paginate($q, $sort);
    }

    /** Departemen aktif + departemen `$user` saat ini walau terhapus. */
    public function departmentOptions(?User $user = null): Collection
    {
        return $this->departments->options($user?->department_id);
    }

    /** Settings User: Admin hanya mengubah phone & department_id (name/email/role milik Bausec). */
    public function update(User $user, array $data): User
    {
        return $this->users->update($user, $data);
    }

    /** Profil sendiri: `$data` dari ProfileRequest (tanpa role/password). */
    public function updateProfile(User $user, array $data): User
    {
        return $this->users->update($user, $data);
    }

    /**
     * Buat/perbarui user lokal dari login Bausec: cari hanya lewat NIK (termasuk terhapus); NIK baru = user baru.
     * Password lokal tidak diganti (ganti password = sesi lain dikeluarkan `auth.session`); phone & department milik ITREM.
     *
     * @param  array{nik: string, name: string, email: ?string, role: UserRole}  $profile
     *
     * @throws DomainException user lokal sudah dihapus (hapus = blokir akses ITREM)
     */
    public function syncFromBausec(array $profile): User
    {
        $user = $this->users->findForLogin($profile['nik']);

        if ($user?->trashed()) {
            throw new DomainException("user lokal #{$user->id} sudah dihapus");
        }

        // Email Bausec yang sudah dipakai user lokal lain dilewati agar login tidak gagal karena index unik.
        if (! $profile['email'] || $this->users->emailTaken($profile['email'], $user?->id)) {
            unset($profile['email']);
        }

        return $user
            ? $this->users->update($user, $profile)
            : $this->users->create([...$profile, 'password' => Str::random(40)]);
    }

    /** @throws DomainException bila admin menghapus dirinya sendiri */
    public function delete(User $user, User $actor): void
    {
        if ($user->is($actor)) {
            throw new DomainException('Anda tidak bisa menghapus akun sendiri.');
        }

        $this->users->delete($user);
    }
}
