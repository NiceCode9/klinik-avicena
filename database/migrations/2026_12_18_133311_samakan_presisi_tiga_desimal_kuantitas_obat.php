<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Semua kuantitas obat memakai 3 desimal (D57): bahan racikan dapat
     * memerlukan presisi di bawah 0,01 satuan, dan skala 2 memotongnya diam-diam
     * di StokService. Melebarkan DECIMAL(12,2) ke (12,3) tidak mengubah nilai lama.
     * Uang (harga_beli, harga_satuan, subtotal, total) tetap 2 desimal.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE apt_penerimaan_detail MODIFY jumlah DECIMAL(12,3) NOT NULL');
        DB::statement('ALTER TABLE apt_stok_batch MODIFY jumlah_masuk DECIMAL(12,3) NOT NULL');
        DB::statement('ALTER TABLE apt_stok_batch MODIFY jumlah_sisa DECIMAL(12,3) NOT NULL');
        DB::statement("ALTER TABLE apt_mutasi_stok MODIFY jumlah DECIMAL(12,3) NOT NULL COMMENT 'positif = masuk, negatif = keluar'");
        DB::statement("ALTER TABLE apt_mutasi_stok MODIFY saldo_setelah DECIMAL(12,3) NOT NULL COMMENT 'saldo batch setelah mutasi'");
        DB::statement('ALTER TABLE apt_penjualan_umum_detail MODIFY jumlah DECIMAL(12,3) NOT NULL');
        DB::statement('ALTER TABLE apt_retur_supplier_detail MODIFY jumlah DECIMAL(12,3) NOT NULL');
        DB::statement('ALTER TABLE apt_retur_pasien_detail MODIFY jumlah DECIMAL(12,3) NOT NULL');
        DB::statement('ALTER TABLE apt_opname_detail MODIFY stok_sistem DECIMAL(12,3) NOT NULL');
        DB::statement('ALTER TABLE apt_opname_detail MODIFY stok_fisik DECIMAL(12,3) NOT NULL');
        DB::statement("ALTER TABLE apt_opname_detail MODIFY selisih DECIMAL(12,3) NOT NULL COMMENT 'stok_fisik - stok_sistem'");
        DB::statement("ALTER TABLE erm_resep_item MODIFY jumlah DECIMAL(12,3) NOT NULL COMMENT 'reguler: qty obat; racikan: jumlah bungkus/kapsul'");
        DB::statement('ALTER TABLE mtr_obat MODIFY stok_minimum DECIMAL(12,3) NOT NULL DEFAULT 0');
    }

    /**
     * Rollback menyempitkan skala dan membulatkan nilai 3 desimal (lossy).
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE apt_penerimaan_detail MODIFY jumlah DECIMAL(12,2) NOT NULL');
        DB::statement('ALTER TABLE apt_stok_batch MODIFY jumlah_masuk DECIMAL(12,2) NOT NULL');
        DB::statement('ALTER TABLE apt_stok_batch MODIFY jumlah_sisa DECIMAL(12,2) NOT NULL');
        DB::statement("ALTER TABLE apt_mutasi_stok MODIFY jumlah DECIMAL(12,2) NOT NULL COMMENT 'positif = masuk, negatif = keluar'");
        DB::statement("ALTER TABLE apt_mutasi_stok MODIFY saldo_setelah DECIMAL(12,2) NOT NULL COMMENT 'saldo batch setelah mutasi'");
        DB::statement('ALTER TABLE apt_penjualan_umum_detail MODIFY jumlah DECIMAL(12,2) NOT NULL');
        DB::statement('ALTER TABLE apt_retur_supplier_detail MODIFY jumlah DECIMAL(12,2) NOT NULL');
        DB::statement('ALTER TABLE apt_retur_pasien_detail MODIFY jumlah DECIMAL(12,2) NOT NULL');
        DB::statement('ALTER TABLE apt_opname_detail MODIFY stok_sistem DECIMAL(12,2) NOT NULL');
        DB::statement('ALTER TABLE apt_opname_detail MODIFY stok_fisik DECIMAL(12,2) NOT NULL');
        DB::statement("ALTER TABLE apt_opname_detail MODIFY selisih DECIMAL(12,2) NOT NULL COMMENT 'stok_fisik - stok_sistem'");
        DB::statement("ALTER TABLE erm_resep_item MODIFY jumlah DECIMAL(12,2) NOT NULL COMMENT 'reguler: qty obat; racikan: jumlah bungkus/kapsul'");
        DB::statement('ALTER TABLE mtr_obat MODIFY stok_minimum DECIMAL(12,2) NOT NULL DEFAULT 0');
    }
};
