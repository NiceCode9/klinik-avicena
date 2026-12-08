<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Parameter lab menjadi katalog yang bisa dipakai banyak panel/tes.
 * Urutan parameter dipindah ke pivot per panel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mtr_pemeriksaan_lab', function (Blueprint $table) {
            $table->string('bidang', 50)->nullable()->after('nama');
            $table->index(['bidang'], 'idx_mtr_pemeriksaan_lab_bidang');
        });

        Schema::create('mtr_pemeriksaan_lab_parameter', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pemeriksaan_lab_id')
                ->constrained('mtr_pemeriksaan_lab', 'id', 'fk_mtr_pl_parameter_pemeriksaan')
                ->cascadeOnDelete();
            $table->foreignId('parameter_lab_id')
                ->constrained('mtr_parameter_lab', 'id', 'fk_mtr_pl_parameter_parameter')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->timestamps();

            $table->unique(['pemeriksaan_lab_id', 'parameter_lab_id'], 'uk_mtr_pl_parameter');
            $table->index(['parameter_lab_id'], 'idx_mtr_pl_parameter_parameter');
        });

        DB::table('mtr_parameter_lab')
            ->whereNotNull('pemeriksaan_lab_id')
            ->orderBy('id')
            ->each(function (object $parameter): void {
                DB::table('mtr_pemeriksaan_lab_parameter')->insert([
                    'pemeriksaan_lab_id' => $parameter->pemeriksaan_lab_id,
                    'parameter_lab_id' => $parameter->id,
                    'urutan' => $parameter->urutan ?? 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

        Schema::table('mtr_parameter_lab', function (Blueprint $table) {
            $table->dropForeign('fk_mtr_parameter_lab_pem');
            $table->dropIndex('idx_mtr_parameter_lab_pem');
            $table->dropColumn(['pemeriksaan_lab_id', 'urutan']);
        });
    }

    public function down(): void
    {
        Schema::table('mtr_parameter_lab', function (Blueprint $table) {
            $table->foreignId('pemeriksaan_lab_id')->nullable()->after('id')
                ->constrained('mtr_pemeriksaan_lab', 'id', 'fk_mtr_parameter_lab_pem');
            $table->unsignedSmallInteger('urutan')->default(0)->after('keterangan_rujukan');
            $table->index(['pemeriksaan_lab_id'], 'idx_mtr_parameter_lab_pem');
        });

        DB::table('mtr_pemeriksaan_lab_parameter')
            ->orderBy('pemeriksaan_lab_id')
            ->orderBy('urutan')
            ->each(function (object $link): void {
                DB::table('mtr_parameter_lab')
                    ->where('id', $link->parameter_lab_id)
                    ->whereNull('pemeriksaan_lab_id')
                    ->update([
                        'pemeriksaan_lab_id' => $link->pemeriksaan_lab_id,
                        'urutan' => $link->urutan,
                    ]);
            });

        Schema::dropIfExists('mtr_pemeriksaan_lab_parameter');

        Schema::table('mtr_pemeriksaan_lab', function (Blueprint $table) {
            $table->dropIndex('idx_mtr_pemeriksaan_lab_bidang');
            $table->dropColumn('bidang');
        });
    }
};
