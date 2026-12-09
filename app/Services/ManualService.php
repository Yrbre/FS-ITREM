<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Repositories\ManualChapterRepository;
use Barryvdh\DomPDF\Facade\Pdf;
use Dompdf\Canvas;
use Dompdf\FontMetrics;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Manual book per role (plan/m13): bab Markdown dari config `itrem.manual.path` → HTML web & PDF.
 * Bab dinomori otomatis per role; file `99-*` (lampiran) tanpa nomor. Gambar `/manual/img/x.png` dibaca dari public/.
 * Bab yang diedit Admin (plan/m17) diambil dari tabel `manual_chapters` menggantikan isi file.
 */
class ManualService
{
    private const IMG = '#<img\b[^>]*?\bsrc="/manual/img/([^"]+)"[^>]*>#';

    public function __construct(private ManualChapterRepository $chapters) {}

    /** @return array{html: string, toc: list<array{id: string, title: string, file: string}>, updated_at: string} */
    public function page(UserRole $role): array
    {
        $manual = $this->build($role);

        return ['html' => $this->webImages($manual['html']), 'toc' => $manual['toc'], 'updated_at' => $manual['updated_at']->toIso8601String()];
    }

    /** @return list<string> semua file bab dari ketiga role (whitelist edit), urut nama file */
    public function files(): array
    {
        $files = array_unique(array_merge(...array_values(require config('itrem.manual.path').'/manual.php')));
        sort($files);

        return $files;
    }

    /** Props halaman edit untuk `$file` (harus ada di files()). */
    public function editor(string $file): array
    {
        $rows = $this->chapters->all();
        $active = fn (string $f) => ($row = $rows->get($f)) && ! $row->trashed() ? $row : null;
        $row = $active($file);
        $default = $this->defaultContent($file);
        $content = $row?->content ?? $default;

        return [
            'chapters' => array_map(fn (string $f) => [
                'file' => $f,
                'title' => $this->title($active($f)?->content ?? $this->defaultContent($f), $f),
                'edited' => $active($f) !== null,
            ], $this->files()),
            'file' => $file,
            'title' => $this->title($content, $file),
            'content' => $content,
            'default_content' => $default,
            'edited' => $row !== null,
            'updated_at' => $row?->updated_at->toIso8601String(),
            'updated_by' => $row?->updater?->name,
        ];
    }

    public function save(string $file, string $content, int $userId): void
    {
        $this->chapters->save($file, $content, $userId);
    }

    /** Kembalikan ke isi file bawaan (soft delete baris DB). */
    public function reset(string $file): void
    {
        $this->chapters->reset($file);
    }

    /** HTML pratinjau editor, dirender sama seperti halaman Panduan. */
    public function preview(string $markdown): string
    {
        return $this->webImages($this->markdown($markdown));
    }

    /** Path PDF di disk `local`; dibuat ulang hanya bila bab/gambar/daftar bab lebih baru dari cache. */
    public function pdf(UserRole $role): string
    {
        $manual = $this->build($role);
        $disk = Storage::disk('local');
        $file = "manual/ITREM-Manual-{$role->label()}.pdf";

        if (! $disk->exists($file) || $manual['updated_at']->getTimestamp() > $disk->lastModified($file)) {
            $disk->put($file, $this->render($role, $manual));
        }

        return $disk->path($file);
    }

    private function render(UserRole $role, array $manual): string
    {
        // dompdf tidak memuat URL: pakai path file lokal; gambar yang tidak ada dibuang agar render tidak gagal.
        $html = preg_replace_callback(self::IMG, function ($m) {
            $path = public_path('manual/img/'.rawurldecode($m[1]));

            return is_file($path) ? str_replace('src="/manual/img/'.$m[1].'"', 'src="'.$path.'"', $m[0]) : '';
        }, $manual['html']);

        $pdf = Pdf::loadView('pdf.manual', [
            'role' => $role->label(),
            'html' => $html,
            'toc' => $manual['toc'],
            'updatedAt' => $manual['updated_at'],
        ])->setPaper('a4', 'portrait')->setOption('isFontSubsettingEnabled', true);
        $pdf->render();

        $header = "ITREM — Manual Book {$role->label()}";
        $pdf->getCanvas()->page_script(function (int $page, int $count, Canvas $canvas, FontMetrics $fonts) use ($header) {
            if ($page === 1) {
                return; // sampul tanpa header/footer
            }
            $font = $fonts->getFont('DejaVu Sans');
            $canvas->text(42, 24, $header, $font, 8, [0.4, 0.4, 0.4]);
            $canvas->text($canvas->get_width() - 110, $canvas->get_height() - 34, "Halaman {$page} / {$count}", $font, 8, [0.4, 0.4, 0.4]);
        });

        return $pdf->output();
    }

    /** @return array{html: string, toc: list<array{id: string, title: string, file: string}>, updated_at: Carbon} */
    private function build(UserRole $role): array
    {
        $base = config('itrem.manual.path');
        $files = (require "{$base}/manual.php")[$role->value];
        $mtimes = [filemtime("{$base}/manual.php"), filemtime(resource_path('views/pdf/manual.blade.php'))];
        $rows = $this->chapters->all();
        $html = '';
        $toc = [];
        $number = 0;

        foreach ($files as $file) {
            $mtimes[] = filemtime("{$base}/bab/{$file}");
            $row = $rows->get($file);
            if ($row) {
                $mtimes[] = $row->updated_at->getTimestamp(); // termasuk baris trashed: reset juga harus membuat ulang cache PDF
            }
            $markdown = $row && ! $row->trashed() ? $row->content : $this->defaultContent($file);

            // Judul = heading `#` pertama (tanpa nomor), dikeluarkan dari isi lalu ditulis ulang dengan nomor & id.
            $title = $this->title($markdown, $file);
            $markdown = preg_replace('/^#[ \t]+.+$/m', '', $markdown, 1);
            $title = str_starts_with($file, '99-') ? $title : ++$number.'. '.$title;
            $id = Str::slug($title);

            $toc[] = ['id' => $id, 'title' => $title, 'file' => $file];
            $html .= '<h1 id="'.e($id).'">'.e($title).'</h1>'."\n".$this->markdown($markdown);
        }

        preg_match_all(self::IMG, $html, $images);
        foreach ($images[1] as $image) {
            $mtimes[] = @filemtime(public_path('manual/img/'.rawurldecode($image))) ?: 0;
        }

        return ['html' => $html, 'toc' => $toc, 'updated_at' => Carbon::createFromTimestamp(max($mtimes), config('app.timezone'))];
    }

    private function defaultContent(string $file): string
    {
        return file_get_contents(config('itrem.manual.path')."/bab/{$file}");
    }

    private function title(string $markdown, string $file): string
    {
        return preg_match('/^#[ \t]+(.+?)[ \t#\r]*$/m', $markdown, $m) ? $m[1] : Str::headline(pathinfo($file, PATHINFO_FILENAME));
    }

    // Isi DB adalah input user: HTML mentah di-escape, link javascript:/data: dibuang.
    private function markdown(string $markdown): string
    {
        return Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]);
    }

    private function webImages(string $html): string
    {
        return preg_replace_callback(self::IMG, fn ($m) => str_replace('src="/manual/img/', 'src="'.asset('manual/img').'/', $m[0]), $html);
    }
}
