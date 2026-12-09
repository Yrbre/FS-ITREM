<?php

namespace App\Services;

use App\Models\Setting;
use App\Repositories\SettingRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class SettingService
{
    private const CACHE_KEY = 'settings';

    /** Field form Settings Umum => key setting. */
    private const GENERAL = [
        'check_time' => 'reminder.check_time',
        'overdue_interval_days' => 'reminder.overdue_interval_days',
        'enabled' => 'whatsapp.enabled',
    ];

    public function __construct(private SettingRepository $settings) {}

    /**
     * Nilai setting sudah di-cast sesuai `type`. Bila baris tidak ada / null / tabel belum dimigrasi,
     * fallback ke config itrem (`reminder.check_time` → `itrem.check_time`, `whatsapp.enabled` → `itrem.whatsapp.enabled`).
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? config('itrem.'.Str::chopStart($key, 'reminder.'), $default);
    }

    public function set(string $key, mixed $value, ?int $userId = null): void
    {
        $this->settings->updateValue($key, is_bool($value) ? ($value ? '1' : '0') : $value, $userId);
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array{check_time: string, overdue_interval_days: int, enabled: bool} form Settings Umum */
    public function general(): array
    {
        return [
            'check_time' => (string) $this->get('reminder.check_time'),
            'overdue_interval_days' => (int) $this->get('reminder.overdue_interval_days'),
            'enabled' => (bool) $this->get('whatsapp.enabled'),
        ];
    }

    /** @param array $data hasil SettingsGeneralRequest (key = field GENERAL) */
    public function updateGeneral(array $data, int $userId): void
    {
        foreach (self::GENERAL as $field => $key) {
            $this->set($key, $data[$field], $userId);
        }
    }

    /** @return array<string, mixed> */
    private function all(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => $this->settings->all()
                ->mapWithKeys(fn (Setting $s) => [$s->key => $s->type->cast($s->value)])
                ->all());
        } catch (QueryException) {
            return []; // tabel settings/cache belum ada (mis. schedule:run sebelum migrate)
        }
    }
}
