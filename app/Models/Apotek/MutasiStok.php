<?php

namespace App\Models\Apotek;

use App\Models\Master\Obat;
use App\Models\ModelDasar;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MutasiStok extends ModelDasar
{
    /** Label Indonesia untuk setiap nilai ENUM `jenis_mutasi` (satu-satunya sumber). */
    public const JENIS_LABEL = [
        'penerimaan' => 'Obat Masuk',
        'resep' => 'Pengeluaran Resep',
        'racikan' => 'Pengeluaran Racikan',
        'penjualan_umum' => 'Penjualan Umum',
        'retur_supplier' => 'Retur Supplier',
        'retur_pasien' => 'Retur Pasien',
        'opname_plus' => 'Opname Tambah',
        'opname_minus' => 'Opname Kurang',
        'batal_penerimaan' => 'Pembatalan Penerimaan',
        'stok_awal' => 'Stok Awal Migrasi',
    ];

    protected $table = 'apt_mutasi_stok';

    protected function casts(): array
    {
        return [
            'jumlah' => 'decimal:3',
            'saldo_setelah' => 'decimal:3',
        ];
    }

    public function stokBatch(): BelongsTo
    {
        return $this->belongsTo(StokBatch::class, 'stok_batch_id');
    }

    public function obat(): BelongsTo
    {
        return $this->belongsTo(Obat::class, 'obat_id');
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }
}
