<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SATUSEHAT: ketergantungan satu baris sinkronisasi bisa lebih dari satu induk.
 * Contoh: Encounter finished menunggu semua Condition; Composition menunggu
 * Encounter + Observation + ServiceRequest + Specimen.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sts_sinkronisasi_dependen', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sinkronisasi_id')
                ->constrained('sts_sinkronisasi', 'id', 'fk_sts_dependen_sinkronisasi')
                ->cascadeOnDelete();
            $table->foreignId('bergantung_pada_id')
                ->constrained('sts_sinkronisasi', 'id', 'fk_sts_dependen_induk')
                ->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['sinkronisasi_id', 'bergantung_pada_id'], 'uk_sts_dependen');
        });

        // Pindahkan induk tunggal yang sudah ada (jika ada) ke tabel dependensi.
        DB::table('sts_sinkronisasi')
            ->whereNotNull('bergantung_pada_id')
            ->orderBy('id')
            ->each(function (object $baris): void {
                DB::table('sts_sinkronisasi_dependen')->insert([
                    'sinkronisasi_id' => $baris->id,
                    'bergantung_pada_id' => $baris->bergantung_pada_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

        Schema::table('sts_sinkronisasi', function (Blueprint $table) {
            $table->dropForeign('fk_sts_sinkronisasi_induk');
            $table->dropColumn('bergantung_pada_id');
        });
    }

    public function down(): void
    {
        Schema::table('sts_sinkronisasi', function (Blueprint $table) {
            $table->foreignId('bergantung_pada_id')->nullable()->after('status')
                ->comment('baris sinkronisasi induk yang harus berhasil dulu')
                ->constrained('sts_sinkronisasi', 'id', 'fk_sts_sinkronisasi_induk');
        });

        DB::table('sts_sinkronisasi_dependen')
            ->orderBy('id')
            ->each(function (object $baris): void {
                DB::table('sts_sinkronisasi')
                    ->where('id', $baris->sinkronisasi_id)
                    ->whereNull('bergantung_pada_id')
                    ->update(['bergantung_pada_id' => $baris->bergantung_pada_id]);
            });

        Schema::dropIfExists('sts_sinkronisasi_dependen');
    }
};
