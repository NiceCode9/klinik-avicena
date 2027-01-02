<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Mutasi stok awal migrasi (batchAwal) dibedakan dari penerimaan
     * sungguhan agar kartu stok bisa menunjukkan asal-obat migrasi.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE apt_mutasi_stok MODIFY jenis_mutasi ENUM('penerimaan', 'resep', 'racikan', 'penjualan_umum', 'retur_supplier', 'retur_pasien', 'opname_plus', 'opname_minus', 'batal_penerimaan', 'stok_awal') NOT NULL");
    }

    /**
     * Rollback menghapus nilai 'stok_awal'; gagal bila mutasi tersebut sudah ada.
     */
    public function down(): void
    {
        DB::statement("ALTER TABLE apt_mutasi_stok MODIFY jenis_mutasi ENUM('penerimaan', 'resep', 'racikan', 'penjualan_umum', 'retur_supplier', 'retur_pasien', 'opname_plus', 'opname_minus', 'batal_penerimaan') NOT NULL");
    }
};
