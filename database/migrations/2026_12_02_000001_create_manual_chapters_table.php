<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// plan/m17 §2: bab panduan yang diedit Admin; menggantikan file docs/manual/bab/<file>. Soft delete = kembali ke bawaan.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_chapters', function (Blueprint $table) {
            $table->id();
            $table->string('file')->unique();
            $table->longText('content');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manual_chapters');
    }
};
