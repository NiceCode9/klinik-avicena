<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE bil_tagihan MODIFY jenis ENUM('farmasi', 'lab', 'radiologi') NOT NULL DEFAULT 'farmasi'");
        DB::statement("ALTER TABLE bil_tagihan_detail MODIFY komponen ENUM('konsultasi', 'tindakan', 'lab', 'obat', 'jasa_racik', 'embalase', 'uang_kopi', 'simpanan', 'radiologi', 'lainnya') NOT NULL");
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE bil_tagihan MODIFY jenis ENUM('farmasi', 'lab') NOT NULL DEFAULT 'farmasi'");
        DB::statement("ALTER TABLE bil_tagihan_detail MODIFY komponen ENUM('konsultasi', 'tindakan', 'lab', 'obat', 'jasa_racik', 'embalase', 'uang_kopi', 'simpanan', 'lainnya') NOT NULL");
    }
};
