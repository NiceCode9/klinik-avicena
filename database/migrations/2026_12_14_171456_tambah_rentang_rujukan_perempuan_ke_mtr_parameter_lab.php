<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rentang rujukan perempuan terpisah dari laki-laki.
     * Kolom nilai_rujukan_min/max yang ada diperlakukan sebagai rentang laki-laki.
     * Diisi dari kolom Normal Perempuan pada XLSX klinik saat impor master lab;
     * bila kosong, penentuan penanda kembali memakai rentang laki-laki.
     */
    public function up(): void
    {
        Schema::table('mtr_parameter_lab', function (Blueprint $table) {
            $table->decimal('nilai_rujukan_min_perempuan', 12, 3)->nullable()->after('nilai_rujukan_max');
            $table->decimal('nilai_rujukan_max_perempuan', 12, 3)->nullable()->after('nilai_rujukan_min_perempuan');
        });
    }

    public function down(): void
    {
        Schema::table('mtr_parameter_lab', function (Blueprint $table) {
            $table->dropColumn(['nilai_rujukan_min_perempuan', 'nilai_rujukan_max_perempuan']);
        });
    }
};
