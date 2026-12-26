<?php

namespace App\Models\Apotek;

use App\Models\Master\Supplier;
use App\Models\ModelDasar;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReturSupplier extends ModelDasar
{
    protected $table = 'apt_retur_supplier';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function penerimaan(): BelongsTo
    {
        return $this->belongsTo(Penerimaan::class, 'penerimaan_id');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(User::class, 'petugas_id');
    }

    public function returSupplierDetail(): HasMany
    {
        return $this->hasMany(ReturSupplierDetail::class, 'retur_id');
    }

    public function totalKredit(): string
    {
        if ($this->status !== 'diterima_supplier' || $this->penerimaan === null) {
            return '0.00';
        }

        $total = '0.00';

        foreach ($this->returSupplierDetail()->with('stokBatch.penerimaanDetail')->get() as $detail) {
            $total = bcadd($total, $this->penerimaan->kreditBaris($detail), 2);
        }

        return $total;
    }
}
