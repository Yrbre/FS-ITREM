<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Revisi lingkup: tanpa biaya item, jumlah bayar, lokasi, dan kontak vendor. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->dropForeign(['location_id']);
        });
        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn(['location_id', 'cost']);
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('amount');
        });
        Schema::table('vendors', function (Blueprint $table) {
            $table->dropColumn(['contact_name', 'phone', 'email']);
        });
        Schema::dropIfExists('locations');
    }

    /** Struktur kembali, data yang sudah dibuang tidak (kolom dibuat nullable). */
    public function down(): void
    {
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('address')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::table('vendors', function (Blueprint $table) {
            $table->string('contact_name', 100)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('amount')->nullable();
        });
        Schema::table('items', function (Blueprint $table) {
            $table->foreignId('location_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('cost')->nullable();
        });
    }
};
