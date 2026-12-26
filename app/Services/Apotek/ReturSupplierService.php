<?php

namespace App\Services\Apotek;

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\ReturSupplier;
use App\Models\Apotek\ReturSupplierDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReturSupplierService
{
    public function __construct(private StokService $stok) {}

    /**
     * @param  array{penerimaan_id: int, alasan: string, tanggal: string, catatan?: string|null, detail: array<int, array{stok_batch_id: int, jumlah: string}>}  $data
     */
    public function simpan(array $data, User $oleh): ReturSupplier
    {
        return DB::transaction(function () use ($data, $oleh) {
            $penerimaan = Penerimaan::whereKey($data['penerimaan_id'])->lockForUpdate()->firstOrFail();

            if ($penerimaan->status === 'batal') {
                throw new InvalidArgumentException('Faktur asal berstatus batal dan tidak dapat diretur.');
            }

            $baris = $this->barisValid($penerimaan, $data['detail']);

            $retur = ReturSupplier::create([
                'no_retur' => $this->nomorRetur(),
                'supplier_id' => $penerimaan->supplier_id,
                'penerimaan_id' => $penerimaan->id,
                'alasan' => $data['alasan'],
                'tanggal' => $data['tanggal'],
                'status' => 'draf',
                'catatan' => $data['catatan'] ?? null,
                'petugas_id' => $oleh->id,
            ]);

            foreach ($baris as $item) {
                ReturSupplierDetail::create([
                    'retur_id' => $retur->id,
                    'stok_batch_id' => $item['batch']->id,
                    'jumlah' => $item['jumlah'],
                ]);
            }

            LogAktivitas::catat($oleh, 'tambah_retur_supplier', 'apt_retur_supplier', $retur->id, [
                'no_retur' => $retur->no_retur,
            ]);

            return $retur->refresh();
        });
    }

    /**
     * @param  array{penerimaan_id: int, alasan: string, tanggal: string, catatan?: string|null, detail: array<int, array{stok_batch_id: int, jumlah: string}>}  $data
     */
    public function perbarui(ReturSupplier $retur, array $data, User $oleh): ReturSupplier
    {
        return DB::transaction(function () use ($retur, $data, $oleh) {
            $terkunci = ReturSupplier::whereKey($retur->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'draf') {
                throw new InvalidArgumentException("Retur berstatus {$terkunci->status} tidak dapat diubah.");
            }

            if ((int) $data['penerimaan_id'] !== (int) $terkunci->penerimaan_id) {
                throw new InvalidArgumentException('Faktur asal retur tidak dapat diubah.');
            }

            $penerimaan = Penerimaan::whereKey($terkunci->penerimaan_id)->lockForUpdate()->firstOrFail();

            if ($penerimaan->status === 'batal') {
                throw new InvalidArgumentException('Faktur asal berstatus batal dan tidak dapat diretur.');
            }

            $baris = $this->barisValid($penerimaan, $data['detail']);

            $terkunci->update([
                'alasan' => $data['alasan'],
                'tanggal' => $data['tanggal'],
                'catatan' => $data['catatan'] ?? null,
            ]);

            $terkunci->returSupplierDetail()->delete();

            foreach ($baris as $item) {
                ReturSupplierDetail::create([
                    'retur_id' => $terkunci->id,
                    'stok_batch_id' => $item['batch']->id,
                    'jumlah' => $item['jumlah'],
                ]);
            }

            LogAktivitas::catat($oleh, 'ubah_retur_supplier', 'apt_retur_supplier', $terkunci->id, [
                'no_retur' => $terkunci->no_retur,
            ]);

            return $terkunci->refresh();
        });
    }

    public function kirim(ReturSupplier $retur, User $oleh): ReturSupplier
    {
        return DB::transaction(function () use ($retur, $oleh) {
            $terkunci = ReturSupplier::whereKey($retur->id)->lockForUpdate()->firstOrFail();
            $this->pastikanStatus($terkunci, 'draf', 'dikirim');

            $penerimaan = Penerimaan::whereKey($terkunci->penerimaan_id)->lockForUpdate()->firstOrFail();

            if ($penerimaan->status === 'batal') {
                throw new InvalidArgumentException('Faktur asal berstatus batal dan retur tidak dapat dikirim.');
            }

            $detail = $terkunci->returSupplierDetail()->with('stokBatch.obat')->get();

            if ($detail->isEmpty()) {
                throw new InvalidArgumentException('Retur tidak memiliki rincian batch.');
            }

            foreach ($detail as $baris) {
                if ($baris->stokBatch === null) {
                    throw new InvalidArgumentException('Batch retur tidak ditemukan.');
                }

                $this->stok->kurangi(
                    $baris->stokBatch->obat,
                    (string) $baris->jumlah,
                    'retur_supplier',
                    $terkunci,
                    $oleh,
                    $baris->stokBatch,
                );
            }

            $terkunci->update(['status' => 'dikirim']);

            LogAktivitas::catat($oleh, 'kirim_retur_supplier', 'apt_retur_supplier', $terkunci->id, [
                'no_retur' => $terkunci->no_retur,
            ]);

            return $terkunci->refresh();
        });
    }

    public function terima(ReturSupplier $retur, User $oleh): ReturSupplier
    {
        return DB::transaction(function () use ($retur, $oleh) {
            $terkunci = ReturSupplier::whereKey($retur->id)->lockForUpdate()->firstOrFail();
            $this->pastikanStatus($terkunci, 'dikirim', 'diterima supplier');

            $penerimaan = Penerimaan::whereKey($terkunci->penerimaan_id)->lockForUpdate()->firstOrFail();

            if ($penerimaan->status === 'batal') {
                throw new InvalidArgumentException('Faktur asal berstatus batal dan retur tidak dapat diterima.');
            }

            $terkunci->update(['status' => 'diterima_supplier']);

            LogAktivitas::catat($oleh, 'terima_retur_supplier', 'apt_retur_supplier', $terkunci->id, [
                'no_retur' => $terkunci->no_retur,
            ]);

            return $terkunci->refresh();
        });
    }

    public function batal(ReturSupplier $retur, User $oleh): ReturSupplier
    {
        return DB::transaction(function () use ($retur, $oleh) {
            $terkunci = ReturSupplier::whereKey($retur->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status === 'dikirim') {
                $detail = $terkunci->returSupplierDetail()->with('stokBatch')->get();

                foreach ($detail as $baris) {
                    if ($baris->stokBatch === null) {
                        throw new InvalidArgumentException('Batch retur tidak ditemukan.');
                    }

                    $this->stok->kembalikan(
                        $baris->stokBatch,
                        (string) $baris->jumlah,
                        'retur_supplier',
                        $terkunci,
                        $oleh,
                    );
                }
            } elseif ($terkunci->status !== 'draf') {
                throw new InvalidArgumentException("Retur berstatus {$terkunci->status} tidak dapat dibatalkan.");
            }

            $terkunci->update(['status' => 'batal']);

            LogAktivitas::catat($oleh, 'batal_retur_supplier', 'apt_retur_supplier', $terkunci->id, [
                'no_retur' => $terkunci->no_retur,
            ]);

            return $terkunci->refresh();
        });
    }

    private function pastikanStatus(ReturSupplier $retur, string $diharapkan, string $aksi): void
    {
        if ($retur->status !== $diharapkan) {
            throw new InvalidArgumentException("Retur berstatus {$retur->status} tidak dapat {$aksi}.");
        }
    }

    /**
     * @param  array<int, array{stok_batch_id: int, jumlah: string}>  $detail
     * @return Collection<int, array{batch: StokBatch, jumlah: string}>
     */
    private function barisValid(Penerimaan $penerimaan, array $detail): Collection
    {
        $baris = collect($detail)
            ->filter(fn ($item) => isset($item['jumlah'])
                && $item['jumlah'] !== ''
                && bccomp((string) $item['jumlah'], '0', 3) > 0)
            ->values();

        if ($baris->isEmpty()) {
            throw new InvalidArgumentException('Pilih minimal satu batch dengan jumlah lebih dari nol.');
        }

        $idBatch = $baris->pluck('stok_batch_id');

        if ($idBatch->duplicates()->isNotEmpty()) {
            throw new InvalidArgumentException('Batch yang sama tidak boleh muncul lebih dari sekali dalam satu retur.');
        }

        $batchPerId = StokBatch::with(['obat', 'penerimaanDetail'])
            ->whereIn('id', $idBatch)
            ->get()
            ->keyBy('id');

        return $baris->map(function ($item) use ($batchPerId, $penerimaan) {
            $batch = $batchPerId->get((int) $item['stok_batch_id']);

            if ($batch === null
                || $batch->penerimaanDetail === null
                || (int) $batch->penerimaanDetail->penerimaan_id !== (int) $penerimaan->id) {
                throw new InvalidArgumentException('Batch bukan bagian dari faktur yang dipilih.');
            }

            if (bccomp((string) $item['jumlah'], (string) $batch->jumlah_sisa, 3) > 0) {
                throw new InvalidArgumentException("Jumlah retur {$batch->obat->nama} melebihi sisa batch.");
            }

            return ['batch' => $batch, 'jumlah' => (string) $item['jumlah']];
        })->values();
    }

    private function nomorRetur(): string
    {
        $sekarang = now();
        $tanggal = $sekarang->format('Ymd');

        Pengaturan::insertOrIgnore([
            'kunci' => 'no_retur_supplier_terakhir',
            'nilai' => '0',
            'keterangan' => 'Nomor retur supplier terakhir (otomatis)',
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ]);

        $penghitung = Pengaturan::where('kunci', 'no_retur_supplier_terakhir')
            ->lockForUpdate()
            ->firstOrFail();

        [$tanggalTerakhir, $nomorTerakhir] = array_pad(
            explode(':', (string) $penghitung->nilai, 2),
            2,
            '0',
        );

        $nomor = $tanggalTerakhir === $tanggal ? ((int) $nomorTerakhir) + 1 : 1;

        $penghitung->update(['nilai' => "{$tanggal}:{$nomor}"]);

        return sprintf('RS-%s-%04d', $tanggal, $nomor);
    }
}
