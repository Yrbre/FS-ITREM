<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Payment extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'item_id', 'period_month', 'period_year', 'invoice_no', 'paid_at',
        'previous_expiry_date', 'new_expiry_date', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_month' => 'integer',
            'period_year' => 'integer',
            'paid_at' => 'date:Y-m-d',
            'previous_expiry_date' => 'date:Y-m-d',
            'new_expiry_date' => 'date:Y-m-d',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** Bukti bayar terhapus yang masih dalam masa backup (bisa dipulihkan). */
    public function trashedAttachments(): MorphMany
    {
        return $this->attachments()->onlyTrashed()
            ->where('deleted_at', '>', now()->subDays(config('itrem.invoice.retention_days')));
    }
}
