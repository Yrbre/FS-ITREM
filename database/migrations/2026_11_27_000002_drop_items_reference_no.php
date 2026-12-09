<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Revisi lingkup: item tanpa nomor referensi. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn('reference_no');
        });
    }

    /** Struktur kembali, data yang sudah dibuang tidak. */
    public function down(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('reference_no', 100)->nullable();
        });
    }
};
