<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\ManualChapter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** plan/m17 §6: Admin mengedit bab panduan (DB menggantikan file), dengan isi bab palsu seperti ManualTest. */
class ManualEditTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    /** HTML yang dikirim ke view PDF, satu entri per render. */
    private array $rendered = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');

        $this->dir = storage_path('framework/testing/manual-edit-'.uniqid());
        File::ensureDirectoryExists("{$this->dir}/bab");
        File::copy(base_path('docs/manual/manual.php'), "{$this->dir}/manual.php");
        foreach (array_unique(array_merge(...array_values(require base_path('docs/manual/manual.php')))) as $file) {
            $stem = pathinfo($file, PATHINFO_FILENAME);
            File::put("{$this->dir}/bab/{$file}", "# Judul {$stem}\n\nIsi bab {$stem}.\n");
        }
        config(['itrem.manual.path' => $this->dir]);

        View::composer('pdf.manual', fn ($view) => $this->rendered[] = $view->getData()['html']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function as(UserRole $role): User
    {
        $user = User::factory()->role($role)->create();
        $this->actingAs($user);

        return $user;
    }

    public function test_admin_opens_editor_with_all_unique_chapters_sorted(): void
    {
        $this->as(UserRole::Admin);

        $this->get('/panduan/edit')->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Manual/Edit', false)
            ->has('chapters', 19) // 18 bab admin + 04-items-lihat (manager)
            ->where('chapters.0', ['file' => '01-pengenalan.md', 'title' => 'Judul 01-pengenalan', 'edited' => false])
            ->where('chapters.4.file', '04-items-lihat.md')
            ->where('file', '01-pengenalan.md')
            ->where('content', "# Judul 01-pengenalan\n\nIsi bab 01-pengenalan.\n")
            ->where('default_content', "# Judul 01-pengenalan\n\nIsi bab 01-pengenalan.\n")
            ->where('edited', false)
            ->where('updated_at', null)
            ->where('updated_by', null));

        $this->get('/panduan/edit?bab=05-bayar.md')->assertInertia(fn (Assert $p) => $p
            ->where('file', '05-bayar.md')->where('title', 'Judul 05-bayar'));

        $this->get('/panduan')->assertInertia(fn (Assert $p) => $p->where('can_edit', true)->where('toc.4.file', '05-bayar.md'));
    }

    public function test_save_replaces_file_in_page_and_pdf_and_reset_restores_it(): void
    {
        $admin = $this->as(UserRole::Admin);
        $this->get('/panduan/pdf?role=staff')->assertOk();
        $this->assertCount(1, $this->rendered);

        $this->travel(1)->minute(); // cache PDF berbasis detik: edit harus lebih baru dari file cache
        $this->put('/panduan/bab/05-bayar.md', ['content' => "# Bayar Baru\n\nIsi dari DB."])
            ->assertRedirect(route('manual.edit', ['bab' => '05-bayar.md']))
            ->assertSessionHas('success', 'Bab panduan disimpan.');

        $this->get('/panduan?role=staff')->assertInertia(fn (Assert $p) => $p
            ->where('toc.4.title', '5. Bayar Baru')
            ->where('html', fn (string $html) => str_contains($html, 'Isi dari DB.') && ! str_contains($html, 'Isi bab 05-bayar.')));
        $this->get('/panduan/edit?bab=05-bayar.md')->assertInertia(fn (Assert $p) => $p
            ->where('edited', true)
            ->where('title', 'Bayar Baru')
            ->where('content', "# Bayar Baru\n\nIsi dari DB.")
            ->where('default_content', "# Judul 05-bayar\n\nIsi bab 05-bayar.\n")
            ->where('updated_by', $admin->name)
            ->where('updated_at', fn ($v) => is_string($v))
            ->where('chapters.5', ['file' => '05-bayar.md', 'title' => 'Bayar Baru', 'edited' => true]));

        $this->get('/panduan/pdf?role=staff')->assertOk();
        $this->assertCount(2, $this->rendered);
        $this->assertStringContainsString('Isi dari DB.', $this->rendered[1]);

        $this->travel(1)->minute();
        $this->delete('/panduan/bab/05-bayar.md')
            ->assertRedirect(route('manual.edit', ['bab' => '05-bayar.md']))
            ->assertSessionHas('success', 'Bab dikembalikan ke isi bawaan.');
        $this->assertSoftDeleted('manual_chapters', ['file' => '05-bayar.md']);

        $this->get('/panduan?role=staff')->assertInertia(fn (Assert $p) => $p
            ->where('html', fn (string $html) => str_contains($html, 'Isi bab 05-bayar.') && ! str_contains($html, 'Isi dari DB.')));
        $this->get('/panduan/pdf?role=staff')->assertOk();
        $this->assertCount(3, $this->rendered);
        $this->assertStringContainsString('Isi bab 05-bayar.', $this->rendered[2]);

        // Simpan lagi memulihkan baris yang sama.
        $this->put('/panduan/bab/05-bayar.md', ['content' => '# Lagi'])->assertRedirect();
        $this->assertSame(1, ManualChapter::withTrashed()->count());
        $this->assertNotSoftDeleted('manual_chapters', ['file' => '05-bayar.md', 'content' => '# Lagi']);
    }

    public function test_raw_html_and_unsafe_links_are_escaped(): void
    {
        $this->as(UserRole::Admin);
        $evil = "# Judul\n\n<script>alert(1)</script>\n\n[klik](javascript:alert(1))";
        $this->put('/panduan/bab/01-pengenalan.md', ['content' => $evil])->assertRedirect();

        $this->get('/panduan')->assertInertia(fn (Assert $p) => $p->where('html', fn (string $html) => ! str_contains($html, '<script>')
            && str_contains($html, '&lt;script&gt;') && ! str_contains($html, 'javascript:')));

        $html = $this->postJson('/panduan/preview', ['content' => $evil])->assertOk()->json('html');
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('javascript:', $html);
    }

    public function test_preview_renders_markdown_like_the_page(): void
    {
        $this->as(UserRole::Admin);

        $this->postJson('/panduan/preview', ['content' => "## Sub\n\n![x](/manual/img/a.png)"])->assertOk()
            ->assertJson(fn ($json) => $json->where('html', fn (string $html) => str_contains($html, '<h2>Sub</h2>')
                && str_contains($html, 'src="'.asset('manual/img/a.png').'"')));
        $this->postJson('/panduan/preview', ['content' => ''])->assertOk()->assertJsonPath('html', '');
        $this->postJson('/panduan/preview', ['content' => str_repeat('a', 100001)])->assertUnprocessable();
    }

    public function test_save_validates_content(): void
    {
        $this->as(UserRole::Admin);

        $this->put('/panduan/bab/05-bayar.md', ['content' => ''])->assertSessionHasErrors('content');
        $this->put('/panduan/bab/05-bayar.md', ['content' => str_repeat('a', 100001)])->assertSessionHasErrors('content');
        $this->assertSame(0, ManualChapter::withTrashed()->count());
    }

    public function test_unknown_file_is_404(): void
    {
        $this->as(UserRole::Admin);

        foreach (['x.md', '..%2F..%2F.env', '../../.env'] as $file) {
            $this->get('/panduan/edit?bab='.$file)->assertNotFound();
            $this->put("/panduan/bab/{$file}", ['content' => 'x'])->assertNotFound();
            $this->delete("/panduan/bab/{$file}")->assertNotFound();
        }
        $this->assertSame(0, ManualChapter::withTrashed()->count());
    }

    public function test_staff_and_manager_are_forbidden(): void
    {
        foreach ([UserRole::Staff, UserRole::Manager] as $role) {
            $this->as($role);
            $this->get('/panduan')->assertInertia(fn (Assert $p) => $p->where('can_edit', false));
            $this->get('/panduan/edit')->assertForbidden();
            $this->put('/panduan/bab/05-bayar.md', ['content' => 'x'])->assertForbidden();
            $this->delete('/panduan/bab/05-bayar.md')->assertForbidden();
            $this->postJson('/panduan/preview', ['content' => 'x'])->assertForbidden();
        }
        $this->assertSame(0, ManualChapter::withTrashed()->count());
    }
}
