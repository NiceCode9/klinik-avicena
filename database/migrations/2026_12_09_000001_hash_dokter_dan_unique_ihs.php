<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
};
