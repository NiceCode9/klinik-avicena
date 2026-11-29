<?php

namespace App\Services\Apotek;

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\ReturSupplier;
use App\Models\Apotek\ReturSupplierDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ReturSupplierService
{
    /**
     * @param  array{penerimaan_id: int, alasan: string, tanggal: string, catatan?: string|null, detail: array<int, array{stok_batch_id: int, jumlah: string}>}  $data
     */
    public function simpan(array $data, User $oleh): ReturSupplier
    {
        return DB::transaction(function () use ($data, $oleh) {
            $penerimaan = Penerimaan::findOrFail($data['penerimaan_id']);

            $baris = collect($data['detail'])
                ->filter(fn ($item) => isset($item['jumlah'])
                    && $item['jumlah'] !== ''
                    && bccomp((string) $item['jumlah'], '0', 2) > 0)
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

            foreach ($baris as $item) {
                $batch = $batchPerId->get((int) $item['stok_batch_id']);

                if ($batch === null
                    || $batch->penerimaanDetail === null
                    || (int) $batch->penerimaanDetail->penerimaan_id !== (int) $penerimaan->id) {
                    throw new InvalidArgumentException('Batch bukan bagian dari faktur yang dipilih.');
                }

                if (bccomp((string) $item['jumlah'], (string) $batch->jumlah_sisa, 2) > 0) {
                    throw new InvalidArgumentException("Jumlah retur {$batch->obat->nama} melebihi sisa batch.");
                }
            }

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
                    'stok_batch_id' => (int) $item['stok_batch_id'],
                    'jumlah' => (string) $item['jumlah'],
                ]);
            }

            LogAktivitas::catat($oleh, 'tambah_retur_supplier', 'apt_retur_supplier', $retur->id, [
                'no_retur' => $retur->no_retur,
            ]);

            return $retur->refresh();
        });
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
