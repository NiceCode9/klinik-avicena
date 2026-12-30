<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE reg_kunjungan MODIFY jenis_kunjungan ENUM('poli', 'lab_mandiri', 'apotek_umum', 'radiologi_mandiri', 'penunjang_mandiri') NOT NULL DEFAULT 'poli'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE reg_kunjungan MODIFY jenis_kunjungan ENUM('poli', 'lab_mandiri', 'apotek_umum', 'radiologi_mandiri') NOT NULL DEFAULT 'poli'");
    }
};
