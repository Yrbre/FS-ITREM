<?php

namespace Tests\Feature;

use App\Enums\ItemStatus;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Enums\SettingType;
use App\Enums\UserRole;
use App\Jobs\SendWhatsAppReminder;
use App\Models\Item;
use App\Models\ReminderLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Settings Umum, halaman log reminder, kirim ulang, command reminders:check (plan/m4 §1.6–1.8). */
class RemindersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-24 09:00', 'Asia/Jakarta'));
        config(['itrem.whatsapp.group_id' => '120363000000001@g.us', 'itrem.whatsapp.alert_emails' => null]);
        foreach ([
            ['reminder.check_time', '09:00', SettingType::Time],
            ['reminder.overdue_interval_days', '1', SettingType::Int],
            ['whatsapp.enabled', '1', SettingType::Bool],
        ] as [$key, $value, $type]) {
            Setting::create(['key' => $key, 'value' => $value, 'type' => $type]);
        }
    }

    private function admin(): User
    {
        return User::factory()->role(UserRole::Admin)->create();
    }

    public function test_general_settings_are_admin_only(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Staff)->create());

        $this->get('/settings/general')->assertForbidden();
        $this->put('/settings/general', [])->assertForbidden();
        $this->post('/settings/general/test')->assertForbidden();
        $log = ReminderLog::factory()->create(['status' => ReminderStatus::Failed]);
        $this->post("/reminders/{$log->id}/retry")->assertForbidden();
    }

    public function test_admin_edits_general_settings_and_save_clears_cache(): void
    {
        config(['itrem.whatsapp.url' => 'https://wa.test', 'itrem.whatsapp.api_key' => 'secret', 'itrem.whatsapp.session' => 'test']);
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->get('/settings/general')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Settings/General', false)
            ->where('settings', ['check_time' => '09:00', 'overdue_interval_days' => 1, 'enabled' => true])
            ->where('whatsapp_group_id', '120363000000001@g.us')
            ->where('alert_emails', [])
            ->where('api_configured', true)
            ->missing('token'));

        $this->put('/settings/general', ['check_time' => '25:00', 'overdue_interval_days' => 31, 'enabled' => 'x'])
            ->assertSessionHasErrors(['check_time', 'overdue_interval_days', 'enabled']);

        // group_id / email_recipients dari form lama diabaikan: keduanya hanya dari .env.
        $this->put('/settings/general', ['check_time' => '07:30', 'overdue_interval_days' => 3, 'enabled' => false, 'group_id' => '120363000000002@g.us', 'email_recipients' => 'x@kantor.test'])
            ->assertRedirect('/settings/general')->assertSessionHas('success');

        $settings = app(SettingService::class);
        $this->assertSame(['07:30', 3, false], [
            $settings->get('reminder.check_time'), $settings->get('reminder.overdue_interval_days'), $settings->get('whatsapp.enabled'),
        ]);
        $this->assertFalse(Setting::whereIn('key', ['whatsapp.group_id', 'email.recipients'])->exists());
        $this->get('/settings/general')->assertInertia(fn (Assert $p) => $p->where('whatsapp_group_id', '120363000000001@g.us')->where('alert_emails', []));
        $this->assertSame($admin->id, Setting::firstWhere('key', 'whatsapp.enabled')->updated_by);
    }

    public function test_api_configured_false_without_env(): void
    {
        config(['itrem.whatsapp.url' => 'https://wa.test', 'itrem.whatsapp.session' => null]);

        $this->actingAs($this->admin())->get('/settings/general')
            ->assertInertia(fn (Assert $p) => $p->where('api_configured', false));
    }

    public function test_test_message_is_sent_synchronously_without_log(): void
    {
        config(['itrem.whatsapp.url' => 'https://wa.test', 'itrem.whatsapp.api_key' => 'secret', 'itrem.whatsapp.session' => 'test']);
        Http::fake(['*' => Http::sequence()
            ->push(['success' => true, 'message' => ['id' => ['_serialized' => 'x']]])
            ->push(['success' => false, 'error' => 'Invalid API key'], 403)]);
        $this->actingAs($this->admin());

        $this->post('/settings/general/test')->assertSessionHas('success');
        Http::assertSent(fn ($r) => $r['chatId'] === '120363000000001@g.us' && str_contains($r['content'], 'Pesan uji'));

        $this->post('/settings/general/test')->assertSessionHas('error', fn ($e) => str_contains($e, 'Invalid API key'));
        $this->assertSame(0, ReminderLog::count());
    }

    public function test_test_message_errors_when_group_id_missing_or_invalid(): void
    {
        config(['itrem.whatsapp.url' => 'https://wa.test', 'itrem.whatsapp.session' => 'test']);
        Http::fake();
        $this->actingAs($this->admin());

        foreach ([null, '628123@c.us'] as $groupId) {
            config(['itrem.whatsapp.group_id' => $groupId]);
            $this->post('/settings/general/test')->assertSessionHas('error', 'Pesan uji gagal: WHATSAPP_GROUP_ID belum diatur / format salah di .env.');
        }
        Http::assertNothingSent();
    }

    public function test_test_message_errors_when_api_not_configured(): void
    {
        config(['itrem.whatsapp.url' => null]);
        Http::fake();

        $this->actingAs($this->admin())->post('/settings/general/test')
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'WHATSAPP_API_URL'));
        Http::assertNothingSent();
    }

    public function test_reminder_log_index_is_visible_to_all_roles_with_filters(): void
    {
        $item = Item::factory()->create(['name' => 'SSL Portal']);
        ReminderLog::factory()->create(['item_id' => $item->id, 'status' => ReminderStatus::Failed, 'type' => ReminderType::Overdue, 'scheduled_for' => '2026-11-20', 'error' => 'boom']);
        ReminderLog::factory()->create(['item_id' => $item->id, 'status' => ReminderStatus::Sent, 'scheduled_for' => '2026-11-10']);

        $this->actingAs(User::factory()->role(UserRole::Manager)->create());

        $this->get('/reminders?status=failed&type=overdue&date_from=2026-11-15&date_to=2026-11-30')->assertOk()
            ->assertInertia(fn (Assert $p) => $p
                ->component('Reminders/Index', false)
                ->has('logs.data', 1)
                ->where('logs.data.0.item', ['id' => $item->id, 'name' => 'SSL Portal'])
                ->where('logs.data.0.error', 'boom')
                ->has('logs.data.0', fn (Assert $row) => $row->hasAll(['id', 'type', 'scheduled_for', 'status', 'attempts', 'error', 'sent_at', 'item']))
                ->where('filters', ['status' => 'failed', 'type' => 'overdue', 'date_from' => '2026-11-15', 'date_to' => '2026-11-30', 'sort' => ''])
                ->where('queue_stats', ['queued' => 0, 'failed' => 1]));

        $this->get('/reminders?date_to=2026-11-15')->assertInertia(fn (Assert $p) => $p->has('logs.data', 1));
    }

    public function test_admin_retries_failed_log(): void
    {
        Queue::fake();
        $log = ReminderLog::factory()->create(['status' => ReminderStatus::Failed, 'attempts' => 9, 'error' => 'timeout', 'target' => '']);
        $sent = ReminderLog::factory()->create(['status' => ReminderStatus::Sent, 'scheduled_for' => '2026-11-01']);
        $this->actingAs($this->admin());

        $this->from('/reminders')->post("/reminders/{$log->id}/retry")->assertRedirect('/reminders')->assertSessionHas('success');

        $fresh = $log->fresh();
        $this->assertSame([ReminderStatus::Queued, 0, '120363000000001@g.us', null], [$fresh->status, $fresh->attempts, $fresh->target, $fresh->error]);
        Queue::assertPushedOn('whatsapp', SendWhatsAppReminder::class, fn ($job) => $job->logId === $log->id);

        $this->post("/reminders/{$log->id}/retry")->assertSessionHas('error'); // klik kedua: tanpa job kedua
        $this->post("/reminders/{$sent->id}/retry")->assertSessionHas('error');
        Queue::assertPushed(SendWhatsAppReminder::class, 1);
    }

    public function test_command_with_date_option_queues_logs(): void
    {
        Queue::fake();
        Item::factory()->create(['expiry_date' => '2026-12-01'])->reminderSchedules()->create(['days_before' => 7]);

        $this->artisan('reminders:check', ['--date' => '2026-11-24'])
            ->expectsOutput('2026-11-24: 1 queued, 0 skipped (catch-up).')
            ->assertSuccessful();

        $this->assertSame(ReminderStatus::Queued, ReminderLog::sole()->status);
        Queue::assertPushed(SendWhatsAppReminder::class, 1);
    }

    public function test_command_date_option_drives_status_refresh(): void
    {
        Queue::fake();
        $item = Item::factory()->create(['expiry_date' => '2026-12-01']);
        $item->reminderSchedules()->create(['days_before' => 7]);

        $this->artisan('reminders:check', ['--date' => '2026-11-10'])->assertSuccessful();
        $this->assertSame(ItemStatus::Active, $item->fresh()->status); // jam asli 2026-11-24 = due_soon

        $this->artisan('reminders:check', ['--date' => '2026-12-02'])->assertSuccessful();
        $this->assertSame(ItemStatus::Overdue, $item->fresh()->status);
    }
}
