<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Referensi jawaban LOINC (Answer List dari file terminologi resmi)
     * dan master radiologi (cukup tabel + data harga; fokus aplikasi tetap lab).
     */
    public function up(): void
    {
        Schema::create('mtr_loinc_answer', function (Blueprint $table) {
            $table->id();
            $table->string('kode_loinc', 20);
            $table->string('kode_jawaban', 20);
            $table->string('teks_jawaban', 255);
            $table->string('nama_daftar', 255)->nullable();
            $table->string('nama_pemeriksaan', 150)->nullable();
            $table->string('permintaan_hasil', 30)->nullable();
            $table->string('tipe_hasil', 20)->nullable();
            $table->string('code_system', 100);
            $table->string('keterangan', 255)->nullable();
            $table->timestamps();

            $table->unique(['kode_loinc', 'kode_jawaban'], 'uk_mtr_loinc_answer');
            $table->index('kode_loinc', 'idx_mtr_loinc_answer_kode');
        });

        Schema::create('mtr_radiologi', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique();
            $table->string('nama', 150);
            $table->string('bidang', 50)->default('RADIOLOGI');
            $table->decimal('harga_umum', 15, 2)->default(0);
            $table->decimal('harga_bpjs', 15, 2)->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->index('bidang', 'idx_mtr_radiologi_bidang');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mtr_radiologi');
        Schema::dropIfExists('mtr_loinc_answer');
    }
};
