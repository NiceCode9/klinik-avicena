<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->pastikanTidakAdaDuplikat('mtr_pasien', 'ihs_number');
        $this->pastikanTidakAdaDuplikat('mtr_dokter', 'ihs_practitioner_id');
        $this->pastikanTidakAdaDuplikat('mtr_nakes', 'ihs_practitioner_id');

        Schema::table('mtr_dokter', function (Blueprint $table) {
            $table->char('nik_hash', 64)->nullable()->after('nik');
            $table->unique(['nik_hash'], 'uk_mtr_dokter_nik_hash');
            $table->unique(['ihs_practitioner_id'], 'uk_mtr_dokter_ihs');
        });

        Schema::table('mtr_pasien', function (Blueprint $table) {
            $table->unique(['ihs_number'], 'uk_mtr_pasien_ihs');
        });

        Schema::table('mtr_nakes', function (Blueprint $table) {
            $table->unique(['ihs_practitioner_id'], 'uk_mtr_nakes_ihs');
        });
    }

    public function down(): void
    {
        Schema::table('mtr_nakes', function (Blueprint $table) {
            $table->dropUnique('uk_mtr_nakes_ihs');
        });

        Schema::table('mtr_pasien', function (Blueprint $table) {
            $table->dropUnique('uk_mtr_pasien_ihs');
        });

        Schema::table('mtr_dokter', function (Blueprint $table) {
            $table->dropUnique('uk_mtr_dokter_ihs');
            $table->dropUnique('uk_mtr_dokter_nik_hash');
            $table->dropColumn('nik_hash');
        });
    }

    private function pastikanTidakAdaDuplikat(string $tabel, string $kolom): void
    {
        $jumlah = DB::table($tabel)
            ->select($kolom)
            ->whereNotNull($kolom)
            ->where($kolom, '!=', '')
            ->groupBy($kolom)
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        if ($jumlah > 0) {
            throw new RuntimeException(
                "Migrasi dihentikan: {$tabel}.{$kolom} memiliki {$jumlah} nilai duplikat. Perbaiki data sebelum migrasi.",
            );
        }
    }
};
