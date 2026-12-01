<?php

namespace App\Models\Apotek;

use App\Models\ModelDasar;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReturSupplierDetail extends ModelDasar
{
    protected $table = 'apt_retur_supplier_detail';

    protected function casts(): array
    {
        return [
            'jumlah' => 'decimal:2',
        ];
    }

    protected function nilaiBaris(): Attribute
    {
        return Attribute::make(
            get: fn (): string => bcmul((string) $this->jumlah, (string) ($this->stokBatch?->harga_beli ?? '0'), 2),
        );
    }

    public function retur(): BelongsTo
    {
        return $this->belongsTo(ReturSupplier::class, 'retur_id');
    }

    public function stokBatch(): BelongsTo
    {
        return $this->belongsTo(StokBatch::class, 'stok_batch_id');
    }
}
