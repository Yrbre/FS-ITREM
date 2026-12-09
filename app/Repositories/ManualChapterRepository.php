<?php

namespace App\Repositories;

use App\Models\ManualChapter;
use Illuminate\Support\Collection;

class ManualChapterRepository
{
    /**
     * Semua baris termasuk yang sudah dikembalikan ke bawaan (trashed, untuk waktu ubah terakhir), key = nama file.
     *
     * @return Collection<string, ManualChapter>
     */
    public function all(): Collection
    {
        return ManualChapter::withTrashed()->with('updater:id,name')->get()->keyBy('file');
    }

    /** Satu baris per file: baris yang pernah di-reset dipulihkan & diperbarui. */
    public function save(string $file, string $content, int $userId): ManualChapter
    {
        $chapter = ManualChapter::withTrashed()->firstOrNew(['file' => $file]);
        $chapter->fill(['content' => $content, 'updated_by' => $userId]);
        $chapter->deleted_at = null;
        $chapter->save();

        return $chapter;
    }

    public function reset(string $file): void
    {
        ManualChapter::where('file', $file)->first()?->delete();
    }
}
