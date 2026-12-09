<?php

namespace App\Policies;

use App\Models\Item;
use App\Models\User;

/** Lihat item = semua role (cukup login); ubah = admin & staff (Gate `manage-items`). */
class ItemPolicy
{
    public function create(User $user): bool
    {
        return $user->can('manage-items');
    }

    /** Termasuk aksi In Progress, Stop, Aktifkan kembali. */
    public function update(User $user, Item $item): bool
    {
        return $user->can('manage-items');
    }

    public function delete(User $user, Item $item): bool
    {
        return $user->can('manage-items');
    }
}
