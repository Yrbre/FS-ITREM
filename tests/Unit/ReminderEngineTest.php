<?php

namespace Tests\Unit;

use App\Enums\ItemStatus;
use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use App\Enums\SettingType;
use App\Jobs\SendWhatsAppReminder;
use App\Models\Category;
use App\Models\Item;
use App\Models\Payment;
use App\Models\ReminderLog;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vendor;
use App\Services\ReminderCheckService;
use App\Services\ReminderLogService;
use App\Services\ReminderMessageService;
use App\Services\WhatsApp\WhatsAppClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Promise\Create;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

/** Tabel tes plan/m4 §1.8: ReminderCheckService, job SendWhatsAppReminder (ReminderLogService::send), format pesan. */
class ReminderEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-24 09:00', 'Asia/Jakarta'));
        config(['itrem.whatsapp.url' => 'https://wa.test/', 'itrem.whatsapp.api_key' => 'secret', 'itrem.whatsapp.session' => 'test', 'itrem.whatsapp.group_id' => '120363000000001@g.us']);
    }

    /** Item expired 2026-12-01 (H-7 = 2026-11-24). */
    private function item(array $days = [30, 7, 1], array $attributes = []): Item
    {
        $item = Item::factory()->create(['expiry_date' => '2026-12-01', ...$attributes]);
        foreach ($days as $d) {
            $item->reminderSchedules()->create(['days_before' => $d]);
        }

        return $item;
    }

    private function check(string $date = '2026-11-24'): array
    {
        return app(ReminderCheckService::class)->run(Carbon::parse($date));
    }

    private function setInterval(int $days): void
    {
        Setting::create(['key' => 'reminder.overdue_interval_days', 'value' => (string) $days, 'type' => SettingType::Int]);
    }

    private function queuedLog(array $attributes = []): ReminderLog
    {
        $item = $this->item([7]);

        return ReminderLog::factory()->create([
            'item_id' => $item->id, 'type' => ReminderType::Scheduled,
            'cycle_expiry_date' => '2026-12-01', 'scheduled_for' => '2026-11-24',
            'target' => '120363000000001@g.us', 'message' => 'halo', ...$attributes,
        ]);
    }

    public function test_h7_today_creates_one_queued_log_and_job(): void
    {
        Queue::fake();
        $item = $this->item();

        $this->assertSame(['queued' => 1, 'skipped' => 1], $this->check()); // H-30 tertinggal → cancelled

        $log = ReminderLog::where('status', ReminderStatus::Queued)->sole();
        $this->assertSame([$item->id, 'scheduled', '2026-11-24', '120363000000001@g.us'], [$log->item_id, $log->type->value, $log->scheduled_for->toDateString(), $log->target]);
        $this->assertStringContainsString('H-7', $log->message);
        Queue::assertPushedOn('whatsapp', SendWhatsAppReminder::class, fn ($job) => $job->logId === $log->id);
        Queue::assertPushed(SendWhatsAppReminder::class, 1);
        $this->assertSame(ItemStatus::DueSoon, $item->fresh()->status);
    }

    public function test_running_twice_same_day_keeps_one_log_and_one_job(): void
    {
        Queue::fake();
        $this->item([7]);

        $this->check();
        $this->assertSame(['queued' => 0, 'skipped' => 0], $this->check());

        $this->assertSame(1, ReminderLog::count());
        Queue::assertPushed(SendWhatsAppReminder::class, 1);
    }

    public function test_catch_up_sends_only_nearest_schedule(): void
    {
        Queue::fake();
        $this->item([30, 7]);

        $this->check('2026-11-26'); // server mati sejak sebelum H-30, H-7 (24 Nov) juga lewat

        $logs = ReminderLog::orderBy('scheduled_for')->get(['scheduled_for', 'status', 'error'])
            ->map(fn ($l) => [$l->scheduled_for->toDateString(), $l->status, $l->error])->all();
        $this->assertSame([
            ['2026-11-01', ReminderStatus::Cancelled, 'dilewati: catch-up'],
            ['2026-11-24', ReminderStatus::Queued, null],
        ], $logs);
        Queue::assertPushed(SendWhatsAppReminder::class, 1);
    }

    public function test_overdue_interval_one_logs_today(): void
    {
        Queue::fake();
        $this->setInterval(1);
        $this->item([7], ['expiry_date' => '2026-11-21']);

        $this->assertSame(['queued' => 1, 'skipped' => 0], $this->check());

        $log = ReminderLog::sole();
        $this->assertSame([ReminderType::Overdue, '2026-11-24', null], [$log->type, $log->scheduled_for->toDateString(), $log->reminder_schedule_id]);
        $this->assertStringStartsWith('*OVERDUE ITREM* — lewat 3 hari', $log->message);
    }

    public function test_overdue_interval_two_after_three_days_logs_nothing(): void
    {
        Queue::fake();
        $this->setInterval(2);
        $this->item([7], ['expiry_date' => '2026-11-21']);

        $this->check();

        $this->assertSame(0, ReminderLog::count());
        Queue::assertNothingPushed();
    }

    public function test_stopped_and_deleted_items_are_skipped(): void
    {
        Queue::fake();
        $this->item([7], ['status' => ItemStatus::Stopped]);
        $this->item([7])->delete();

        $this->check();

        $this->assertSame(0, ReminderLog::count());
        Queue::assertNothingPushed();
    }

    public function test_job_cancels_when_item_renewed_without_calling_api(): void
    {
        Http::fake();
        $log = $this->queuedLog();
        $log->item->update(['expiry_date' => '2027-12-01']);

        SendWhatsAppReminder::dispatch($log->id);

        $this->assertSame(ReminderStatus::Cancelled, $log->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_job_api_500_throws_and_records_attempt(): void
    {
        Http::fake(['*' => Http::response('server down', 500)]);
        $log = $this->queuedLog();

        try {
            (new SendWhatsAppReminder($log->id))->handle(app(ReminderLogService::class));
            $this->fail('Exception diharapkan');
        } catch (RuntimeException) {
        }

        $log->refresh();
        $this->assertSame([ReminderStatus::Queued, 1], [$log->status, $log->attempts]);
        $this->assertStringContainsString('500', $log->error);
    }

    public function test_job_success_marks_sent(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'message' => ['id' => ['_serialized' => 'true_grp_wamid-1']]])]);
        $log = $this->queuedLog();

        SendWhatsAppReminder::dispatch($log->id);

        $log->refresh();
        $this->assertSame([ReminderStatus::Sent, 'true_grp_wamid-1', 1], [$log->status, $log->provider_message_id, $log->attempts]);
        $this->assertNotNull($log->sent_at);
        Http::assertSent(fn ($request) => $request->url() === 'https://wa.test/client/sendMessage/test'
            && $request->hasHeader('x-api-key', 'secret')
            && $request->data() === ['chatId' => '120363000000001@g.us', 'contentType' => 'string', 'content' => 'halo']);
    }

    public function test_client_omits_api_key_header_when_empty(): void
    {
        config(['itrem.whatsapp.api_key' => null]);
        Http::fake(['*' => Http::response(['success' => true, 'message' => []])]);

        $this->assertSame('', app(WhatsAppClient::class)->sendToGroup('120363000000001@g.us', 'halo'));
        Http::assertSent(fn ($request) => ! $request->hasHeader('x-api-key'));
    }

    /** 403 API key salah, 200 tapi `success:false` (mis. session belum siap), server mati: semua jadi exception berisi sebab. */
    public function test_client_failures_throw_with_reason(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['success' => false, 'error' => 'Invalid API key'], 403)
            ->push(['success' => false, 'error' => 'session_not_connected'])
            ->pushFailedConnection()
            ->pushFailedConnection('cURL error 35: SSL connect error (see https://curl.haxx.se/libcurl/c/libcurl-errors.html) for https://wa.test/client')]);

        foreach (['Invalid API key', 'session_not_connected', 'tidak bisa dihubungi (https://wa.test): host tidak ditemukan', 'tidak bisa dihubungi (https://wa.test): SSL connect error'] as $expected) {
            try {
                app(WhatsAppClient::class)->sendToGroup('120363000000001@g.us', 'halo');
                $this->fail("Exception diharapkan: {$expected}");
            } catch (RuntimeException $e) {
                $this->assertStringEndsWith($expected, $e->getMessage());
            }
        }
    }

    /** Gagal cURL dari Guzzle; `$error` = pesan libcurl (handler context `error`). */
    private function curlFailure(int $errno, string $error): \Closure
    {
        return fn ($request) => Create::rejectionFor(new ConnectException(
            "cURL error {$errno}: {$error}", $request->toPsrRequest(), null, ['errno' => $errno, 'error' => $error],
        ));
    }

    public function test_response_timeout_marks_failed_without_retry(): void
    {
        Http::fake(['*' => $this->curlFailure(28, 'Operation timed out after 45002 milliseconds with 0 bytes received')]);
        $log = $this->queuedLog();

        $job = (new SendWhatsAppReminder($log->id))->withFakeQueueInteractions();
        $job->handle(app(ReminderLogService::class));

        $job->assertNotFailed()->assertNotReleased();
        $log->refresh();
        $this->assertSame([ReminderStatus::Failed, 1], [$log->status, $log->attempts]);
        $this->assertSame('Timeout menunggu respons API WhatsApp (45 detik) — pesan mungkin sudah terkirim. Cek grup sebelum Kirim ulang.', $log->error);
    }

    /** Tidak bisa konek (DNS, ditolak, connect timeout): pesan belum terkirim, job dilempar ulang agar di-retry. */
    #[TestWith([7, 'Failed to connect to wa.test port 443: Connection refused', 'koneksi ditolak / server mati'])]
    #[TestWith([28, 'Connection timed out after 5001 milliseconds', 'waktu koneksi habis'])]
    public function test_connect_failure_is_retried(int $errno, string $error, string $cause): void
    {
        Http::fake(['*' => $this->curlFailure($errno, $error)]);
        $log = $this->queuedLog();

        try {
            app(ReminderLogService::class)->send($log->id);
            $this->fail('Exception diharapkan');
        } catch (RuntimeException $e) {
            $this->assertSame("API WhatsApp tidak bisa dihubungi (https://wa.test): {$cause}", $e->getMessage());
            $this->assertStringNotContainsString('secret', $e->getMessage());
        }
        $this->assertSame([ReminderStatus::Queued, $e->getMessage()], [$log->fresh()->status, $log->fresh()->error]);
    }

    public function test_job_with_empty_group_id_errors_without_calling_api(): void
    {
        Http::fake();
        config(['itrem.whatsapp.group_id' => null]);
        Queue::fake();
        $this->item([7]);
        $this->check();
        $log = ReminderLog::where('status', ReminderStatus::Queued)->sole();

        try {
            app(ReminderLogService::class)->send($log->id);
            $this->fail('Exception diharapkan');
        } catch (RuntimeException $e) {
            $this->assertSame('WHATSAPP_GROUP_ID belum diatur / format salah di .env.', $e->getMessage());
        }
        $this->assertSame('WHATSAPP_GROUP_ID belum diatur / format salah di .env.', $log->fresh()->error);
        Http::assertNothingSent();
    }

    public function test_success_after_failure_clears_error(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'message' => []])]);
        $log = $this->queuedLog(['attempts' => 1, 'error' => 'API WhatsApp tidak bisa dihubungi']);

        SendWhatsAppReminder::dispatch($log->id);

        $this->assertSame([ReminderStatus::Sent, null, 2], [$log->fresh()->status, $log->fresh()->error, $log->fresh()->attempts]);
    }

    public function test_client_timeouts_follow_config(): void
    {
        config(['itrem.whatsapp.timeout' => 30]);
        $seen = null;
        Http::fake(function ($request, $options) use (&$seen) {
            $seen = [$options['connect_timeout'], $options['timeout']];

            return Http::response(['success' => true, 'message' => []]);
        });

        app(WhatsAppClient::class)->sendToGroup('120363000000001@g.us', 'halo');

        $this->assertSame([5, 30], $seen);
    }

    public function test_job_released_when_whatsapp_disabled(): void
    {
        Http::fake();
        Setting::create(['key' => 'whatsapp.enabled', 'value' => '0', 'type' => SettingType::Bool]);
        $log = $this->queuedLog();

        $job = (new SendWhatsAppReminder($log->id))->withFakeQueueInteractions();
        $job->handle(app(ReminderLogService::class));

        $job->assertReleased(600);
        $this->assertSame([ReminderStatus::Queued, 0], [$log->fresh()->status, $log->fresh()->attempts]);
        Http::assertNothingSent();
    }

    public function test_failed_marks_log_failed(): void
    {
        $log = $this->queuedLog();

        (new SendWhatsAppReminder($log->id))->failed(new RuntimeException('timeout 24 jam'));

        $this->assertSame([ReminderStatus::Failed, 'timeout 24 jam'], [$log->fresh()->status, $log->fresh()->error]);
    }

    /** Contoh PRD F4.4. */
    public function test_message_format_matches_prd(): void
    {
        $item = Item::factory()->create([
            'name' => 'SSL Wildcard *.company.co.id',
            'category_id' => Category::factory()->create(['name' => 'SSL Certificate'])->id,
            'vendor_id' => Vendor::factory()->create(['name' => 'Sectigo'])->id,
            'pic_id' => User::factory()->create(['name' => 'Bariq Fajar'])->id,
            'expiry_date' => '2026-12-01',
            'status' => ItemStatus::DueSoon,
        ]);
        Payment::factory()->create(['item_id' => $item->id, 'period_year' => 2025, 'period_month' => 11, 'invoice_no' => 'INV-2025-11-0001']);
        Payment::factory()->create(['item_id' => $item->id, 'period_year' => 2025, 'period_month' => 12, 'invoice_no' => 'INV-2025-12-0008']);
        Payment::factory()->create(['item_id' => $item->id, 'period_year' => 2026, 'period_month' => 1, 'invoice_no' => 'INV-HAPUS'])->delete();
        $service = app(ReminderMessageService::class);
        $link = route('items.show', $item);

        $this->assertSame(<<<TXT
            *REMINDER ITREM* — H-7

            *SSL Wildcard *.company.co.id*
            Kategori : SSL Certificate
            Vendor   : Sectigo
            Expired  : Selasa, 1 Des 2026 (7 hari lagi)
            PIC      : Bariq Fajar
            Status   : Due Soon
            Bayar terakhir : Des 2025 · INV-2025-12-0008

            Detail: {$link}
            TXT, $service->build($item, ReminderType::Scheduled, Carbon::parse('2026-11-24')));

        // Overdue, tanpa vendor/pembayaran: baris kosong dihilangkan.
        $item->update(['vendor_id' => null, 'status' => ItemStatus::Overdue]);
        $item->payments()->forceDelete();
        $this->assertSame(<<<TXT
            *OVERDUE ITREM* — lewat 3 hari

            *SSL Wildcard *.company.co.id*
            Kategori : SSL Certificate
            Expired  : Selasa, 1 Des 2026 (lewat 3 hari)
            PIC      : Bariq Fajar
            Status   : Overdue

            Detail: {$link}
            TXT, $service->build($item->fresh(), ReminderType::Overdue, Carbon::parse('2026-12-04')));
    }

    /** Jalankan job lewat middleware-nya (RateLimiter sungguhan, cache array). */
    private function runLimited(int $logId): SendWhatsAppReminder
    {
        $job = (new SendWhatsAppReminder($logId))->withFakeQueueInteractions();
        $job->middleware()[0]->handle($job, fn ($j) => $j->handle(app(ReminderLogService::class)));

        return $job;
    }

    /** plan/m9: 1 izin per jendela ceil(60/N) detik; nilai tidak valid tetap aman (1..60 per menit). */
    #[TestWith([5, 12])]
    #[TestWith([0, 60])]
    #[TestWith([-3, 60])]
    #[TestWith([7, 9])]
    #[TestWith([60, 1])]
    #[TestWith([500, 1])]
    public function test_whatsapp_limiter_spreads_per_minute(int $perMinute, int $window): void
    {
        config(['itrem.whatsapp.per_minute' => $perMinute]);

        $limit = RateLimiter::limiter('whatsapp')(new SendWhatsAppReminder(1));

        $this->assertSame([1, $window], [$limit->maxAttempts, $limit->decaySeconds]);
    }

    public function test_second_job_waits_for_next_window_without_calling_api(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'message' => []])]);
        [$first, $second] = [$this->queuedLog(), $this->queuedLog()];

        $this->runLimited($first->id)->assertNotReleased();
        Carbon::setTestNow(now()->addSeconds(5));
        $this->runLimited($second->id)->assertReleased(7);

        Http::assertSentCount(1);
        $this->assertSame(ReminderStatus::Queued, $second->fresh()->status);

        Carbon::setTestNow(now()->addSeconds(7));
        $this->runLimited($second->id)->assertNotReleased();

        Http::assertSentCount(2);
        $this->assertSame(ReminderStatus::Sent, $second->fresh()->status);
    }

    public function test_send_test_ignores_whatsapp_limiter(): void
    {
        Http::fake(['*' => Http::response(['success' => true, 'message' => []])]);
        $this->runLimited($this->queuedLog()->id);

        app(ReminderLogService::class)->sendTest();
        app(ReminderLogService::class)->sendTest();

        Http::assertSentCount(3);
    }
}
