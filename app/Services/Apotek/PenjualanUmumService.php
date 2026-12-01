<?php

namespace App\Services\Apotek;

use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\PenjualanUmumDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Registrasi\Kunjungan;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Billing\TagihanService;
use App\Services\Registrasi\KunjunganService;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PenjualanUmumService
{
    public function __construct(
        private StokService $stok,
        private HargaJualService $harga,
        private KunjunganService $kunjungan,
        private StatusKunjunganService $status,
        private TagihanService $tagihan,
    ) {}

    /**
     * @param  array{pasien_id?: int|null, nama_pembeli?: string|null, detail: array<int, array{obat_id: int, jumlah: string}>}  $data
     */
    public function simpan(array $data, User $oleh): PenjualanUmum
    {
        return DB::transaction(function () use ($data, $oleh) {
            $obatPerBaris = [];

            foreach ($data['detail'] as $index => $baris) {
                $obat = Obat::findOrFail($baris['obat_id']);

                if ($obat->margin_persen === null) {
                    throw new InvalidArgumentException("Margin obat {$obat->nama} belum diisi. Lengkapi margin di Master Obat sebelum menjual.");
                }

                $obatPerBaris[$index] = $obat;
            }

            $pasienId = $data['pasien_id'] ?? null;
            $namaPembeli = trim((string) ($data['nama_pembeli'] ?? ''));
            $kunjungan = null;

            if ($pasienId !== null) {
                $pasien = Pasien::findOrFail($pasienId);
                $kunjungan = $this->kunjungan->buatKunjunganApotekUmum($pasien, $oleh);
            } elseif ($namaPembeli === '') {
                throw new InvalidArgumentException('Nama pembeli wajib diisi bila pasien tidak dipilih.');
            }

            $penjualan = PenjualanUmum::create([
                'no_penjualan' => $this->nomorPenjualan(),
                'kunjungan_id' => $kunjungan?->id,
                'pasien_id' => $pasienId,
                'nama_pembeli' => $namaPembeli === '' ? null : $namaPembeli,
                'tanggal' => today()->toDateString(),
                'total' => '0',
                'status' => 'menunggu_bayar',
                'petugas_id' => $oleh->id,
            ]);

            $total = '0';

            foreach ($data['detail'] as $index => $baris) {
                $obat = $obatPerBaris[$index];
                $dipakai = $this->stok->kurangi($obat, (string) $baris['jumlah'], 'penjualan_umum', $penjualan, $oleh);

                $batch = StokBatch::with('penerimaanDetail.penerimaan')
                    ->whereIn('id', array_keys($dipakai))
                    ->get()
                    ->keyBy('id');

                foreach ($dipakai as $batchId => $jumlahBatch) {
                    $barisBatch = $batch->get($batchId);
                    $hargaSatuan = $this->harga->perBatch($barisBatch, $obat);
                    $subtotal = number_format(round((float) bcmul($jumlahBatch, $hargaSatuan, 6), 2), 2, '.', '');

                    PenjualanUmumDetail::create([
                        'penjualan_id' => $penjualan->id,
                        'obat_id' => $obat->id,
                        'stok_batch_id' => $barisBatch->id,
                        'jumlah' => $jumlahBatch,
                        'harga_satuan' => $hargaSatuan,
                        'subtotal' => $subtotal,
                    ]);

                    $total = bcadd($total, $subtotal, 2);
                }
            }

            $penjualan->update(['total' => $total]);
            $this->tagihan->susunFarmasi($penjualan);

            if ($kunjungan instanceof Kunjungan) {
                $this->status->pindahkan($kunjungan, 'farmasi', $oleh);
            }

            LogAktivitas::catat($oleh, 'jual_obat', 'apt_penjualan_umum', $penjualan->id, [
                'no_penjualan' => $penjualan->no_penjualan,
                'total' => $total,
            ]);

            return $penjualan->refresh();
        });
    }

    private function nomorPenjualan(): string
    {
        $sekarang = now();
        $tanggal = $sekarang->format('Ymd');

        Pengaturan::insertOrIgnore([
            'kunci' => 'no_penjualan_terakhir',
            'nilai' => '0',
            'keterangan' => 'Nomor penjualan umum terakhir (otomatis)',
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ]);

        $penghitung = Pengaturan::where('kunci', 'no_penjualan_terakhir')
            ->lockForUpdate()
            ->firstOrFail();

        [$tanggalTerakhir, $nomorTerakhir] = array_pad(
            explode(':', (string) $penghitung->nilai, 2),
            2,
            '0',
        );

        $nomor = $tanggalTerakhir === $tanggal ? ((int) $nomorTerakhir) + 1 : 1;

        $penghitung->update(['nilai' => "{$tanggal}:{$nomor}"]);

        return sprintf('PJ-%s-%04d', $tanggal, $nomor);
    }
}
