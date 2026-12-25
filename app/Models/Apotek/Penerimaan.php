<?php

namespace App\Models\Apotek;

use App\Models\Master\Supplier;
use App\Models\ModelDasar;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Penerimaan extends ModelDasar
{
    protected $table = 'apt_penerimaan';

    protected $attributes = [
        'status' => 'aktif',
    ];

    protected function casts(): array
    {
        return [
            'tanggal_faktur' => 'date',
            'tanggal_terima' => 'date',
            'tanggal_jatuh_tempo' => 'date',
            'dibatalkan_pada' => 'datetime',
            'total' => 'decimal:2',
            'ppn_persen' => 'decimal:2',
            'diskon_faktur_rupiah' => 'decimal:2',
            'materai' => 'decimal:2',
            'koreksi' => 'decimal:2',
            'ppn_nominal' => 'decimal:2',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function penerima(): BelongsTo
    {
        return $this->belongsTo(User::class, 'penerima_id');
    }

    public function penerimaanDetail(): HasMany
    {
        return $this->hasMany(PenerimaanDetail::class, 'penerimaan_id');
    }

    public function returSupplier(): HasMany
    {
        return $this->hasMany(ReturSupplier::class, 'penerimaan_id');
    }

    public function pembayaranSupplier(): HasMany
    {
        return $this->hasMany(PembayaranSupplier::class, 'penerimaan_id');
    }

    public function sisaBayar(): string
    {
        $terbayar = $this->pembayaranSupplier()->where('status', 'aktif')->sum('jumlah_bayar') ?: '0';

        return bcsub((string) $this->total, (string) $terbayar, 2);
    }

    public function statusBayar(): string
    {
        if (bccomp($this->sisaBayar(), '0', 2) === 0 && bccomp((string) $this->total, '0', 2) > 0) {
            return 'lunas';
        }

        if ($this->pembayaranSupplier()->where('status', 'aktif')->exists()) {
            return 'sebagian';
        }

        return 'belum_bayar';
    }

    public function jatuhTempoLewat(): bool
    {
        return $this->status === 'aktif'
            && $this->tanggal_jatuh_tempo !== null
            && $this->tanggal_jatuh_tempo->lt(today())
            && bccomp($this->sisaBayar(), '0', 2) > 0;
    }
}
