<?php

namespace App\Models;

use App\Enums\ItemStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Item extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'category_id', 'vendor_id', 'department_id', 'pic_id',
        'start_date', 'expiry_date', 'status',
        'stopped_at', 'stopped_by', 'stop_reason', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'status' => ItemStatus::class,
            'start_date' => 'date:Y-m-d',
            'expiry_date' => 'date:Y-m-d',
            'stopped_at' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class)->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_id')->withTrashed();
    }

    public function stopper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'stopped_by')->withTrashed();
    }

    public function reminderSchedules(): HasMany
    {
        return $this->hasMany(ReminderSchedule::class);
    }

    public function reminderLogs(): HasMany
    {
        return $this->hasMany(ReminderLog::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /** Pembayaran periode terbaru (baris "Bayar terakhir" di pesan WhatsApp). */
    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)->ofMany(['period_year' => 'max', 'period_month' => 'max']);
    }
}
