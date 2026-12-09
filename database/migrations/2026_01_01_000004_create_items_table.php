<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->foreignId('category_id')->constrained()->noActionOnDelete(); // SQL Server tidak punya RESTRICT; NO ACTION = RESTRICT di MySQL
            $table->foreignId('vendor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('pic_id')->constrained('users');
            $table->string('reference_no', 100)->nullable();
            $table->date('start_date')->nullable();
            $table->date('expiry_date')->index();
            $table->unsignedBigInteger('cost')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamp('stopped_at')->nullable();
            $table->foreignId('stopped_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('stop_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'expiry_date']);
            $table->index('category_id');
            $table->index('pic_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('items');
    }
};
