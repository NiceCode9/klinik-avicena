<?php

namespace App\Services\Lab;

use App\Events\SpesimenDiambil;
use App\Models\Lab\Permintaan;
use App\Models\Lab\PermintaanDetail;
use App\Models\Lab\Spesimen;
use App\Models\Master\Snomed;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Erm\Exceptions\DataTerkunciException;
use Illuminate\Support\Facades\DB;

class SpesimenService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function catatSpesimen(Permintaan $permintaan, array $data = [], ?User $oleh = null): Spesimen
    {
        return DB::transaction(function () use ($permintaan, $data, $oleh) {
            $terkunci = Permintaan::whereKey($permintaan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->dikunci) {
                throw new DataTerkunciException;
            }

            $kode = isset($data['kode_spesimen']) && $data['kode_spesimen'] !== ''
                ? (string) $data['kode_spesimen']
                : null;
            $nama = isset($data['nama_spesimen']) && $data['nama_spesimen'] !== ''
                ? (string) $data['nama_spesimen']
                : null;

            // Kode kosong diisi dari panel pertama; nama kosong mengikuti
            // kode terpilih: nama_spesimen panel (bila kode dari panel),
            // lalu term SNOMED kode itu, terakhir 'Spesimen'.
            $kodeDariMaster = false;
            $master = null;
            if ($kode === null) {
                $master = $terkunci->permintaanDetail()
                    ->with('pemeriksaanLab')
                    ->first()?->pemeriksaanLab;
                $kodeDariMaster = filled($master?->kode_spesimen);
                $kode = $master?->kode_spesimen ?: 'UNSPECIFIED';
            }

            if ($nama === null) {
                if ($kodeDariMaster) {
                    $nama = $master?->nama_spesimen;
                }
                $nama ??= Snomed::where('concept_id', $kode)->value('term');
                $nama ??= 'Spesimen';
            }

            $status = (string) ($data['status'] ?? 'diambil');

            $spesimen = Spesimen::create([
                'permintaan_id' => $terkunci->id,
                'kode_spesimen' => $kode,
                'nama_spesimen' => $nama,
                'status' => $status,
                'waktu_pengambilan' => $data['waktu_pengambilan'] ?? ($status !== 'menunggu_diambil' ? now() : null),
                'diambil_oleh' => isset($data['diambil_oleh']) ? $data['diambil_oleh'] : ($oleh?->id),
                'catatan' => $data['catatan'] ?? null,
            ]);

            // Tautkan dalam transaksi yang sama supaya event SpesimenDiambil
            // sudah melihat semua detail saat listener/job berjalan.
            $detailIds = array_values(array_filter((array) ($data['detail_ids'] ?? [])));
            if ($detailIds !== []) {
                PermintaanDetail::whereIn('id', $detailIds)
                    ->where('permintaan_id', $terkunci->id)
                    ->update(['spesimen_id' => $spesimen->id]);
            }

            if ($oleh !== null) {
                LogAktivitas::catat($oleh, 'catat_spesimen', 'lab_spesimen', $spesimen->id);
            }

            SpesimenDiambil::dispatch($spesimen);

            return $spesimen->fresh();
        });
    }

    public function ubahStatus(Spesimen $spesimen, string $status, ?string $catatan = null, ?User $oleh = null): Spesimen
    {
        if (! in_array($status, ['menunggu_diambil', 'diambil', 'diterima', 'ditolak'], true)) {
            throw new \InvalidArgumentException("Status spesimen tidak dikenal: {$status}.");
        }

        return DB::transaction(function () use ($spesimen, $status, $catatan, $oleh) {
            $terkunci = Spesimen::whereKey($spesimen->id)->lockForUpdate()->firstOrFail();

            if (Permintaan::whereKey($terkunci->permintaan_id)->value('dikunci')) {
                throw new DataTerkunciException('Spesimen tidak dapat diubah karena hasil lab sudah dikunci.');
            }

            if ($status === 'ditolak' && trim((string) $catatan) === '') {
                throw new \InvalidArgumentException('Catatan wajib diisi jika spesimen ditolak.');
            }

            $statusLama = $terkunci->status;

            $izinkan = [
                'menunggu_diambil' => ['diambil', 'ditolak'],
                'diambil' => ['diterima', 'ditolak'],
                'diterima' => [],
                'ditolak' => [],
            ];

            if ($terkunci->status !== $status && ! in_array($status, $izinkan[$terkunci->status] ?? [], true)) {
                throw new \InvalidArgumentException("Status spesimen {$terkunci->status} tidak dapat diubah menjadi {$status}.");
            }

            $perubahan = ['status' => $status];
            if ($catatan !== null) {
                $perubahan['catatan'] = $catatan;
            }
            if ($terkunci->waktu_pengambilan === null && $status !== 'menunggu_diambil') {
                $perubahan['waktu_pengambilan'] = now();
            }

            $terkunci->update($perubahan);

            if ($statusLama !== $status && in_array($status, ['diambil', 'diterima'], true)) {
                SpesimenDiambil::dispatch($terkunci->fresh());
            }

            if ($oleh !== null) {
                LogAktivitas::catat($oleh, 'ubah_status_spesimen', 'lab_spesimen', $terkunci->id);
            }

            return $terkunci->fresh();
        });
    }

    public function tautkan(PermintaanDetail $detail, Spesimen $spesimen, ?User $oleh = null): PermintaanDetail
    {
        return DB::transaction(function () use ($detail, $spesimen, $oleh) {
            $terkunci = PermintaanDetail::whereKey($detail->id)->lockForUpdate()->firstOrFail();

            if (Permintaan::whereKey($terkunci->permintaan_id)->value('dikunci')) {
                throw new DataTerkunciException('Spesimen tidak dapat ditautkan karena hasil lab sudah dikunci.');
            }

            $terkunci->update(['spesimen_id' => $spesimen->id]);

            if ($oleh !== null) {
                LogAktivitas::catat($oleh, 'tautan_spesimen', 'lab_permintaan_detail', $terkunci->id);
            }

            return $terkunci->fresh();
        });
    }
}
