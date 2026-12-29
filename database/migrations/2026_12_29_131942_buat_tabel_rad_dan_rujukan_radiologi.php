<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Modul rad_ (Radiologi) + erm_rujukan_radiologi - 6 tabel.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erm_rujukan_radiologi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pemeriksaan_id')->constrained('erm_pemeriksaan', 'id', 'fk_erm_rujukan_rad_pem');
            $table->foreignId('dokter_id')->constrained('mtr_dokter', 'id', 'fk_erm_rujukan_rad_dokter');
            $table->text('catatan_klinis')->nullable();
            $table->enum('status', ['diminta', 'diproses', 'selesai', 'batal'])->default('diminta');
            $table->timestamps();

            $table->index(['pemeriksaan_id'], 'idx_erm_rujukan_rad_pem');
        });

        Schema::create('erm_rujukan_radiologi_detail', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rujukan_radiologi_id')->constrained('erm_rujukan_radiologi', 'id', 'fk_erm_rujukan_rad_det_rujukan')->cascadeOnDelete();
            $table->foreignId('radiologi_id')->constrained('mtr_radiologi', 'id', 'fk_erm_rujukan_rad_det_rad');
            $table->timestamps();

            $table->unique(['rujukan_radiologi_id', 'radiologi_id'], 'uk_erm_rujukan_rad_detail');
        });

        Schema::create('rad_permintaan', function (Blueprint $table) {
            $table->id();
            $table->string('no_permintaan', 30);
            $table->foreignId('kunjungan_id')->constrained('reg_kunjungan', 'id', 'fk_rad_permintaan_kunjungan');
            $table->foreignId('antrean_id')->nullable()->constrained('reg_antrean', 'id', 'fk_rad_permintaan_antrean');
            $table->enum('sumber', ['rujukan', 'mandiri']);
            $table->foreignId('rujukan_radiologi_id')->nullable()->comment('terisi jika sumber = rujukan')->constrained('erm_rujukan_radiologi', 'id', 'fk_rad_permintaan_rujukan');
            $table->foreignId('dokter_id')->nullable()->comment('dokter radiologi penanggung jawab, dipilih petugas')->constrained('mtr_dokter', 'id', 'fk_rad_permintaan_dokter');
            $table->foreignId('petugas_id')->nullable()->constrained('sys_pengguna', 'id', 'fk_rad_permintaan_petugas');
            $table->enum('status', ['menunggu', 'diproses', 'selesai', 'batal'])->default('menunggu');
            $table->boolean('dikunci')->default(false)->comment('hasil dikunci lalu tagihan dikirim ke kasir');
            $table->timestamp('dikunci_pada')->nullable();
            $table->timestamps();

            $table->unique(['no_permintaan'], 'uk_rad_permintaan_no');
            $table->index(['kunjungan_id'], 'idx_rad_permintaan_kunjungan');
        });

        Schema::create('rad_permintaan_detail', function (Blueprint $table) {
            $table->id();
            $table->foreignId('permintaan_id')->constrained('rad_permintaan', 'id', 'fk_rad_perm_det_perm')->cascadeOnDelete();
            $table->foreignId('radiologi_id')->constrained('mtr_radiologi', 'id', 'fk_rad_perm_det_rad');
            $table->decimal('tarif', 15, 2)->default(0)->comment('snapshot harga umum');
            $table->timestamps();

            $table->unique(['permintaan_id', 'radiologi_id'], 'uk_rad_permintaan_detail');
        });

        Schema::create('rad_hasil', function (Blueprint $table) {
            $table->id();
            $table->foreignId('permintaan_detail_id')->constrained('rad_permintaan_detail', 'id', 'fk_rad_hasil_detail')->cascadeOnDelete();
            $table->text('temuan')->nullable();
            $table->text('kesimpulan')->nullable();
            $table->foreignId('diinput_oleh')->nullable()->constrained('sys_pengguna', 'id', 'fk_rad_hasil_oleh');
            $table->timestamps();

            $table->unique(['permintaan_detail_id'], 'uk_rad_hasil_detail');
        });

        Schema::create('rad_lampiran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('permintaan_detail_id')->constrained('rad_permintaan_detail', 'id', 'fk_rad_lampiran_detail')->cascadeOnDelete();
            $table->string('path', 255)->comment('path pada disk privat radiologi');
            $table->string('nama_asli', 255);
            $table->string('mime', 100);
            $table->unsignedBigInteger('ukuran');
            $table->foreignId('diunggah_oleh')->nullable()->constrained('sys_pengguna', 'id', 'fk_rad_lampiran_oleh');
            $table->timestamps();

            $table->index(['permintaan_detail_id'], 'idx_rad_lampiran_detail');
        });
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();
        Schema::dropIfExists('rad_lampiran');
        Schema::dropIfExists('rad_hasil');
        Schema::dropIfExists('rad_permintaan_detail');
        Schema::dropIfExists('rad_permintaan');
        Schema::dropIfExists('erm_rujukan_radiologi_detail');
        Schema::dropIfExists('erm_rujukan_radiologi');
        Schema::enableForeignKeyConstraints();
    }
};
