<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Mail\WhatsAppDownMail;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppClient;
use App\Services\WhatsAppHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Cek koneksi WhatsApp & email peringatan (plan/m8 §5.5). */
class WhatsAppHealthTest extends TestCase
{
    use RefreshDatabase;

    private const UP = ['success' => true, 'state' => 'CONNECTED', 'message' => 'session_connected'];

    private const DOWN = ['success' => false, 'state' => null, 'message' => 'session closed'];

    /** Respons GET /session/status berikutnya; null = server mati. */
    private ?array $status = self::UP;

    /** Respons GET /session/status yang dipakai lebih dulu, satu per request, sebelum $status. */
    private array $statusQueue = [];

    /** Respons GET /session/{restart|start}: action => [body, status] atau exception yang dilempar; action tanpa entri = server mati. */
    private array $actions = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-24 09:00', 'Asia/Jakarta'));
        $this->recipients(null);
        config(['itrem.whatsapp.url' => 'https://wa.test', 'itrem.whatsapp.api_key' => 'secret', 'itrem.whatsapp.session' => 'test']);
        Mail::fake();
        Http::fake(function ($r) {
            $down = new ConnectionException('cURL error 7: Failed to connect');
            if (preg_match('#/session/(restart|start)/#', $r->url(), $m)) {
                $action = $this->actions[$m[1]] ?? $down;

                return $action instanceof \Throwable ? throw $action : Http::response(...$action);
            }

            $body = $this->statusQueue ? array_shift($this->statusQueue) : $this->status;

            return $body ? Http::response($body) : throw $down;
        });
    }

    private function restarted(string $action): bool
    {
        return Http::recorded(fn ($r) => $r->url() === "https://wa.test/session/{$action}/test")->isNotEmpty();
    }

    private function fakeStatus(?array $body): void
    {
        $this->status = $body;
    }

    private function check(): array
    {
        return app(WhatsAppHealthService::class)->check();
    }

    private function recipients(?string $value): void
    {
        config(['itrem.whatsapp.alert_emails' => $value]);
    }

    public function test_status_reports_connected_closed_and_unreachable(): void
    {
        $wa = app(WhatsAppClient::class);

        $this->fakeStatus(self::UP);
        $this->assertSame(['connected' => true, 'state' => 'CONNECTED', 'message' => 'session_connected'], $wa->status());
        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->url() === 'https://wa.test/session/status/test' && $r->header('x-api-key') === ['secret']);

        $this->fakeStatus(self::DOWN);
        $this->assertSame(['connected' => false, 'state' => null, 'message' => 'session closed'], $wa->status());

        $this->fakeStatus(null);
        $this->assertSame(['connected' => false, 'state' => null, 'message' => 'API WhatsApp tidak bisa dihubungi: koneksi ditolak / server mati'], $wa->status());
    }

    public function test_alerts_on_disconnect_then_reminds_every_six_hours(): void
    {
        $this->recipients('it@kantor.test, ops@kantor.test');
        $this->fakeStatus(self::DOWN);

        $first = $this->check();
        Mail::assertQueued(WhatsAppDownMail::class, fn ($m) => $m->hasTo('it@kantor.test') && $m->hasTo('ops@kantor.test') && $m->queue === 'default');
        $this->assertSame([false, now()->toIso8601String()], [$first['connected'], $first['since']]);

        $this->travel(355)->minutes(); // 5 jam 55 menit: belum 6 jam
        $this->check();
        Mail::assertQueuedCount(1);

        $this->travel(5)->minutes(); // tepat 6 jam
        $again = $this->check();
        Mail::assertQueuedCount(2);
        $this->assertSame($first['since'], $again['since']);
    }

    public function test_reconnect_updates_status_without_email(): void
    {
        $this->recipients('it@kantor.test');
        $this->fakeStatus(self::DOWN);
        $this->check();

        $this->travel(5)->minutes();
        $this->fakeStatus(self::UP);
        $health = $this->check();

        Mail::assertQueuedCount(1);
        $this->assertTrue($health['connected']);
        $this->assertSame([now()->toIso8601String(), null], [$health['since'], $health['alerted_at']]);
        $this->assertSame($health, app(WhatsAppHealthService::class)->current());

        $this->travel(5)->minutes(); // putus lagi = transisi baru, email baru
        $this->fakeStatus(self::DOWN);
        $this->check();
        Mail::assertQueuedCount(2);
    }

    public function test_no_recipients_is_silent_and_alerts_once_recipients_are_set(): void
    {
        $this->fakeStatus(self::DOWN);

        $this->assertNull($this->check()['alerted_at']);
        Mail::assertNothingQueued();

        $this->recipients('it@kantor.test');
        $this->check();
        Mail::assertQueuedCount(1);
    }

    public function test_mail_content_has_recovery_steps_without_api_key(): void
    {
        $html = (new WhatsAppDownMail(['state' => null, 'message' => 'session closed', 'since' => now()->toIso8601String()], 3))->render();

        $this->assertStringContainsString('https://wa.test/session/qr/test/image', $html);
        $this->assertStringContainsString('antrean: 3', $html);
        $this->assertStringContainsString(route('settings.general.edit'), $html);
        $this->assertStringNotContainsString('secret', $html);
    }

    public function test_command_runs_check_and_is_scheduled_every_five_minutes(): void
    {
        $this->fakeStatus(self::UP);

        $this->artisan('whatsapp:health')->expectsOutputToContain('CONNECTED')->assertSuccessful();
        $this->assertTrue(app(WhatsAppHealthService::class)->current()['connected']);

        Artisan::call('schedule:list');
        $this->assertMatchesRegularExpression('#\*/5 \*\s+\* \* \*\s+php artisan whatsapp:health#', Artisan::output());
    }

    public function test_settings_page_shows_health_and_env_recipients(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());

        $this->get('/settings/general')->assertInertia(fn (Assert $p) => $p
            ->where('alert_emails', [])
            ->where('health', ['connected' => null, 'state' => null, 'message' => null, 'checked_at' => null, 'since' => null])
            ->where('whatsapp_health', ['connected' => null, 'state' => null, 'since' => null])
            ->has('mail_configured'));

        $this->recipients(' it@kantor.test, ops@kantor.test ,');
        $this->get('/settings/general')->assertInertia(fn (Assert $p) => $p->where('alert_emails', ['it@kantor.test', 'ops@kantor.test']));
    }

    public function test_invalid_recipient_is_skipped_with_warning(): void
    {
        Log::spy();
        $this->recipients('it@kantor.test, bukan-email');
        $this->fakeStatus(self::DOWN);

        $this->check();

        Mail::assertQueued(WhatsAppDownMail::class, fn ($m) => $m->hasTo('it@kantor.test') && ! $m->hasTo('bukan-email'));
        Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $ctx) => str_contains($msg, 'WHATSAPP_ALERT_EMAILS') && $ctx['invalid'] === ['bukan-email']);
    }

    public function test_test_email_and_manual_health_check(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());

        $this->post('/settings/general/test-email')->assertSessionHas('error', 'Email uji gagal: WHATSAPP_ALERT_EMAILS belum diatur di .env.');
        Mail::assertNothingSent();

        $this->recipients('it@kantor.test');
        $this->app->forgetInstance('mail.manager'); // Mail::fake mengabaikan Mail::raw; pakai mailer `array` asli
        Mail::clearResolvedInstance('mail.manager');
        $this->post('/settings/general/test-email')->assertSessionHas('success');
        $sent = Mail::mailer('array')->getSymfonyTransport()->messages();
        $this->assertSame(['it@kantor.test'], array_map(fn ($a) => $a->getAddress(), $sent->first()->getOriginalMessage()->getTo()));
        Mail::fake();

        $this->fakeStatus(self::DOWN);
        $this->post('/settings/general/health')->assertSessionHas('error', 'WhatsApp tidak tersambung: session closed');
        $this->get('/settings/general')->assertInertia(fn (Assert $p) => $p
            ->where('health.connected', false)
            ->where('health.checked_at', now()->toIso8601String())
            ->where('whatsapp_health.connected', false));

        $this->fakeStatus(self::UP);
        $this->post('/settings/general/health')->assertSessionHas('success', 'WhatsApp tersambung.');
    }

    public function test_new_routes_are_admin_only_and_guest_has_no_health(): void
    {
        $this->get('/login')->assertInertia(fn (Assert $p) => $p->where('whatsapp_health', null));

        $this->actingAs(User::factory()->role(UserRole::Staff)->create());
        $this->post('/settings/general/test-email')->assertForbidden();
        $this->post('/settings/general/health')->assertForbidden();
        $this->post('/settings/general/restart-whatsapp')->assertForbidden();
        $this->assertFalse($this->restarted('restart'));
    }

    public function test_restart_then_checks_status_once(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $this->actions = ['restart' => [['success' => true, 'message' => 'Restarted successfully']]];

        $this->fakeStatus(self::UP);
        $this->post('/settings/general/restart-whatsapp')->assertSessionHas('success', 'WhatsApp di-restart dan sudah tersambung.');
        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->url() === 'https://wa.test/session/restart/test' && $r->header('x-api-key') === ['secret']);
        $this->assertFalse($this->restarted('start'));
        $this->assertTrue(app(WhatsAppHealthService::class)->current()['connected']);

        $this->fakeStatus(self::DOWN);
        $this->post('/settings/general/restart-whatsapp')->assertSessionHas('success', fn ($m) => str_starts_with($m, 'Restart dikirim. WhatsApp sedang memuat ulang'));
        $this->get('/settings/general')->assertInertia(fn (Assert $p) => $p
            ->where('health.connected', false)
            ->where('whatsapp_health.connected', false));
    }

    public function test_restart_starts_session_when_not_found_on_server(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $this->actions = [
            'restart' => [['success' => false, 'message' => 'session_not_found']],
            'start' => [['success' => true, 'message' => 'Session initiated successfully']],
        ];

        $this->post('/settings/general/restart-whatsapp')->assertSessionHas('success');
        Http::assertSent(fn ($r) => $r->url() === 'https://wa.test/session/start/test' && $r->header('x-api-key') === ['secret']);

        $this->actions['start'] = [['success' => false, 'error' => 'Session already exists'], 422];
        $this->post('/settings/general/restart-whatsapp')->assertSessionHas('error', 'Restart WhatsApp gagal: API WhatsApp gagal (HTTP 422): Session already exists');
    }

    public function test_restart_success_but_session_gone_starts_once_then_checks(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $this->actions = [
            'restart' => [['success' => true, 'message' => 'Restarted successfully']],
            'start' => [['success' => true, 'message' => 'Session initiated successfully']],
        ];
        $gone = ['success' => false, 'state' => null, 'message' => 'session_not_found'];

        $this->statusQueue = [$gone];
        $this->post('/settings/general/restart-whatsapp')->assertSessionHas('success', 'WhatsApp dimulai ulang dari login tersimpan dan sudah tersambung.');
        $urls = Http::recorded()->map(fn ($pair) => $pair[0]->url())->all();
        $this->assertSame(['https://wa.test/session/restart/test', 'https://wa.test/session/status/test', 'https://wa.test/session/start/test', 'https://wa.test/session/status/test'], $urls);

        // Masih session_not_found setelah start: tidak start lagi, hanya dilaporkan sedang memuat.
        $this->fakeStatus($gone);
        $this->post('/settings/general/restart-whatsapp')->assertSessionHas('success', fn ($m) => str_starts_with($m, 'WhatsApp dimulai ulang dari login tersimpan dan sedang memuat'));
        $this->assertCount(2, Http::recorded(fn ($r) => str_contains($r->url(), '/session/start/')));

        $this->actions['start'] = [['success' => false, 'error' => 'Failed to launch the browser process'], 422];
        $this->post('/settings/general/restart-whatsapp')->assertSessionHas('error', 'Restart WhatsApp gagal: API WhatsApp gagal (HTTP 422): Failed to launch the browser process');
    }

    public function test_restart_timeout_does_not_start_session(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        // start dibuat sukses agar tercatat di Http::recorded() seandainya terpanggil (request yang throw tidak tercatat).
        $this->actions = [
            'restart' => new ConnectionException('cURL error 28: Operation timed out after 60000 milliseconds'),
            'start' => [['success' => true, 'message' => 'Session initiated successfully']],
        ];
        $this->fakeStatus(self::DOWN);

        $this->post('/settings/general/restart-whatsapp')->assertSessionHas('error', 'Restart WhatsApp gagal: API WhatsApp tidak bisa dihubungi (https://wa.test): Operation timed out after 60000 milliseconds');
        $this->assertFalse($this->restarted('start'));
        $this->assertSame(now()->toIso8601String(), app(WhatsAppHealthService::class)->current()['checked_at']);
    }

    public function test_restart_failure_flashes_short_error_and_still_checks_status(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());

        $this->actions = ['restart' => [['success' => false, 'error' => 'Chrome crashed'], 500], 'start' => [['success' => true]]];
        $this->fakeStatus(self::DOWN);
        $this->post('/settings/general/restart-whatsapp')->assertSessionHas('error', 'Restart WhatsApp gagal: API WhatsApp gagal (HTTP 500): Chrome crashed');
        $this->assertFalse($this->restarted('start'));

        $this->actions = [];
        $this->post('/settings/general/restart-whatsapp')->assertSessionHas('error', 'Restart WhatsApp gagal: API WhatsApp tidak bisa dihubungi (https://wa.test): koneksi ditolak / server mati');

        $this->assertSame(now()->toIso8601String(), app(WhatsAppHealthService::class)->current()['checked_at']);
    }
}
