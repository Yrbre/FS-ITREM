<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Isi bab panduan hasil edit Admin (plan/m17); baris trashed = bab memakai isi file bawaan. */
class ManualChapter extends Model
{
    use SoftDeletes;

    protected $fillable = ['file', 'content', 'updated_by'];

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }
}
