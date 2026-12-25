<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('apt_penerimaan', function (Blueprint $table) {
            $table->date('tanggal_jatuh_tempo')->nullable();
            $table->string('no_po_sp', 50)->nullable();
            $table->enum('status', ['aktif', 'batal'])->default('aktif');
            $table->string('alasan_batal', 255)->nullable();
            $table->dateTime('dibatalkan_pada')->nullable();
            $table->foreignId('dibatalkan_oleh')
                ->nullable()
                ->constrained('sys_pengguna', 'id', 'fk_apt_penerimaan_dibatalkan_oleh');
            $table->decimal('diskon_faktur_rupiah', 15, 2)->default(0);
            $table->decimal('materai', 15, 2)->default(0);
            $table->decimal('koreksi', 15, 2)->default(0);
            $table->decimal('ppn_nominal', 15, 2)->default(0);
        });

        // Unique lama menopang FK supplier_id; buat index pengganti dulu sebelum dihapus.
        Schema::table('apt_penerimaan', function (Blueprint $table) {
            $table->index(['supplier_id'], 'idx_apt_penerimaan_supplier');
        });

        Schema::table('apt_penerimaan', function (Blueprint $table) {
            $table->dropUnique('uk_apt_penerimaan_faktur');
        });

        Schema::table('apt_penerimaan_detail', function (Blueprint $table) {
            $table->decimal('diskon_persen', 5, 2)->nullable();
            $table->decimal('diskon_rupiah', 15, 2)->default(0);
        });

        DB::statement("ALTER TABLE apt_mutasi_stok MODIFY jenis_mutasi ENUM('penerimaan','resep','racikan','penjualan_umum','retur_supplier','retur_pasien','opname_plus','opname_minus','batal_penerimaan') NOT NULL");

        Schema::create('apt_pembayaran_supplier', function (Blueprint $table) {
            $table->id();
            $table->foreignId('penerimaan_id')
                ->constrained('apt_penerimaan', 'id', 'fk_apt_pembayaran_sup_penerimaan');
            $table->date('tanggal_bayar');
            $table->decimal('jumlah_bayar', 15, 2);
            $table->foreignId('metode_bayar_id')
                ->constrained('mtr_metode_bayar', 'id', 'fk_apt_pembayaran_sup_metode');
            $table->string('no_referensi', 100)->nullable();
            $table->string('catatan', 255)->nullable();
            $table->foreignId('dibayar_oleh')
                ->constrained('sys_pengguna', 'id', 'fk_apt_pembayaran_sup_oleh');
            $table->enum('status', ['aktif', 'batal'])->default('aktif');
            $table->string('alasan_batal', 255)->nullable();
            $table->timestamps();
            $table->index(['penerimaan_id'], 'idx_apt_pembayaran_sup_penerimaan');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apt_pembayaran_supplier');

        DB::statement("ALTER TABLE apt_mutasi_stok MODIFY jenis_mutasi ENUM('penerimaan','resep','racikan','penjualan_umum','retur_supplier','retur_pasien','opname_plus','opname_minus') NOT NULL");

        Schema::table('apt_penerimaan_detail', function (Blueprint $table) {
            $table->dropColumn(['diskon_persen', 'diskon_rupiah']);
        });

        Schema::table('apt_penerimaan', function (Blueprint $table) {
            $table->dropForeign('fk_apt_penerimaan_dibatalkan_oleh');
            $table->dropColumn([
                'tanggal_jatuh_tempo', 'no_po_sp', 'status', 'alasan_batal',
                'dibatalkan_pada', 'dibatalkan_oleh', 'diskon_faktur_rupiah',
                'materai', 'koreksi', 'ppn_nominal',
            ]);
            $table->unique(['supplier_id', 'no_faktur'], 'uk_apt_penerimaan_faktur');
        });

        Schema::table('apt_penerimaan', function (Blueprint $table) {
            $table->dropIndex('idx_apt_penerimaan_supplier');
        });
    }
};
