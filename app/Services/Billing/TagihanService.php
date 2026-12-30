<?php

namespace App\Services\Billing;

use App\Models\Apotek\PenjualanUmum;
use App\Models\Billing\Tagihan;
use App\Models\Billing\TagihanDetail;
use App\Models\Lab\PermintaanDetail;
use App\Models\Rad\PermintaanDetail as PermintaanDetailRadiologi;
use App\Models\Registrasi\Kunjungan;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Erm\Exceptions\DataTerkunciException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Pembentukan tagihan farmasi dan lab (D36/D37/D42, business-rules §9).
 * Idempoten: baris diperbarui lewat referensi_tipe + referensi_id.
 */
class TagihanService
{
    public function susunFarmasi(Kunjungan|PenjualanUmum $sumber): Tagihan
    {
        return DB::transaction(function () use ($sumber) {
            $sumber = $this->kunciSumber($sumber);

            if ($sumber instanceof Kunjungan && $sumber->jenis_kunjungan !== 'poli') {
                throw new InvalidArgumentException('Tagihan farmasi hanya untuk kunjungan poli atau penjualan umum.');
            }

            $tagihan = $this->tagihan($sumber, 'farmasi');
            $this->pastikanBelumLunas($tagihan);

            $idDipertahankan = [];

            if ($sumber instanceof Kunjungan && $sumber->jenis_kunjungan === 'poli') {
                $pemeriksaan = $sumber->pemeriksaan()->orderByDesc('id')->first();

                if ($pemeriksaan !== null) {
                    $idDipertahankan[] = $this->simpanDetail($tagihan, [
                        'komponen' => 'konsultasi',
                        'referensi_tipe' => 'erm_pemeriksaan',
                        'referensi_id' => $pemeriksaan->id,
                        'deskripsi' => 'Biaya periksa',
                        'harga_satuan' => $pemeriksaan->tarif_konsultasi ?? '0',
                    ])->id;
                }

                $idDipertahankan[] = $this->detailSekali($tagihan, 'uang_kopi', 'Uang kopi', $this->nilaiPengaturan('uang_kopi'))->id;
                $idDipertahankan[] = $this->detailSekali($tagihan, 'simpanan', 'Simpanan', $this->nilaiPengaturan('simpanan_default'))->id;
            }

            if ($sumber instanceof PenjualanUmum) {
                $detail = $sumber->penjualanUmumDetail()->with('obat')->orderBy('id')->get();

                foreach ($detail as $baris) {
                    $idDipertahankan[] = $this->simpanDetail($tagihan, [
                        'komponen' => 'obat',
                        'referensi_tipe' => 'apt_penjualan_umum_detail',
                        'referensi_id' => $baris->id,
                        'deskripsi' => $baris->obat?->nama ?? 'Obat',
                        'jumlah' => '1',
                        'harga_satuan' => (string) $baris->subtotal,
                    ])->id;
                }

                TagihanDetail::where('tagihan_id', $tagihan->id)
                    ->where('komponen', '!=', 'obat')
                    ->delete();

                TagihanDetail::where('tagihan_id', $tagihan->id)
                    ->where('komponen', 'obat')
                    ->where('referensi_tipe', 'apt_penjualan_umum_detail')
                    ->when($detail->isNotEmpty(), fn ($query) => $query->whereNotIn('referensi_id', $detail->pluck('id')->all()))
                    ->delete();
            }

            TagihanDetail::where('tagihan_id', $tagihan->id)
                ->whereIn('komponen', ['konsultasi', 'uang_kopi', 'simpanan'])
                ->whereNotIn('id', $idDipertahankan)
                ->delete();

            $this->hitungTotal($tagihan);

            return $tagihan->refresh();
        });
    }

    /**
     * Tagihan lab dibuat hanya setelah semua permintaan lab kunjungan terkunci (§7).
     */
    public function susunLab(Kunjungan $kunjungan): ?Tagihan
    {
        return DB::transaction(function () use ($kunjungan) {
            $terkunci = Kunjungan::whereKey($kunjungan->id)->lockForUpdate()->firstOrFail();

            $permintaan = $terkunci->permintaan()
                ->where('status', '!=', 'batal')
                ->lockForUpdate()
                ->get(['id', 'dikunci', 'status']);

            if ($permintaan->isEmpty()) {
                $this->hapusTagihanLab($terkunci);

                return null;
            }

            $detail = PermintaanDetail::whereIn('permintaan_id', $permintaan->where('dikunci', true)->pluck('id'))
                ->with('pemeriksaanLab')
                ->get();

            if ($permintaan->contains(fn ($baris) => ! $baris->dikunci)) {
                $this->bersihkanDetailLab($terkunci, $detail->pluck('id')->all());

                return null;
            }

            $tagihan = $this->tagihan($terkunci, 'lab');
            // Permintaan baru setelah tagihan lunas ditolak; pembayaran parsial tetap boleh menambah baris baru.
            $this->pastikanBisaDisusunUlang($tagihan);

            foreach ($detail as $baris) {
                $this->simpanDetail($tagihan, [
                    'komponen' => 'lab',
                    'referensi_tipe' => 'lab_permintaan_detail',
                    'referensi_id' => $baris->id,
                    'deskripsi' => $baris->pemeriksaanLab?->nama ?? 'Pemeriksaan lab',
                    'harga_satuan' => $baris->tarif,
                ]);
            }

            TagihanDetail::where('tagihan_id', $tagihan->id)
                ->where('komponen', 'lab')
                ->whereNotIn('referensi_id', $detail->pluck('id')->all())
                ->delete();

            $this->hitungTotal($tagihan);

            return $tagihan->refresh();
        });
    }

    /**
     * Tagihan radiologi dibuat hanya setelah semua permintaan radiologi kunjungan terkunci.
     */
    public function susunRadiologi(Kunjungan $kunjungan): ?Tagihan
    {
        return DB::transaction(function () use ($kunjungan) {
            $terkunci = Kunjungan::whereKey($kunjungan->id)->lockForUpdate()->firstOrFail();

            $permintaan = $terkunci->permintaanRadiologi()
                ->where('status', '!=', 'batal')
                ->lockForUpdate()
                ->get(['id', 'dikunci', 'status']);

            if ($permintaan->isEmpty()) {
                $this->hapusTagihanRadiologi($terkunci);

                return null;
            }

            $detail = PermintaanDetailRadiologi::whereIn('permintaan_id', $permintaan->where('dikunci', true)->pluck('id'))
                ->with('radiologi')
                ->get();

            if ($permintaan->contains(fn ($baris) => ! $baris->dikunci)) {
                $this->bersihkanDetailRadiologi($terkunci, $detail->pluck('id')->all());

                return null;
            }

            $tagihan = $this->tagihan($terkunci, 'radiologi');
            $this->pastikanBisaDisusunUlang($tagihan);

            foreach ($detail as $baris) {
                $this->simpanDetail($tagihan, [
                    'komponen' => 'radiologi',
                    'referensi_tipe' => 'rad_permintaan_detail',
                    'referensi_id' => $baris->id,
                    'deskripsi' => $baris->radiologi?->nama ?? 'Pemeriksaan radiologi',
                    'harga_satuan' => $baris->tarif,
                ]);
            }

            TagihanDetail::where('tagihan_id', $tagihan->id)
                ->where('komponen', 'radiologi')
                ->whereNotIn('referensi_id', $detail->pluck('id')->all())
                ->delete();

            $this->hitungTotal($tagihan);

            return $tagihan->refresh();
        });
    }

    /**
     * @param  array{komponen: string, referensi_tipe?: ?string, referensi_id?: ?int, deskripsi: string, jumlah?: int|float|string, harga_satuan: int|float|string}  $data
     */
    public function tambahDetail(Tagihan $tagihan, array $data): TagihanDetail
    {
        return DB::transaction(function () use ($tagihan, $data) {
            $terkunci = Tagihan::whereKey($tagihan->id)->lockForUpdate()->firstOrFail();
            $this->pastikanBelumLunas($terkunci);

            $detail = $this->simpanDetail($terkunci, $data);
            $this->hitungTotal($terkunci);

            return $detail->refresh();
        });
    }

    public function batalkan(Tagihan $tagihan, User $oleh, string $alasan): Tagihan
    {
        return DB::transaction(function () use ($tagihan, $oleh, $alasan) {
            if ($tagihan->penjualan_umum_id !== null) {
                PenjualanUmum::whereKey($tagihan->penjualan_umum_id)->lockForUpdate()->first();
            }

            $terkunci = Tagihan::whereKey($tagihan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status === 'lunas') {
                throw new DataTerkunciException('Tagihan sudah lunas dan tidak dapat dibatalkan.');
            }

            if ($terkunci->status === 'batal') {
                throw new InvalidArgumentException('Tagihan sudah dibatalkan.');
            }

            if ($terkunci->pembayaran()->exists()) {
                throw new InvalidArgumentException('Tagihan yang sudah memiliki pembayaran tidak dapat dibatalkan.');
            }

            $alasan = trim($alasan);

            if ($alasan === '') {
                throw new InvalidArgumentException('Alasan pembatalan wajib diisi.');
            }

            $terkunci->update(['status' => 'batal']);

            if ($terkunci->penjualan_umum_id !== null) {
                PenjualanUmum::whereKey($terkunci->penjualan_umum_id)->update(['status' => 'batal']);
            }

            LogAktivitas::catat($oleh, 'batalkan_tagihan', 'bil_tagihan', $terkunci->id, [
                'alasan' => $alasan,
                'total' => (string) $terkunci->total,
            ]);

            return $terkunci->refresh();
        }, 3);
    }

    /**
     * @return array{dibayar: string, sisa: string}
     */
    public function ringkasanBayar(Tagihan $tagihan): array
    {
        $dibayar = bcadd((string) $tagihan->pembayaran->sum('jumlah_bayar'), '0', 2);

        return ['dibayar' => $dibayar, 'sisa' => bcsub((string) $tagihan->total, $dibayar, 2)];
    }

    public function lunas(Tagihan $tagihan): bool
    {
        if ($tagihan->status === 'lunas') {
            return true;
        }

        $dibayar = $tagihan->pembayaran()->sum('jumlah_bayar') ?: '0';

        return bccomp((string) $dibayar, (string) $tagihan->total, 2) >= 0;
    }

    private function hapusTagihanLab(Kunjungan $kunjungan): void
    {
        $tagihan = Tagihan::where(['kunjungan_id' => $kunjungan->id, 'jenis' => 'lab'])->lockForUpdate()->first();

        if ($tagihan === null || $tagihan->status === 'batal') {
            return;
        }

        $this->pastikanBelumLunas($tagihan);
        TagihanDetail::where('tagihan_id', $tagihan->id)->delete();
        $tagihan->delete();
    }

    /** @param  array<int, int>  $idDetail */
    private function bersihkanDetailLab(Kunjungan $kunjungan, array $idDetail): void
    {
        $tagihan = Tagihan::where(['kunjungan_id' => $kunjungan->id, 'jenis' => 'lab'])
            ->lockForUpdate()
            ->first();

        if ($tagihan === null || $tagihan->status === 'lunas' || $tagihan->status === 'batal' || $tagihan->pembayaran()->exists()) {
            return;
        }

        TagihanDetail::where('tagihan_id', $tagihan->id)
            ->where('komponen', 'lab')
            ->when($idDetail !== [], fn ($query) => $query->whereNotIn('referensi_id', $idDetail))
            ->delete();

        $this->hitungTotal($tagihan);
    }

    private function hapusTagihanRadiologi(Kunjungan $kunjungan): void
    {
        $tagihan = Tagihan::where(['kunjungan_id' => $kunjungan->id, 'jenis' => 'radiologi'])->lockForUpdate()->first();

        if ($tagihan === null || $tagihan->status === 'batal') {
            return;
        }

        $this->pastikanBelumLunas($tagihan);
        TagihanDetail::where('tagihan_id', $tagihan->id)->delete();
        $tagihan->delete();
    }

    /** @param  array<int, int>  $idDetail */
    private function bersihkanDetailRadiologi(Kunjungan $kunjungan, array $idDetail): void
    {
        $tagihan = Tagihan::where(['kunjungan_id' => $kunjungan->id, 'jenis' => 'radiologi'])
            ->lockForUpdate()
            ->first();

        if ($tagihan === null || $tagihan->status === 'lunas' || $tagihan->status === 'batal' || $tagihan->pembayaran()->exists()) {
            return;
        }

        TagihanDetail::where('tagihan_id', $tagihan->id)
            ->where('komponen', 'radiologi')
            ->when($idDetail !== [], fn ($query) => $query->whereNotIn('referensi_id', $idDetail))
            ->delete();

        $this->hitungTotal($tagihan);
    }

    private function kunciSumber(Kunjungan|PenjualanUmum $sumber): Kunjungan|PenjualanUmum
    {
        $kelas = $sumber::class;

        return $kelas::whereKey($sumber->id)->lockForUpdate()->firstOrFail();
    }

    private function tagihan(Kunjungan|PenjualanUmum $sumber, string $jenis): Tagihan
    {
        $kunci = $sumber instanceof Kunjungan
            ? ['kunjungan_id' => $sumber->id, 'jenis' => $jenis]
            : ['penjualan_umum_id' => $sumber->id, 'jenis' => $jenis];

        $tagihan = Tagihan::where($kunci)->lockForUpdate()->first();
        $kunjunganId = $sumber instanceof PenjualanUmum ? $sumber->kunjungan_id : $sumber->id;

        if ($tagihan === null) {
            return Tagihan::create($kunci + [
                'kunjungan_id' => $kunjunganId,
                'no_tagihan' => $this->nomorTagihan(),
                'subtotal' => '0',
                'diskon' => '0',
                'total' => '0',
                'status' => 'belum_bayar',
            ]);
        }

        if ($kunjunganId !== null && (int) $tagihan->kunjungan_id !== (int) $kunjunganId) {
            $tagihan->update(['kunjungan_id' => $kunjunganId]);
        }

        return $tagihan;
    }

    /**
     * @param  array{komponen: string, referensi_tipe?: ?string, referensi_id?: ?int, deskripsi: string, jumlah?: int|float|string, harga_satuan: int|float|string}  $data
     */
    private function simpanDetail(Tagihan $tagihan, array $data): TagihanDetail
    {
        $jumlah = (string) ($data['jumlah'] ?? '1');
        $harga = bcadd((string) $data['harga_satuan'], '0', 2);

        $kunci = [
            'tagihan_id' => $tagihan->id,
            'komponen' => $data['komponen'],
        ];

        if (! in_array($data['komponen'], ['uang_kopi', 'simpanan'], true)) {
            $kunci['referensi_tipe'] = $data['referensi_tipe'] ?? null;
            $kunci['referensi_id'] = $data['referensi_id'] ?? null;
        }

        $subtotal = bcmul($jumlah, $harga, 6);

        return TagihanDetail::updateOrCreate(
            $kunci,
            [
                'deskripsi' => $data['deskripsi'],
                'jumlah' => $jumlah,
                'harga_satuan' => $harga,
                'subtotal' => bccomp($subtotal, '0', 6) < 0
                    ? bcsub($subtotal, '0.005', 2)
                    : bcadd($subtotal, '0.005', 2),
            ],
        );
    }

    private function detailSekali(Tagihan $tagihan, string $komponen, string $deskripsi, string $harga): TagihanDetail
    {
        return TagihanDetail::firstOrCreate(
            ['tagihan_id' => $tagihan->id, 'komponen' => $komponen],
            [
                'referensi_tipe' => 'tagihan',
                'referensi_id' => $tagihan->id,
                'deskripsi' => $deskripsi,
                'jumlah' => '1',
                'harga_satuan' => bcadd($harga, '0', 2),
                'subtotal' => bcadd($harga, '0', 2),
            ],
        );
    }

    private function hitungTotal(Tagihan $tagihan): void
    {
        $subtotal = bcadd((string) $tagihan->tagihanDetail()->sum('subtotal'), '0', 2);
        $total = bcsub($subtotal, (string) $tagihan->diskon, 2);

        $tagihan->update(['subtotal' => $subtotal, 'total' => $total]);
    }

    /**
     * Penyusunan ulang lab/radiologi: boleh menambah baris baru walau sudah
     * ada pembayaran parsial; hanya status final yang menolak.
     */
    private function pastikanBisaDisusunUlang(Tagihan $tagihan): void
    {
        if ($tagihan->status === 'batal') {
            throw new DataTerkunciException('Tagihan yang sudah dibatalkan tidak dapat disusun ulang.');
        }

        if ($tagihan->status === 'lunas') {
            throw new DataTerkunciException('Tagihan yang sudah lunas tidak dapat disusun ulang.');
        }
    }

    private function pastikanBelumLunas(Tagihan $tagihan): void
    {
        if ($tagihan->status === 'batal') {
            throw new DataTerkunciException('Tagihan yang sudah dibatalkan tidak dapat disusun ulang.');
        }

        // Tagihan kosong bertotal 0 tidak dianggap terkunci sampai ada pembayaran nyata.
        if ($tagihan->status === 'lunas' || $tagihan->pembayaran()->exists()) {
            throw new DataTerkunciException('Tagihan yang sudah lunas tidak dapat disusun ulang.');
        }
    }

    private function nilaiPengaturan(string $kunci): string
    {
        $nilai = Pengaturan::where('kunci', $kunci)->value('nilai');

        return $nilai === null ? '0' : (string) $nilai;
    }

    private function nomorTagihan(): string
    {
        $tanggal = now()->format('Ymd');

        Pengaturan::firstOrCreate(
            ['kunci' => 'no_tagihan_terakhir'],
            ['nilai' => '0', 'keterangan' => 'Nomor tagihan terakhir', 'created_at' => now(), 'updated_at' => now()],
        );
        $penghitung = Pengaturan::where('kunci', 'no_tagihan_terakhir')->lockForUpdate()->first();
        [$tanggalTerakhir, $nomorTerakhir] = array_pad(explode(':', (string) $penghitung->nilai, 2), 2, '0');
        $nomor = $tanggalTerakhir === $tanggal ? ((int) $nomorTerakhir) + 1 : 1;
        $penghitung->update(['nilai' => "{$tanggal}:{$nomor}"]);

        return sprintf('TG-%s-%04d', $tanggal, $nomor);
    }
}
