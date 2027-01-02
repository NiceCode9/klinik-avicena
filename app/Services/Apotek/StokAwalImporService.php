<?php

namespace App\Services\Apotek;

use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StokAwalImporService
{
    private const MAKS_DILAPORKAN = 20;

    public function __construct(private StokService $stok) {}

    /**
     * Impor batch stok awal migrasi dari CSV: satu baris = satu batch.
     * Baris untuk obat yang sudah punya batch dilewati agar file yang sama
     * tidak bisa diimpor ulang sampai menggandakan stok.
     *
     * @return array{ditambah: int, dilewati: int, rincianDilewati: array<int, array{baris: int, alasan: string}>}
     */
    public function impor(UploadedFile $berkas, User $oleh): array
    {
        ['siap' => $siap, 'dilewati' => $dilewati] = $this->bacaBerkas($berkas);

        $ringkasan = ['ditambah' => 0, 'dilewati' => count($dilewati)];

        DB::transaction(function () use ($siap, &$ringkasan, $oleh) {
            foreach ($siap as $baris) {
                $this->stok->batchAwal(
                    $baris['obat'],
                    $baris['nomor_batch'],
                    $baris['kedaluwarsa'],
                    $baris['qty'],
                    $baris['harga_beli'],
                    $oleh,
                );
                $ringkasan['ditambah']++;
            }

            LogAktivitas::catat($oleh, 'impor_stok_awal', 'apt_stok_batch', null, [
                'ditambah' => $ringkasan['ditambah'],
                'dilewati' => $ringkasan['dilewati'],
            ]);
        });

        $ringkasan['rincianDilewati'] = array_slice($dilewati, 0, self::MAKS_DILAPORKAN);

        return $ringkasan;
    }

    /**
     * @return array{siap: array<int, array{obat: Obat, nomor_batch: string, kedaluwarsa: Carbon, qty: string, harga_beli: string}>, dilewati: array<int, array{baris: int, alasan: string}>}
     */
    private function bacaBerkas(UploadedFile $berkas): array
    {
        $isi = (string) file_get_contents($berkas->getRealPath());
        $isi = (string) preg_replace('/^\xEF\xBB\xBF/', '', $isi);
        $baris = preg_split('/\r\n|\n|\r/', $isi) ?: [];
        $pemisah = $this->deteksiPemisah($baris);

        $kolom = null;
        $siap = [];
        $dilewati = [];
        $batchDiFile = [];
        $obatDiFile = [];
        $sudahPunyaBatch = StokBatch::query()
            ->select('obat_id')
            ->distinct()
            ->pluck('obat_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $sudahPunyaBatch = array_flip($sudahPunyaBatch);

        foreach ($baris as $index => $teks) {
            $nomor = $index + 1;
            $teks = trim($teks);

            if ($teks === '') {
                continue;
            }

            $sel = str_getcsv($teks, $pemisah);

            if ($kolom === null) {
                $kolom = $this->petaHeader($sel);

                continue;
            }

            $kode = trim((string) ($sel[$kolom['kode']] ?? ''));
            $nomorBatch = trim((string) ($sel[$kolom['nomor_batch']] ?? ''));
            $edMentah = trim((string) ($sel[$kolom['tanggal_kedaluwarsa']] ?? ''));
            $qtyMentah = trim((string) ($sel[$kolom['qty']] ?? ''));
            $hargaMentah = trim((string) ($sel[$kolom['harga_beli']] ?? ''));

            if ($kode === '') {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Kode obat kosong.'];

                continue;
            }

            $obat = $obatDiFile[$kode] ??= Obat::withTrashed()->where('kode', $kode)->first();

            if (! $obat) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Kode obat tidak ditemukan: '.$kode.'.'];

                continue;
            }

            if (isset($sudahPunyaBatch[$obat->id])) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Obat sudah punya batch; gunakan Obat Masuk atau Opname.'];

                continue;
            }

            if ($nomorBatch === '') {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Nomor batch kosong.'];

                continue;
            }

            if (mb_strlen($nomorBatch) > 50) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Nomor batch lebih dari 50 karakter.'];

                continue;
            }

            $kunciBatch = $kode.'|'.$nomorBatch;

            if (isset($batchDiFile[$kunciBatch])) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => "Nomor batch dobel di file, dipakai baris {$batchDiFile[$kunciBatch]}."];

                continue;
            }

            try {
                $kedaluwarsa = Carbon::createFromFormat('!Y-m-d', $edMentah);
            } catch (InvalidArgumentException) {
                $kedaluwarsa = false;
            }

            if ($kedaluwarsa === false || $kedaluwarsa->format('Y-m-d') !== $edMentah) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Tanggal kedaluwarsa harus berformat YYYY-MM-DD.'];

                continue;
            }

            if ($kedaluwarsa->toDateString() < today()->toDateString()) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Tanggal kedaluwarsa sudah lampau.'];

                continue;
            }

            if (! is_numeric($qtyMentah) || bccomp($qtyMentah, '0', 3) <= 0) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Qty harus angka lebih dari nol.'];

                continue;
            }

            if (! is_numeric($hargaMentah) || bccomp($hargaMentah, '0', 3) < 0) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Harga beli harus angka nol atau lebih.'];

                continue;
            }

            $batchDiFile[$kunciBatch] = $nomor;

            $siap[] = [
                'obat' => $obat,
                'nomor_batch' => $nomorBatch,
                'kedaluwarsa' => $kedaluwarsa,
                'qty' => $qtyMentah,
                'harga_beli' => $hargaMentah,
            ];
        }

        if ($kolom === null) {
            throw new InvalidArgumentException('Header CSV tidak lengkap. Kolom wajib: kode, nomor_batch, tanggal_kedaluwarsa, qty, harga_beli.');
        }

        return ['siap' => $siap, 'dilewati' => $dilewati];
    }

    /**
     * @param  array<int, string>  $sel
     * @return array<string, int>
     */
    private function petaHeader(array $sel): array
    {
        $alias = [
            'kode' => ['kode', 'id brg'],
            'nomor_batch' => ['nomor_batch', 'nomor bets', 'nomor batch'],
            'tanggal_kedaluwarsa' => ['tanggal_kedaluwarsa', 'exp date', 'kedaluwarsa'],
            'qty' => ['qty', 'jumlah'],
            'harga_beli' => ['harga_beli', 'harga beli', 'harga'],
        ];

        $kolom = [];

        foreach ($sel as $i => $judul) {
            $kunci = mb_strtolower(trim((string) $judul));

            foreach ($alias as $field => $namaAlias) {
                if (! isset($kolom[$field]) && in_array($kunci, $namaAlias, true)) {
                    $kolom[$field] = $i;
                }
            }
        }

        foreach (['kode', 'nomor_batch', 'tanggal_kedaluwarsa', 'qty', 'harga_beli'] as $wajib) {
            if (! isset($kolom[$wajib])) {
                throw new InvalidArgumentException('Header CSV tidak lengkap. Kolom wajib: kode, nomor_batch, tanggal_kedaluwarsa, qty, harga_beli.');
            }
        }

        return $kolom;
    }

    /**
     * Pilih pemisah dari 10 baris pertama; seri dimenangkan titik-koma karena Excel Indonesia memakainya.
     *
     * @param  array<int, string>  $baris
     */
    private function deteksiPemisah(array $baris): string
    {
        $total = [';' => 0, "\t" => 0, ',' => 0];

        foreach (array_slice($baris, 0, 10) as $index => $teks) {
            foreach ($total as $pemisah => $jumlah) {
                $total[$pemisah] = $jumlah + substr_count($teks, $pemisah);
            }
        }

        arsort($total);

        return array_key_first($total);
    }
}
