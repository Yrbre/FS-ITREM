<?php

namespace App\Services;

use App\Models\Attachment;
use App\Models\Item;
use App\Models\Payment;
use App\Models\User;
use App\Repositories\AttachmentRepository;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/** Bukti bayar pembayaran (plan/m11): simpan ke disk dari config, backup (soft delete) `retention_days` hari, lalu purge. */
class AttachmentService
{
    public function __construct(private AttachmentRepository $attachments) {}

    /**
     * Simpan semua file atau tidak sama sekali: bila satu gagal, file yang sudah tersimpan dihapus lagi.
     *
     * @param  UploadedFile[]  $files
     *
     * @throws Throwable disk tidak bisa ditulis / gagal mencatat baris
     */
    public function store(Payment $payment, array $files, User $user): void
    {
        $disk = config('itrem.invoice.disk');
        $dir = $this->folder($payment);
        $stored = [];

        try {
            DB::transaction(function () use ($payment, $files, $user, $disk, $dir, &$stored) {
                foreach ($files as $file) {
                    $path = $file->storeAs($dir, Str::uuid().'.'.$file->extension(), $disk)
                        ?: throw new RuntimeException("Gagal menulis ke disk {$disk} ({$dir}).");
                    $stored[] = $path;

                    $this->attachments->create($payment, [
                        'disk' => $disk,
                        'path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                        'mime' => $file->getMimeType(),
                        'size' => $file->getSize(),
                        'uploaded_by' => $user->id,
                    ]);
                }
            });
        } catch (Throwable $e) {
            rescue(fn () => Storage::disk($disk)->delete($stored), report: false);
            throw $e;
        }
    }

    /** `inline` = dibuka di tab browser; selain itu unduh dengan nama asli. 404 bila file tidak ada di disk. */
    public function response(Attachment $attachment, bool $inline): StreamedResponse
    {
        $disk = Storage::disk($attachment->disk);
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->response($attachment->path, $attachment->original_name,
            ['Content-Type' => $attachment->mime, 'X-Content-Type-Options' => 'nosniff'], $inline ? 'inline' : 'attachment');
    }

    public function delete(Attachment $attachment): void
    {
        $this->attachments->delete($attachment);
    }

    /** @throws DomainException pembayaran sudah dihapus / masa backup lewat */
    public function restore(Attachment $attachment): void
    {
        if (! $attachment->trashed()) {
            return;
        }
        if (! $attachment->attachable) {
            throw new DomainException('Pembayarannya sudah dihapus, jadi bukti bayar ini tidak bisa dipulihkan.');
        }
        if ($attachment->deleted_at <= $this->purgeBefore()) {
            throw new DomainException('Masa backup bukti bayar ini sudah lewat.');
        }

        $this->attachments->restore($attachment);
    }

    /**
     * Hapus permanen file & baris yang lewat masa backup. File hilang → baris tetap dihapus (warning);
     * disk tidak bisa diakses → dilewati (error), dicoba lagi di jadwal berikutnya.
     *
     * @return array{purged: int, missing: int, skipped: int}
     */
    public function purge(): array
    {
        $count = ['purged' => 0, 'missing' => 0, 'skipped' => 0];
        $reachable = [];

        foreach ($this->attachments->expired($this->purgeBefore()) as $attachment) {
            try {
                $disk = Storage::disk($attachment->disk);
                // Folder jaringan putus / mount kosong terlihat sama dengan file hilang; folder `invoices` yang
                // pernah ditulisi tidak ada = disk tidak terbaca, jangan hapus barisnya.
                $reachable[$attachment->disk] ??= $disk->directoryExists('invoices');
                if (! $reachable[$attachment->disk]) {
                    throw new RuntimeException("Disk {$attachment->disk} tidak bisa diakses.");
                }

                if (! $disk->exists($attachment->path)) {
                    Log::warning("attachments:purge: file {$attachment->disk}:{$attachment->path} sudah tidak ada, baris #{$attachment->id} tetap dihapus.");
                    $count['missing']++;
                } elseif (! $disk->delete($attachment->path)) {
                    throw new RuntimeException("Gagal menghapus {$attachment->disk}:{$attachment->path}.");
                }

                $this->attachments->forceDelete($attachment);
                $count['purged']++;
            } catch (Throwable $e) {
                Log::error("attachments:purge: bukti bayar #{$attachment->id} dilewati: {$e->getMessage()}", ['exception' => $e]);
                $count['skipped']++;
            }
        }

        Log::info('attachments:purge selesai', $count);

        return $count;
    }

    /** Props bukti bayar per pembayaran; relasi `attachments.uploader` & `trashedAttachments` harus sudah di-load. */
    public function props(Payment $payment): array
    {
        $days = config('itrem.invoice.retention_days');

        return [
            'attachments_count' => $payment->attachments->count(),
            'attachments' => $payment->attachments->map(fn (Attachment $a) => [
                ...Arr::only($a->toArray(), ['id', 'original_name', 'mime', 'size', 'created_at']),
                'uploaded_by' => $a->uploader->name,
            ])->all(),
            'trashed_attachments' => $payment->trashedAttachments->map(fn (Attachment $a) => [
                ...Arr::only($a->toArray(), ['id', 'original_name', 'deleted_at']),
                'purge_at' => $a->deleted_at->copy()->addDays($days)->toJSON(),
            ])->all(),
        ];
    }

    /**
     * plan/m19: ganti nama folder `invoices/{Y}/{Bln}/{id} - {nama lama}` (semua bulan, per disk) ke nama item sekarang
     * dan perbarui `attachments.path`. Path format lama tidak disentuh. Tidak pernah throw.
     *
     * @return bool false bila ada folder yang gagal dipindah (folder & path-nya tetap lama, dicatat di log)
     */
    public function renameItemFolders(Item $item, string $oldName): bool
    {
        $old = $this->itemFolder($item->id, $oldName);
        $new = $this->itemFolder($item->id, $item->name);
        if ($old === $new) {
            return true;
        }

        $ok = true;
        try {
            $groups = $this->attachments->forItem($item)
                ->filter(fn (Attachment $a) => preg_match('#^invoices/\d{4}/[A-Za-z]{3}/'.preg_quote($old, '#').'/[^/]+$#', $a->path))
                ->groupBy(fn (Attachment $a) => $a->disk."\0".dirname($a->path));
        } catch (Throwable $e) {
            Log::warning("Rename folder bukti bayar item #{$item->id} gagal: {$e->getMessage()}", ['exception' => $e]);

            return false;
        }

        foreach ($groups as $key => $rows) {
            [$disk, $from] = explode("\0", $key);
            $to = dirname($from).'/'.$new;
            try {
                $this->moveFolder($disk, $from, $to, fn () => $this->attachments->movePaths($rows, $from, $to));
            } catch (Throwable $e) {
                Log::warning("Rename folder bukti bayar {$disk}:{$from} -> {$to} gagal: {$e->getMessage()}", ['exception' => $e]);
                $ok = false;
            }
        }

        return $ok;
    }

    /** Pindah folder (rename utuh, atau gabung per file bila tujuan sudah ada), lalu `$commit`; `$commit` gagal → file dikembalikan. */
    private function moveFolder(string $disk, string $from, string $to, callable $commit): void
    {
        $storage = Storage::disk($disk);
        $src = $storage->path($from);
        $dst = $storage->path($to);
        $merge = is_dir($dst) && mb_strtolower($from) !== mb_strtolower($to); // beda huruf besar/kecil saja = folder yang sama di Windows/CIFS
        $moved = $merge
            ? array_map(fn (string $f) => [$storage->path($f), $dst.'/'.basename($f)], $storage->files($from))
            : [[$src, $dst]];

        $done = [];
        try {
            foreach ($moved as [$a, $b]) {
                if (($merge && file_exists($b)) || ! rename($a, $b)) { // Linux menimpa file tujuan tanpa error
                    throw new RuntimeException("Gagal memindah {$a} ke {$b}.");
                }
                $done[] = [$a, $b];
            }
            $commit();
        } catch (Throwable $e) {
            foreach (array_reverse($done) as [$a, $b]) {
                rescue(fn () => rename($b, $a), report: false);
            }
            throw $e;
        }

        if ($merge) {
            @rmdir($src); // hanya terhapus bila sudah kosong
        }
    }

    /** plan/m18: `invoices/{Y}/{Bln}/{id item} - {nama item}`. */
    private function folder(Payment $payment): string
    {
        $item = $payment->item; // relasi withTrashed: item yang dihapus tetap punya folder
        $now = now();
        $month = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][$now->month];

        return "invoices/{$now->year}/{$month}/".$this->itemFolder($item->id, $item->name);
    }

    /** `{id} - {nama}` dengan nama aman untuk share Windows; hanya `{id}` bila nama bersihnya kosong. */
    private function itemFolder(int $id, string $name): string
    {
        $name = preg_replace(['#[\\\\/:*?"<>|\x00-\x1F\x7F]#u', '#\s+#u'], ['-', ' '], $name);
        $name = trim(mb_substr(trim($name, '. '), 0, 60), '. ');

        return $id.($name === '' ? '' : " - {$name}");
    }

    private function purgeBefore(): Carbon
    {
        return now()->subDays(config('itrem.invoice.retention_days'));
    }
}
