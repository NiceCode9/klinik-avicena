<?php

namespace App\Models\Apotek;

use App\Models\Master\Supplier;
use App\Models\ModelDasar;
use App\Models\User;
use Carbon\CarbonInterface;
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

    private ?string $sisaBayarCache = null;

    private ?string $kreditReturCache = null;

    public function refresh()
    {
        $this->sisaBayarCache = null;
        $this->kreditReturCache = null;

        return parent::refresh();
    }

    public function sisaBayar(): string
    {
        if ($this->sisaBayarCache !== null) {
            return $this->sisaBayarCache;
        }

        $terbayar = $this->pembayaranSupplier()->where('status', 'aktif')->sum('jumlah_bayar') ?: '0';

        return $this->sisaBayarCache = bcsub(bcsub((string) $this->total, (string) $terbayar, 2), $this->kreditRetur(), 2);
    }

    public function statusBayar(): string
    {
        if (bccomp($this->sisaBayar(), '0', 2) <= 0 && bccomp((string) $this->total, '0', 2) > 0) {
            return 'lunas';
        }

        if ($this->pembayaranSupplier()->where('status', 'aktif')->exists() || bccomp($this->kreditRetur(), '0', 2) > 0) {
            return 'sebagian';
        }

        return 'belum_bayar';
    }

    /** Total kredit dari retur yang sudah diterima supplier (D59 lanjutan). */
    public function kreditRetur(): string
    {
        return $this->kreditReturCache ??= $this->hitungKredit(null);
    }

    /** Bagian kredit yang disumbangkan satu retur, dengan cap agregat yang sama. */
    public function kreditReturUntuk(int $returId): string
    {
        return $this->hitungKredit($returId);
    }

    /** Kredit retur yang sudah diterima sampai batas waktu tertentu (posisi tutup buku). */
    public function kreditReturSampai(CarbonInterface $sampai): string
    {
        return $this->hitungKredit(null, $sampai);
    }

    private function hitungKredit(?int $hanyaReturId, ?CarbonInterface $sampai = null): string
    {
        $totalNet = $this->totalNetDetail();
        $terpakai = [];
        $kredit = '0.00';

        $retur = $this->returSupplier()
            ->where('status', 'diterima_supplier')
            ->when($sampai !== null, fn ($query) => $query->where('updated_at', '<=', $sampai))
            ->with('returSupplierDetail.stokBatch.penerimaanDetail')
            ->orderBy('id')
            ->get();

        foreach ($retur as $item) {
            foreach ($item->returSupplierDetail as $detail) {
                $line = $detail->stokBatch?->penerimaanDetail;

                if ($line === null) {
                    if ($hanyaReturId === null || $item->id === $hanyaReturId) {
                        $kredit = bcadd($kredit, $this->kreditBaris($detail), 2);
                    }

                    continue;
                }

                $lineNet = $this->lineNet($line);
                $portionNet = $this->portionNet($detail, $line);
                $sudahTerpakai = $terpakai[$line->id] ?? '0.00';
                $sisaNet = bcsub($lineNet, $sudahTerpakai, 2);

                if (bccomp($portionNet, $sisaNet, 2) > 0) {
                    $portionNet = $sisaNet;
                }

                if (bccomp($portionNet, '0', 2) < 0) {
                    $portionNet = '0.00';
                }

                $terpakai[$line->id] = bcadd($sudahTerpakai, $portionNet, 2);

                if ($hanyaReturId === null || $item->id === $hanyaReturId) {
                    $kredit = bcadd($kredit, $this->kreditDariPorsiNet($portionNet, $totalNet), 2);
                }
            }
        }

        return $kredit;
    }

    /** Kredit satu baris retur tanpa batas agregat (untuk tampilan per retur). */
    public function kreditBaris(ReturSupplierDetail $detail): string
    {
        $line = $detail->stokBatch?->penerimaanDetail;

        if ($line === null) {
            $dasar = $this->bulatUang(bcmul((string) $detail->jumlah, (string) ($detail->stokBatch?->harga_beli ?? '0'), 6));

            return bcadd($dasar, $this->ppnDariDpp($dasar), 2);
        }

        return $this->kreditDariPorsiNet($this->portionNet($detail, $line), $this->totalNetDetail());
    }

    private function totalNetDetail(): string
    {
        $total = '0.00';

        foreach ($this->penerimaanDetail()->get() as $line) {
            $total = bcadd($total, $this->lineNet($line), 2);
        }

        return $total;
    }

    private function lineNet(PenerimaanDetail $line): string
    {
        $gross = $this->bulatUang(bcmul((string) $line->jumlah, (string) $line->harga_beli, 6));

        return bcsub($gross, (string) $line->diskon_rupiah, 2);
    }

    private function portionNet(ReturSupplierDetail $detail, PenerimaanDetail $line): string
    {
        if (bccomp((string) $line->jumlah, '0', 3) <= 0) {
            return '0.00';
        }

        $faktor = bcdiv((string) $detail->jumlah, (string) $line->jumlah, 6);

        return $this->bulatUang(bcmul($this->lineNet($line), $faktor, 6));
    }

    private function kreditDariPorsiNet(string $portionNet, string $totalNet): string
    {
        if (bccomp($totalNet, '0', 2) <= 0) {
            $portionDpp = $portionNet;
        } else {
            $faktor = bcdiv(bcsub($totalNet, (string) $this->diskon_faktur_rupiah, 2), $totalNet, 6);
            $portionDpp = $this->bulatUang(bcmul($portionNet, $faktor, 6));
        }

        return bcadd($portionDpp, $this->ppnDariDpp($portionDpp), 2);
    }

    private function ppnDariDpp(string $dpp): string
    {
        if ($this->ppn_persen === null) {
            return '0.00';
        }

        return $this->bulatUang(bcmul($dpp, bcdiv((string) $this->ppn_persen, '100', 6), 6));
    }

    private function bulatUang(string $nilai): string
    {
        return bcadd($nilai, '0.005', 2);
    }

    public function jatuhTempoLewat(): bool
    {
        return $this->status === 'aktif'
            && $this->tanggal_jatuh_tempo !== null
            && $this->tanggal_jatuh_tempo->lt(today())
            && bccomp($this->sisaBayar(), '0', 2) > 0;
    }
}
