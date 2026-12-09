<?php

namespace App\Repositories;

use App\Models\Setting;
use Illuminate\Database\Eloquent\Collection;

class SettingRepository
{
    /** @return Collection<int, Setting> */
    public function all(): Collection
    {
        return Setting::all();
    }

    /** Baris baru memakai type default kolom (`string`); baris lama mempertahankan type-nya. */
    public function updateValue(string $key, ?string $value, ?int $userId = null): Setting
    {
        return Setting::updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $userId]);
    }
}
