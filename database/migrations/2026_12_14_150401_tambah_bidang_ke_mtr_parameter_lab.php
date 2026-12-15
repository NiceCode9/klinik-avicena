<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bidang/kategori per parameter, sejajar dengan mtr_pemeriksaan_lab.bidang.
     * Di sumber XLSX klinik, nama sheet adalah bidang dan setiap baris
     * (panel maupun parameter) membawa kolom Bidang yang sama.
     * Backfill dari bidang panel tempat parameter terpasang lewat pivot.
     */
    public function up(): void
    {
        Schema::table('mtr_parameter_lab', function (Blueprint $table) {
            $table->string('bidang', 50)->nullable()->after('nama_parameter');
            $table->index('bidang', 'idx_mtr_parameter_lab_bidang');
        });

        DB::table('mtr_parameter_lab as pr')
            ->join('mtr_pemeriksaan_lab_parameter as x', 'x.parameter_lab_id', '=', 'pr.id')
            ->join('mtr_pemeriksaan_lab as pl', 'pl.id', '=', 'x.pemeriksaan_lab_id')
            ->update(['pr.bidang' => DB::raw('pl.bidang')]);
    }

    public function down(): void
    {
        Schema::table('mtr_parameter_lab', function (Blueprint $table) {
            $table->dropIndex('idx_mtr_parameter_lab_bidang');
            $table->dropColumn('bidang');
        });
    }
};
