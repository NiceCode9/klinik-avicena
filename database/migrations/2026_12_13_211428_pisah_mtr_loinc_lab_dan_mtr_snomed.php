<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pisah mtr_terminologi menjadi dua tabel sesuai CSV sumbernya:
     * mtr_loinc_lab dari smis_ss_laboratory.csv, mtr_snomed dari smis_ss_snomed.csv.
     * Data diisi lewat command satusehat:impor-terminologi setelah migrasi ini.
     * Rollback tidak memulihkan data mtr_terminologi (tabel lama dibuat kosong).
     */
    public function up(): void
    {
        Schema::create('mtr_loinc_lab', function (Blueprint $table) {
            $table->id();
            $table->string('kategori', 50);
            $table->string('nama_pemeriksaan', 150);
            $table->string('permintaan_hasil', 30);
            $table->string('spesimen', 50)->nullable();
            $table->string('tipe_hasil', 20)->nullable();
            $table->string('satuan', 50)->nullable();
            $table->string('metode_analisis', 100)->nullable();
            $table->string('code', 20)->unique();
            $table->string('display', 200);
            $table->string('component', 150)->nullable();
            $table->string('property', 20)->nullable();
            $table->string('timing', 10);
            $table->string('system', 50)->nullable();
            $table->string('scale', 10)->nullable();
            $table->string('method', 100)->nullable();
            $table->string('unit_of_measure', 50)->nullable();
            $table->string('code_of_system', 100);
            $table->string('version_first_released', 10);
            $table->string('version_last_released', 10);
            $table->timestamps();

            $table->index('code_of_system', 'idx_mtr_loinc_lab_code_of_system');
        });

        Schema::create('mtr_snomed', function (Blueprint $table) {
            $table->id();
            $table->string('concept_id', 20);
            $table->string('term', 255);
            $table->string('prop', 255)->nullable();
            $table->timestamps();

            $table->unique(['concept_id', 'term'], 'uk_mtr_snomed');
            $table->index('term', 'idx_mtr_snomed_term');
        });

        Schema::dropIfExists('mtr_terminologi');
    }

    public function down(): void
    {
        Schema::dropIfExists('mtr_snomed');
        Schema::dropIfExists('mtr_loinc_lab');

        Schema::create('mtr_terminologi', function (Blueprint $table) {
            $table->id();
            $table->enum('sistem', ['kfa', 'loinc', 'snomed', 'ucum']);
            $table->string('kode', 50);
            $table->string('display', 500);
            $table->json('metadata')->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();

            $table->unique(['sistem', 'kode'], 'uk_mtr_terminologi');
            $table->index(['sistem', 'aktif'], 'idx_mtr_terminologi_sistem_aktif');
            $table->index(['sistem', 'display'], 'idx_mtr_terminologi_display');
        });
    }
};
