<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Kode panel hasil generate importer (kodeBaru, potong 30) melebihi
     * VARCHAR(20) untuk nama panjang, mis. IGM SALMONELLA (Tubex TF)
     * menjadi IGM-SALMONELLA-TUBEX-TF (23 karakter) sehingga impor
     * lab:impor-master gagal "Data too long for column 'kode'".
     * Kolom diperpanjang ke 30, sejajar radiologi dan obat.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE mtr_pemeriksaan_lab MODIFY kode VARCHAR(30) NOT NULL');
    }

    /**
     * Rollback menyempitkan kembali ke 20; gagal bila ada kode > 20.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE mtr_pemeriksaan_lab MODIFY kode VARCHAR(20) NOT NULL');
    }
};
