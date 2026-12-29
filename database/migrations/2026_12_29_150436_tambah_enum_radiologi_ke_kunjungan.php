<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE reg_kunjungan MODIFY jenis_kunjungan ENUM('poli', 'lab_mandiri', 'apotek_umum', 'radiologi_mandiri') NOT NULL DEFAULT 'poli'");
        DB::statement("ALTER TABLE reg_kunjungan MODIFY status ENUM('terdaftar', 'ttv', 'menunggu', 'diperiksa', 'lab', 'radiologi', 'farmasi', 'kasir', 'selesai', 'batal') NOT NULL DEFAULT 'terdaftar'");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE reg_kunjungan MODIFY jenis_kunjungan ENUM('poli', 'lab_mandiri', 'apotek_umum') NOT NULL DEFAULT 'poli'");
        DB::statement("ALTER TABLE reg_kunjungan MODIFY status ENUM('terdaftar', 'ttv', 'menunggu', 'diperiksa', 'lab', 'farmasi', 'kasir', 'selesai', 'batal') NOT NULL DEFAULT 'terdaftar'");
    }
};
