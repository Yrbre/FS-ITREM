<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reminder_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $schedule = $table->foreignId('reminder_schedule_id')->nullable()->constrained();
            // SQL Server menolak dua jalur cascade items→reminder_logs (langsung + lewat reminder_schedules);
            // aman karena jadwal hanya di-soft-delete, dan hard delete item ikut menghapus log-nya dalam statement yang sama.
            DB::getDriverName() === 'sqlsrv' ? $schedule->noActionOnDelete() : $schedule->nullOnDelete();
            $table->string('type', 20);
            $table->date('cycle_expiry_date');
            $table->date('scheduled_for')->index();
            $table->string('target', 100);
            $table->text('message');
            $table->string('status', 20)->default('queued')->index();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->string('provider_message_id')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['item_id', 'type', 'cycle_expiry_date', 'scheduled_for']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_logs');
    }
};
