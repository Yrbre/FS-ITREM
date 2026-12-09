<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** plan/m13 §7: manual per role memakai daftar bab asli (docs/manual/manual.php) dengan isi bab palsu. */
class ManualTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    /** HTML yang dikirim ke view PDF, satu entri per render. */
    private array $rendered = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->dir = storage_path('framework/testing/manual-'.uniqid());
        File::ensureDirectoryExists("{$this->dir}/bab");
        File::copy(base_path('docs/manual/manual.php'), "{$this->dir}/manual.php");
        foreach (array_unique(array_merge(...array_values(require base_path('docs/manual/manual.php')))) as $file) {
            $stem = pathinfo($file, PATHINFO_FILENAME);
            File::put("{$this->dir}/bab/{$file}", "# Judul {$stem}\n\nIsi bab {$stem}.\n\n## Sub {$stem}\n");
        }
        config(['itrem.manual.path' => $this->dir]);

        View::composer('pdf.manual', fn ($view) => $this->rendered[] = $view->getData()['html']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function as(UserRole $role): static
    {
        return $this->actingAs(User::factory()->role($role)->create());
    }

    public function test_each_role_sees_its_own_chapters_numbered_in_order(): void
    {
        $this->as(UserRole::Admin)->get('/panduan')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Manual/Show', false)
            ->where('role', 'admin')
            ->where('roles', ['admin', 'staff', 'manager'])
            ->where('toc.0', ['id' => '1-judul-01-pengenalan', 'title' => '1. Judul 01-pengenalan', 'file' => '01-pengenalan.md'])
            ->where('can_edit', true)
            ->where('toc.6.title', '7. Judul 06a-pembayaran-admin')
            ->where('toc.17.title', 'Judul 99-lampiran-teknis') // lampiran tanpa nomor
            ->has('toc', 18)
            ->where('html', fn (string $html) => str_contains($html, '<h1 id="1-judul-01-pengenalan">1. Judul 01-pengenalan</h1>')
                && str_contains($html, 'Isi bab 01-pengenalan.') && str_contains($html, '<h2>Sub 01-pengenalan</h2>')
                && substr_count($html, '<h1') === 18)
            ->has('updated_at'));

        $this->as(UserRole::Staff)->get('/panduan')->assertInertia(fn (Assert $p) => $p
            ->where('roles', ['staff'])
            ->has('toc', 12)
            ->where('html', fn (string $html) => str_contains($html, 'Judul 05-bayar')
                && ! str_contains($html, '12-settings-umum') && ! str_contains($html, '13-settings-user')
                && ! str_contains($html, '99-lampiran-teknis') && ! str_contains($html, '06a-pembayaran-admin')));

        $this->as(UserRole::Manager)->get('/panduan')->assertInertia(fn (Assert $p) => $p
            ->where('role', 'manager')
            ->where('roles', ['manager'])
            ->where('toc.3.title', '4. Judul 04-items-lihat')
            ->where('toc.4.title', '5. Judul 06-pembayaran') // tanpa lompatan nomor
            ->where('html', fn (string $html) => ! str_contains($html, '05-bayar') && ! str_contains($html, '04-items-kelola')));
    }

    public function test_only_admin_may_open_other_roles_and_unknown_role_is_404(): void
    {
        foreach ([UserRole::Staff, UserRole::Manager] as $role) {
            $this->as($role)->get('/panduan?role=admin')->assertForbidden();
            $this->get('/panduan/pdf?role=admin')->assertForbidden();
            $this->get("/panduan?role={$role->value}")->assertOk();
        }

        $this->as(UserRole::Admin);
        foreach (UserRole::cases() as $role) {
            $this->get("/panduan?role={$role->value}")->assertInertia(fn (Assert $p) => $p->where('role', $role->value));
        }
        $this->get('/panduan?role=root')->assertNotFound();
        $this->get('/panduan/pdf?role=root')->assertNotFound();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/panduan')->assertRedirect(route('login'));
        $this->get('/panduan/pdf')->assertRedirect(route('login'));
    }

    public function test_pdf_download_contains_role_chapters(): void
    {
        $response = $this->as(UserRole::Manager)->get('/panduan/pdf')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertDownload('ITREM-Manual-Manager.pdf');

        $this->assertStringStartsWith('%PDF', file_get_contents($response->baseResponse->getFile()->getPathname()));
        $this->assertCount(1, $this->rendered);
        $this->assertStringContainsString('4. Judul 04-items-lihat', $this->rendered[0]);
        $this->assertStringNotContainsString('05-bayar', $this->rendered[0]);
        Storage::disk('local')->assertExists('manual/ITREM-Manual-Manager.pdf');
    }

    public function test_pdf_cache_is_reused_until_a_used_chapter_changes(): void
    {
        $this->as(UserRole::Admin)->get('/panduan/pdf?role=manager')->assertOk();
        $this->get('/panduan/pdf?role=staff')->assertOk();
        $this->get('/panduan/pdf?role=manager')->assertOk();
        $this->assertCount(2, $this->rendered);

        // Bab khusus Staff/Admin berubah: Staff dibuat ulang, Manager tetap dari cache.
        touch("{$this->dir}/bab/05-bayar.md", time() + 60);
        $this->get('/panduan/pdf?role=staff')->assertOk();
        $this->get('/panduan/pdf?role=manager')->assertOk();
        $this->assertCount(3, $this->rendered);

        touch("{$this->dir}/manual.php", time() + 120);
        $this->get('/panduan/pdf?role=manager')->assertOk();
        $this->assertCount(4, $this->rendered);
    }

    public function test_missing_image_does_not_break_web_or_pdf(): void
    {
        File::put("{$this->dir}/bab/01-pengenalan.md", "# Pengenalan\r\n\r\n![Dashboard](/manual/img/tidak-ada.png)\r\n"); // CRLF: file ditulis di Windows

        $this->as(UserRole::Staff)->get('/panduan')->assertInertia(fn (Assert $p) => $p
            ->where('toc.0.title', '1. Pengenalan')
            ->where('html', fn (string $html) => str_contains($html, 'src="'.asset('manual/img/tidak-ada.png').'"')));

        $this->get('/panduan/pdf')->assertOk()->assertDownload('ITREM-Manual-Staff.pdf');
        $this->assertStringContainsString('1. Pengenalan', $this->rendered[0]);
        $this->assertStringNotContainsString('tidak-ada.png', $this->rendered[0]);
    }
}
