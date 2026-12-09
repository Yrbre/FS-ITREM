<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Login lewat Bausec (plan/m14 §6); API Bausec selalu dipalsukan dengan Http::fake. */
class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Rahasia#1';

    /** Balasan Bausec untuk request berikutnya; satu stub karena Http::fake berulang menumpuk (stub pertama menang). */
    private Closure $reply;

    protected function setUp(): void
    {
        parent::setUp();
        config(['itrem.bausec.url' => 'https://bausec.test', 'itrem.bausec.app_name' => 'IT-REM']);
        Http::fake(['bausec.test/*' => fn (Request $request) => ($this->reply)($request)]);
    }

    private function replyStatus(int $status, mixed $body = []): void
    {
        $this->reply = fn () => Http::response($body, $status);
    }

    /** @param  list<array{0: string, 1: string}>  $roles  [app_name, role_name] */
    private function fakeBausec(array $roles = [['IT-REM', 'IT-admin']], array $user = []): void
    {
        $this->replyStatus(200, [
            'access_token' => 'token-rahasia',
            'user' => $user + [
                'nik' => 'budi', 'name' => 'Budi Santoso', 'email' => 'budi@x.test',
                'roles' => array_map(fn ($r) => ['app_name' => $r[0], 'role_name' => $r[1]], $roles),
            ],
        ]);
    }

    private function login(string $login = 'budi', string $password = self::PASSWORD)
    {
        return $this->from('/login')->post('/login', ['login' => $login, 'password' => $password]);
    }

    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login', false));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_first_login_creates_local_user_and_logout_works(): void
    {
        $this->fakeBausec([['HR-REPORT', 'Manager'], ['IT-REM', 'IT-admin']]);

        $this->login()->assertRedirect(route('dashboard'))->assertSessionMissing('warning');

        $user = User::where('nik', 'budi')->sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['Budi Santoso', 'budi@x.test', UserRole::Admin], [$user->name, $user->email, $user->role]);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://bausec.test/api/auth/login'
            && $r->data() === ['login_field' => 'budi', 'password' => self::PASSWORD]);
        $this->assertNull(session('access_token'));

        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_second_login_updates_user_without_duplicate_and_keeps_password_and_phone(): void
    {
        $existing = User::factory()->role(UserRole::Staff)->create(['email' => 'budi@x.test', 'phone' => '0812', 'nik' => 'budi']);
        $hash = $existing->password;

        $this->fakeBausec([['IT-REM', 'Manager']], ['name' => 'Budi Baru']);
        $this->login()->assertRedirect(route('dashboard'));
        $this->post('/logout');
        $this->login()->assertRedirect(route('dashboard'));

        $this->assertSame(1, User::count());
        $existing->refresh();
        $this->assertSame(['budi', 'Budi Baru', UserRole::Manager, '0812', $hash], [$existing->nik, $existing->name, $existing->role, $existing->phone, $existing->password]);
        $this->assertAuthenticatedAs($existing);
    }

    public function test_role_mapping_takes_highest_role_for_this_app(): void
    {
        foreach ([
            [[['IT-REM', 'IT-admin']], UserRole::Admin],
            [[['it-rem', ' manager ']], UserRole::Manager],
            [[['IT-REM', 'Direksi']], UserRole::Staff],
            [[['IT-REM', 'Administrator']], UserRole::Staff],
            [[['IT-REM', 'User'], ['IT-REM', 'Manager'], ['HR-REPORT', 'IT-admin']], UserRole::Manager],
        ] as $i => [$roles, $expected]) {
            $this->fakeBausec($roles, ['nik' => "u{$i}", 'email' => "u{$i}@x.test"]);
            $this->login("u{$i}")->assertRedirect(route('dashboard'));
            $this->assertSame($expected, User::where('nik', "u{$i}")->sole()->role, "kasus {$i}");
            $this->post('/logout');
        }
    }

    /** plan/m15 §3: password salah, tanpa role IT-REM, user dihapus → pesan sama; alasan asli hanya di log. */
    public function test_all_rejections_share_one_message_and_log_real_reason(): void
    {
        config(['logging.default' => 'null']);
        $reasons = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$reasons) {
            if ($e->message === 'Login Bausec gagal') {
                $reasons[] = $e->context['reason'];
            }
        });
        User::factory()->create(['nik' => 'hapus'])->delete();

        foreach ([
            ['budi', fn () => $this->replyStatus(401, ['message' => 'Unauthorized'])],
            ['budi', fn () => $this->fakeBausec([['HR-REPORT', 'IT-admin']])],
            ['hapus', fn () => $this->fakeBausec(user: ['nik' => 'hapus'])],
        ] as [$nik, $arrange]) {
            $arrange();
            $this->login($nik)->assertRedirect('/login')
                ->assertSessionHasErrors(['login' => 'NIK atau password salah.'])
                ->assertSessionHasInput('login', $nik)
                ->assertSessionMissing('_old_input.password');
            $this->assertGuest();
        }

        $this->assertSame('HTTP 401', $reasons[0]);
        $this->assertSame('tanpa role IT-REM', $reasons[1]);
        $this->assertStringContainsString('sudah dihapus', $reasons[2]);
        $this->assertSame(1, User::withTrashed()->count());
    }

    /** plan/m15 §2 temuan 3: Staff mengganti email ke email IT-admin yang belum pernah login tidak boleh mewarisi role-nya. */
    public function test_email_change_cannot_hijack_admin_first_login(): void
    {
        $staff = User::factory()->role(UserRole::Staff)->create(['nik' => '1001', 'email' => 'staff@contoh.co.id']);
        $this->actingAs($staff)->put('/profile', ['name' => $staff->name, 'email' => 'boss@contoh.co.id', 'phone' => null]);
        $this->assertSame('boss@contoh.co.id', $staff->fresh()->email);
        $this->post('/logout');

        $this->fakeBausec(user: ['nik' => '9001', 'name' => 'Boss', 'email' => 'boss@contoh.co.id']);
        $this->login('9001')->assertRedirect(route('dashboard'));

        $boss = User::where('nik', '9001')->sole();
        $this->assertAuthenticatedAs($boss);
        $this->assertFalse($boss->is($staff));
        $this->assertSame([UserRole::Admin, null], [$boss->role, $boss->email]);
        $staff->refresh();
        $this->assertSame(['1001', UserRole::Staff, 'boss@contoh.co.id'], [$staff->nik, $staff->role, $staff->email]);
    }

    public function test_bausec_down_shows_flash_error_logs_and_never_logs_password_or_token(): void
    {
        config(['logging.default' => 'null']);
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $e) use (&$logged) {
            $logged[] = $e;
        });

        foreach ([Http::failedConnection('cURL error 28: Connection timed out'), fn () => Http::response('Bad Gateway', 502)] as $reply) {
            $this->reply = $reply;

            $this->login()->assertRedirect('/login')
                ->assertSessionHas('error', 'Server login (Bausec) tidak bisa dihubungi. Coba lagi nanti.')
                ->assertSessionMissing('_old_input.password');
            $this->assertGuest();
        }

        // Login sukses & gagal juga dicatat (level info).
        $this->fakeBausec();
        $this->login();
        $this->post('/logout');
        $this->replyStatus(401);
        $this->login();

        $errors = array_filter($logged, fn ($e) => $e->level === 'error');
        $this->assertCount(2, $errors);
        $this->assertSame(['Login Bausec berhasil', 'Login Bausec gagal'], array_values(array_map(fn ($e) => $e->message, array_filter($logged, fn ($e) => $e->level === 'info'))));

        foreach ($logged as $e) {
            $text = $e->message.json_encode(array_diff_key($e->context, ['exception' => 1]));
            for ($ex = $e->context['exception'] ?? null; $ex; $ex = $ex->getPrevious()) {
                $text .= $ex->getMessage().$ex->getTraceAsString();
            }
            $this->assertStringNotContainsString(self::PASSWORD, $text);
            $this->assertStringNotContainsString('token-rahasia', $text);
        }
    }

    public function test_password_equal_to_nik_logs_in_with_warning(): void
    {
        $this->fakeBausec();

        $this->login('budi', 'budi')->assertRedirect(route('dashboard'))
            ->assertSessionHas('warning', 'Password Anda masih sama dengan NIK. Segera ganti password di Bausec.');
        $this->assertAuthenticated();
        $this->get('/')->assertInertia(fn (Assert $p) => $p->where('flash.warning', 'Password Anda masih sama dengan NIK. Segera ganti password di Bausec.'));
    }

    public function test_response_without_email_and_nik_uses_login_input(): void
    {
        $this->fakeBausec(user: ['nik' => null, 'name' => null, 'email' => null, 'full_name' => 'Budi Full']);

        $this->login('budi.s')->assertRedirect(route('dashboard'));

        $user = User::sole();
        $this->assertSame(['budi.s', 'Budi Full', null], [$user->nik, $user->name, $user->email]);
    }

    public function test_nik_from_response_wins_over_username_and_login_input(): void
    {
        $this->fakeBausec(user: ['nik' => '20231001', 'username' => 'budi.s']);
        $this->login('budi')->assertRedirect(route('dashboard'));
        $this->assertSame('20231001', User::sole()->nik);
        $this->post('/logout');

        // Respons tanpa user.nik: jatuh ke user.username (user lain, tidak dicocokkan lewat email).
        $this->fakeBausec(user: ['nik' => null, 'username' => 'budi.s']);
        $this->login('budi')->assertRedirect(route('dashboard'));
        $this->assertSame(['20231001', 'budi.s'], User::orderBy('id')->pluck('nik')->all());
    }

    public function test_empty_login_error_names_nik(): void
    {
        $this->post('/login', ['login' => '', 'password' => 'x'])->assertSessionHasErrors('login');
        $this->assertStringContainsString('NIK', session('errors')->first('login'));
    }

    public function test_bausec_email_taken_by_other_local_user_is_skipped(): void
    {
        User::factory()->create(['email' => 'budi@x.test']);
        $budi = User::factory()->create(['nik' => 'budi', 'email' => 'lama@x.test']);
        $this->fakeBausec();

        $this->login()->assertRedirect(route('dashboard'));
        $this->assertSame('lama@x.test', $budi->fresh()->email);
    }

    public function test_new_nik_with_email_taken_creates_user_without_email(): void
    {
        $other = User::factory()->role(UserRole::Staff)->create(['nik' => 'lain', 'email' => 'budi@x.test']);
        $this->fakeBausec();

        $this->login()->assertRedirect(route('dashboard'))->assertSessionHasNoErrors();

        $budi = User::where('nik', 'budi')->sole();
        $this->assertAuthenticatedAs($budi);
        $this->assertSame([UserRole::Admin, null], [$budi->role, $budi->email]);
        $this->assertSame(['lain', 'budi@x.test', UserRole::Staff], [$other->fresh()->nik, $other->fresh()->email, $other->fresh()->role]);
    }

    public function test_login_is_throttled_after_five_attempts(): void
    {
        $this->replyStatus(401);

        for ($i = 0; $i < 5; $i++) {
            $this->login('budi', 'salah');
        }

        $this->login()->assertStatus(429);
        $this->assertGuest();

        // NIK lain dari IP yang sama tidak ikut terblokir.
        $this->fakeBausec(user: ['nik' => 'sinta', 'email' => 'sinta@x.test']);
        $this->login('sinta')->assertRedirect(route('dashboard'));
    }

    public function test_removed_local_password_routes_are_gone(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());

        $this->put('/profile/password', [])->assertNotFound();
        $this->get('/settings/users/create')->assertStatus(405); // cocok dengan users/{user} (PUT/DELETE)
        $this->post('/settings/users', [])->assertStatus(405);
    }
}
