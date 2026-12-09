<?php

namespace Tests\Unit;

use App\Enums\SettingType;
use App\Models\Setting;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SettingServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): SettingService
    {
        return app(SettingService::class);
    }

    public function test_falls_back_to_config_when_row_missing(): void
    {
        $this->assertSame('09:00', $this->service()->get('reminder.check_time'));
        $this->assertSame(1, $this->service()->get('reminder.overdue_interval_days'));
        $this->assertTrue($this->service()->get('whatsapp.enabled'));
        $this->assertSame('x', $this->service()->get('unknown.key', 'x'));
    }

    public function test_casts_value_by_type(): void
    {
        Setting::create(['key' => 'reminder.overdue_interval_days', 'value' => '3', 'type' => SettingType::Int]);
        Setting::create(['key' => 'whatsapp.enabled', 'value' => '0', 'type' => SettingType::Bool]);
        Setting::create(['key' => 'reminder.check_time', 'value' => '07:30', 'type' => SettingType::Time]);

        $this->assertSame(3, $this->service()->get('reminder.overdue_interval_days'));
        $this->assertFalse($this->service()->get('whatsapp.enabled'));
        $this->assertSame('07:30', $this->service()->get('reminder.check_time'));
    }

    public function test_set_persists_and_clears_cache(): void
    {
        Setting::create(['key' => 'whatsapp.enabled', 'value' => '1', 'type' => SettingType::Bool]);
        $this->assertTrue($this->service()->get('whatsapp.enabled')); // isi cache

        $this->service()->set('whatsapp.enabled', false);

        $this->assertFalse($this->service()->get('whatsapp.enabled'));
        $this->assertSame('0', Setting::firstWhere('key', 'whatsapp.enabled')->value);
    }

    public function test_does_not_fail_when_table_missing(): void
    {
        Schema::drop('settings');

        $this->assertSame('09:00', $this->service()->get('reminder.check_time'));
    }
}
