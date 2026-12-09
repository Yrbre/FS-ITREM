<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->noActionOnDelete(); // SQL Server tidak punya RESTRICT; NO ACTION = RESTRICT di MySQL
            $table->unsignedTinyInteger('period_month');
            $table->unsignedSmallInteger('period_year');
            $table->string('invoice_no', 100)->index();
            $table->date('paid_at');
            $table->unsignedBigInteger('amount');
            $table->date('previous_expiry_date');
            $table->date('new_expiry_date');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['item_id', 'period_year', 'period_month']);
            $table->index(['period_year', 'period_month']);
        });

        // shortcut: SQLite tidak mendukung ALTER ADD CONSTRAINT, jadi CHECK hanya di MySQL/PG (prod); di dev dijaga validasi FormRequest M5.
        if (DB::getDriverName() !== 'sqlite') {
            DB::statement('ALTER TABLE payments ADD CONSTRAINT payments_period_month_check CHECK (period_month BETWEEN 1 AND 12)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
