<?php

namespace App\Models;

use App\Enums\ReminderStatus;
use App\Enums\ReminderType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReminderLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'item_id', 'reminder_schedule_id', 'type', 'cycle_expiry_date', 'scheduled_for',
        'target', 'message', 'status', 'attempts', 'error', 'provider_message_id', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => ReminderType::class,
            'status' => ReminderStatus::class,
            'cycle_expiry_date' => 'date:Y-m-d',
            'scheduled_for' => 'date:Y-m-d',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    // Tanpa withTrashed: item terhapus = null, dipakai ReminderLogService::send untuk membatalkan log (ERD 3.3).
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function reminderSchedule(): BelongsTo
    {
        return $this->belongsTo(ReminderSchedule::class)->withTrashed();
    }
}
