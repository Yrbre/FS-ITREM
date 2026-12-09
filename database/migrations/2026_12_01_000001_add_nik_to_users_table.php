<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Login Bausec (plan/m14): user dicocokkan lewat NIK; akun Bausec bisa tanpa email.
return new class extends Migration
{
    public function up(): void
    {
        // SQL Server: unique biasa hanya mengizinkan satu NULL, jadi nik/email memakai filtered index.
        $sqlsrv = DB::getDriverName() === 'sqlsrv';

        Schema::table('users', function (Blueprint $table) use ($sqlsrv) {
            $nik = $table->string('nik')->nullable()->after('name');
            $sqlsrv ? $table->dropUnique(['email']) : $nik->unique();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });

        if ($sqlsrv) {
            DB::statement('CREATE UNIQUE INDEX users_nik_unique ON users (nik) WHERE nik IS NOT NULL');
            DB::statement('CREATE UNIQUE INDEX users_email_unique ON users (email) WHERE email IS NOT NULL');
        }
    }

    public function down(): void
    {
        $sqlsrv = DB::getDriverName() === 'sqlsrv';

        Schema::table('users', function (Blueprint $table) use ($sqlsrv) {
            $table->dropUnique(['nik']);
            $sqlsrv && $table->dropUnique(['email']);
        });
        Schema::table('users', function (Blueprint $table) use ($sqlsrv) {
            $table->dropColumn('nik');
            $table->string('email')->nullable(false)->change();
            $sqlsrv && $table->unique('email');
        });
    }
};
