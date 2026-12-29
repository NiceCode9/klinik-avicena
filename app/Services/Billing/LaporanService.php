<?php

namespace App\Services\Billing;

use App\Models\Apotek\PembayaranSupplier;
use App\Models\Apotek\Penerimaan;
use App\Models\Billing\Tagihan;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LaporanService
{
    /**
     * @return Collection<int, array{shift_id: int, kasir_id: int, kasir: string, metode: string, dibuka: string, ditutup: ?string, jumlah: string}>
     */
    public function rekapShift(CarbonInterface $dari, CarbonInterface $sampai, ?int $shiftId = null): Collection
    {
        $awal = Carbon::instance($dari)->startOfDay();
        $akhir = Carbon::instance($sampai)->endOfDay();

        return DB::table('bil_pembayaran as p')
            ->join('bil_shift as s', 's.id', '=', 'p.shift_id')
            ->leftJoin('sys_pengguna as u', 'u.id', '=', 'p.kasir_id')
            ->leftJoin('mtr_metode_bayar as m', 'm.id', '=', 'p.metode_bayar_id')
            ->whereBetween('p.dibayar_pada', [$awal, $akhir])
            ->when($shiftId !== null, fn ($query) => $query->where('p.shift_id', $shiftId))
            ->groupBy('p.shift_id', 'p.kasir_id', 'u.nama', 'm.nama', 's.dibuka_pada', 's.ditutup_pada')
            ->orderBy('s.dibuka_pada')
            ->orderBy('m.nama')
            ->selectRaw("p.shift_id, p.kasir_id, COALESCE(u.nama, '-') as kasir, COALESCE(m.nama, '-') as metode, s.dibuka_pada, s.ditutup_pada, SUM(p.jumlah_bayar - p.kembalian) as jumlah")
            ->get()
            ->map(fn (object $baris) => [
                'shift_id' => $baris->shift_id,
                'kasir_id' => $baris->kasir_id,
                'kasir' => $baris->kasir,
                'metode' => $baris->metode,
                'dibuka' => $baris->dibuka_pada === null ? '-' : Carbon::parse($baris->dibuka_pada)->format('d-m-Y H:i'),
                'ditutup' => $baris->ditutup_pada === null ? null : Carbon::parse($baris->ditutup_pada)->format('d-m-Y H:i'),
                'jumlah' => $baris->jumlah,
            ]);
    }

    /**
     * @return array{sumber: Collection<string, array{pendapatan: string, hpp: string, laba: string}>, golongan: Collection<int, array{golongan: string, pendapatan: string, hpp: string, laba: string}>, neto: array{pendapatan: string, hpp: string, laba: string}, dibatalkan: string, belum_dibayar: string, ada_data: bool}
     */
    public function penjualanApotek(CarbonInterface $dari, CarbonInterface $sampai): array
    {
        $awal = Carbon::instance($dari)->startOfDay();
        $akhir = Carbon::instance($sampai)->endOfDay();
        $dariTanggal = $awal->toDateString();
        $sampaiTanggal = $akhir->toDateString();
        $hpp = 'b.harga_beli * (1 + COALESCE(pn.ppn_persen, 0) / 100)';

        // Join mentah sengaja tidak memfilter deleted_at: baris historis obat/penerimaan tetap dihitung.
        $resep = DB::table('apt_pengeluaran_resep as pr')
            ->join('erm_resep_item as ri', 'ri.id', '=', 'pr.resep_item_id')
            ->join('erm_resep as r', 'r.id', '=', 'ri.resep_id')
            ->join('erm_pemeriksaan as e', 'e.id', '=', 'r.pemeriksaan_id')
            ->join('reg_kunjungan as k', 'k.id', '=', 'e.kunjungan_id')
            ->join('apt_stok_batch as b', 'b.id', '=', 'pr.stok_batch_id')
            ->join('mtr_obat as o', 'o.id', '=', 'pr.obat_id')
            ->leftJoin('apt_penerimaan_detail as pd', 'pd.id', '=', 'b.penerimaan_detail_id')
            ->leftJoin('apt_penerimaan as pn', 'pn.id', '=', 'pd.penerimaan_id')
            ->whereBetween('r.diserahkan_pada', [$awal, $akhir])
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('bil_tagihan as t')
                ->whereColumn('t.kunjungan_id', 'k.id')
                ->where('t.jenis', 'farmasi')
                ->where('t.status', 'batal'))
            ->selectRaw("'poli' as sumber, o.golongan as golongan, pr.jumlah * pr.harga_jual_satuan as pendapatan, pr.jumlah * {$hpp} as hpp");

        $umum = DB::table('apt_penjualan_umum_detail as d')
            ->join('apt_penjualan_umum as pu', 'pu.id', '=', 'd.penjualan_id')
            ->join('apt_stok_batch as b', 'b.id', '=', 'd.stok_batch_id')
            ->join('mtr_obat as o', 'o.id', '=', 'd.obat_id')
            ->leftJoin('apt_penerimaan_detail as pd', 'pd.id', '=', 'b.penerimaan_detail_id')
            ->leftJoin('apt_penerimaan as pn', 'pn.id', '=', 'pd.penerimaan_id')
            ->whereBetween('pu.tanggal', [$dariTanggal, $sampaiTanggal])
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('bil_tagihan as t')
                ->whereColumn('t.penjualan_umum_id', 'pu.id')
                ->where('t.jenis', 'farmasi')
                ->where('t.status', 'batal'))
            ->selectRaw("'umum' as sumber, o.golongan as golongan, d.subtotal as pendapatan, d.jumlah * {$hpp} as hpp");

        $retur = DB::table('apt_retur_pasien_detail as rd')
            ->join('apt_retur_pasien as rt', 'rt.id', '=', 'rd.retur_id')
            ->join('apt_stok_batch as b', 'b.id', '=', 'rd.stok_batch_id')
            ->join('mtr_obat as o', 'o.id', '=', 'rd.obat_id')
            ->leftJoin('apt_penerimaan_detail as pd', 'pd.id', '=', 'b.penerimaan_detail_id')
            ->leftJoin('apt_penerimaan as pn', 'pn.id', '=', 'pd.penerimaan_id')
            ->leftJoin('erm_resep as rr', 'rr.id', '=', 'rt.resep_id')
            ->leftJoin('erm_pemeriksaan as re', 're.id', '=', 'rr.pemeriksaan_id')
            ->leftJoin('bil_tagihan as tr', fn ($join) => $join
                ->on('tr.kunjungan_id', '=', 're.kunjungan_id')
                ->where('tr.jenis', '=', 'farmasi'))
            ->leftJoin('bil_tagihan as tp', fn ($join) => $join
                ->on('tp.penjualan_umum_id', '=', 'rt.penjualan_id')
                ->where('tp.jenis', '=', 'farmasi'))
            ->whereNotNull('rt.disetujui_oleh')
            ->whereBetween('rt.tanggal', [$dariTanggal, $sampaiTanggal])
            ->whereRaw("COALESCE(tr.status, tp.status, '') <> 'batal'")
            ->selectRaw("'retur' as sumber, o.golongan as golongan, -rd.nilai_kembali as pendapatan, -rd.jumlah * {$hpp} as hpp");

        $jasa = DB::table('bil_tagihan_detail as td')
            ->join('bil_tagihan as t', 't.id', '=', 'td.tagihan_id')
            ->join('erm_resep_item as ri', fn ($join) => $join
                ->on('ri.id', '=', 'td.referensi_id')
                ->where('td.referensi_tipe', '=', 'erm_resep_item'))
            ->join('erm_resep as r', 'r.id', '=', 'ri.resep_id')
            ->whereIn('td.komponen', ['jasa_racik', 'embalase'])
            ->where('t.jenis', 'farmasi')
            ->where('t.status', '!=', 'batal')
            ->whereBetween('r.diserahkan_pada', [$awal, $akhir])
            ->selectRaw("'jasa' as sumber, 'jasa' as golongan, td.subtotal as pendapatan, 0 as hpp");

        $union = $resep->unionAll($umum)->unionAll($retur)->unionAll($jasa);
        $baris = DB::query()->fromSub($union, 'baris');

        $perSumber = (clone $baris)
            ->selectRaw('sumber, ROUND(SUM(pendapatan), 2) as pendapatan, ROUND(SUM(hpp), 2) as hpp')
            ->groupBy('sumber')
            ->get();

        $perGolongan = (clone $baris)
            ->where('golongan', '!=', 'jasa')
            ->selectRaw('golongan, ROUND(SUM(pendapatan), 2) as pendapatan, ROUND(SUM(hpp), 2) as hpp')
            ->groupBy('golongan')
            ->orderBy('golongan')
            ->get();

        $sumber = collect(['poli', 'umum', 'retur', 'jasa'])->mapWithKeys(function (string $kunci) use ($perSumber) {
            $baris = $perSumber->firstWhere('sumber', $kunci);
            $pendapatan = $this->dua($baris?->pendapatan);
            $hpp = $this->dua($baris?->hpp);

            return [$kunci => [
                'pendapatan' => $pendapatan,
                'hpp' => $hpp,
                'laba' => bcsub($pendapatan, $hpp, 2),
            ]];
        });

        $neto = ['pendapatan' => '0.00', 'hpp' => '0.00', 'laba' => '0.00'];

        foreach ($sumber as $barisSumber) {
            $neto['pendapatan'] = bcadd($neto['pendapatan'], $barisSumber['pendapatan'], 2);
            $neto['hpp'] = bcadd($neto['hpp'], $barisSumber['hpp'], 2);
        }

        $neto['laba'] = bcsub($neto['pendapatan'], $neto['hpp'], 2);

        $golongan = $perGolongan->map(function (object $baris) {
            $pendapatan = $this->dua($baris->pendapatan);
            $hpp = $this->dua($baris->hpp);

            return [
                'golongan' => $baris->golongan,
                'pendapatan' => $pendapatan,
                'hpp' => $hpp,
                'laba' => bcsub($pendapatan, $hpp, 2),
            ];
        })->values();

        // shortcut: tanggal pembatalan memakai updated_at tagihan karena status batal final; tambah kolom bila butuh tanggal pasti.
        $dibatalkan = $this->dua(Tagihan::query()
            ->where('jenis', 'farmasi')
            ->where('status', 'batal')
            ->whereBetween('updated_at', [$awal, $akhir])
            ->sum('total'));

        $dibayar = DB::table('bil_pembayaran')
            ->selectRaw('tagihan_id, SUM(jumlah_bayar - kembalian) as dibayar')
            ->groupBy('tagihan_id');

        $belumDibayar = $this->dua(DB::table('bil_tagihan as t')
            ->leftJoinSub($dibayar, 'p', 'p.tagihan_id', '=', 't.id')
            ->where('t.jenis', 'farmasi')
            ->where('t.status', 'belum_bayar')
            ->whereBetween('t.created_at', [$awal, $akhir])
            ->selectRaw('SUM(t.total - COALESCE(p.dibayar, 0)) as sisa')
            ->value('sisa'));

        $adaData = $perSumber->isNotEmpty()
            || bccomp($dibatalkan, '0', 2) !== 0
            || bccomp($belumDibayar, '0', 2) !== 0;

        return [
            'sumber' => $sumber,
            'golongan' => $golongan,
            'neto' => $neto,
            'dibatalkan' => $dibatalkan,
            'belum_dibayar' => $belumDibayar,
            'ada_data' => $adaData,
        ];
    }

    /**
     * Rincian transaksi penjualan untuk export: baris-baris di balik ringkasan
     * `penjualanApotek()` dengan filter pengecualian batal yang sama persis.
     *
     * @return Collection<int, array{tanggal: string, sumber: string, golongan: ?string, no_dokumen: string, pasien_pembeli: string, obat: string, jumlah: string, harga_satuan: ?string, pendapatan: string, hpp: string, laba: string}>
     */
    public function penjualanDetail(CarbonInterface $dari, CarbonInterface $sampai): Collection
    {
        $awal = Carbon::instance($dari)->startOfDay();
        $akhir = Carbon::instance($sampai)->endOfDay();
        $dariTanggal = $awal->toDateString();
        $sampaiTanggal = $akhir->toDateString();
        $hpp = 'b.harga_beli * (1 + COALESCE(pn.ppn_persen, 0) / 100)';

        $resep = DB::table('apt_pengeluaran_resep as pr')
            ->join('erm_resep_item as ri', 'ri.id', '=', 'pr.resep_item_id')
            ->join('erm_resep as r', 'r.id', '=', 'ri.resep_id')
            ->join('erm_pemeriksaan as e', 'e.id', '=', 'r.pemeriksaan_id')
            ->join('reg_kunjungan as k', 'k.id', '=', 'e.kunjungan_id')
            ->join('apt_stok_batch as b', 'b.id', '=', 'pr.stok_batch_id')
            ->join('mtr_obat as o', 'o.id', '=', 'pr.obat_id')
            ->leftJoin('apt_penerimaan_detail as pd', 'pd.id', '=', 'b.penerimaan_detail_id')
            ->leftJoin('apt_penerimaan as pn', 'pn.id', '=', 'pd.penerimaan_id')
            ->leftJoin('mtr_pasien as ps', 'ps.id', '=', 'k.pasien_id')
            ->whereBetween('r.diserahkan_pada', [$awal, $akhir])
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('bil_tagihan as t')
                ->whereColumn('t.kunjungan_id', 'k.id')
                ->where('t.jenis', 'farmasi')
                ->where('t.status', 'batal'))
            ->selectRaw("DATE(r.diserahkan_pada) as tanggal, 'poli' as sumber, o.golongan as golongan, r.no_resep as no_dokumen, COALESCE(ps.nama_lengkap, '-') as pasien_pembeli, o.nama as obat, pr.jumlah as jumlah, pr.harga_jual_satuan as harga_satuan, pr.jumlah * pr.harga_jual_satuan as pendapatan, pr.jumlah * {$hpp} as hpp, pr.id as sort_id, NULL as asal_resep_id");

        $umum = DB::table('apt_penjualan_umum_detail as d')
            ->join('apt_penjualan_umum as pu', 'pu.id', '=', 'd.penjualan_id')
            ->join('apt_stok_batch as b', 'b.id', '=', 'd.stok_batch_id')
            ->join('mtr_obat as o', 'o.id', '=', 'd.obat_id')
            ->leftJoin('apt_penerimaan_detail as pd', 'pd.id', '=', 'b.penerimaan_detail_id')
            ->leftJoin('apt_penerimaan as pn', 'pn.id', '=', 'pd.penerimaan_id')
            ->leftJoin('mtr_pasien as ps', 'ps.id', '=', 'pu.pasien_id')
            ->whereBetween('pu.tanggal', [$dariTanggal, $sampaiTanggal])
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('bil_tagihan as t')
                ->whereColumn('t.penjualan_umum_id', 'pu.id')
                ->where('t.jenis', 'farmasi')
                ->where('t.status', 'batal'))
            ->selectRaw("pu.tanggal as tanggal, 'umum' as sumber, o.golongan as golongan, pu.no_penjualan as no_dokumen, COALESCE(ps.nama_lengkap, pu.nama_pembeli, '-') as pasien_pembeli, o.nama as obat, d.jumlah as jumlah, d.harga_satuan as harga_satuan, d.subtotal as pendapatan, d.jumlah * {$hpp} as hpp, d.id as sort_id, NULL as asal_resep_id");

        $retur = DB::table('apt_retur_pasien_detail as rd')
            ->join('apt_retur_pasien as rt', 'rt.id', '=', 'rd.retur_id')
            ->join('apt_stok_batch as b', 'b.id', '=', 'rd.stok_batch_id')
            ->join('mtr_obat as o', 'o.id', '=', 'rd.obat_id')
            ->leftJoin('apt_penerimaan_detail as pd', 'pd.id', '=', 'b.penerimaan_detail_id')
            ->leftJoin('apt_penerimaan as pn', 'pn.id', '=', 'pd.penerimaan_id')
            ->leftJoin('erm_resep as rr', 'rr.id', '=', 'rt.resep_id')
            ->leftJoin('erm_pemeriksaan as re', 're.id', '=', 'rr.pemeriksaan_id')
            ->leftJoin('bil_tagihan as tr', fn ($join) => $join
                ->on('tr.kunjungan_id', '=', 're.kunjungan_id')
                ->where('tr.jenis', '=', 'farmasi'))
            ->leftJoin('bil_tagihan as tp', fn ($join) => $join
                ->on('tp.penjualan_umum_id', '=', 'rt.penjualan_id')
                ->where('tp.jenis', '=', 'farmasi'))
            ->leftJoin('mtr_pasien as ps', 'ps.id', '=', 'rt.pasien_id')
            ->whereNotNull('rt.disetujui_oleh')
            ->whereBetween('rt.tanggal', [$dariTanggal, $sampaiTanggal])
            ->whereRaw("COALESCE(tr.status, tp.status, '') <> 'batal'")
            ->selectRaw("rt.tanggal as tanggal, 'retur' as sumber, o.golongan as golongan, rt.no_retur as no_dokumen, COALESCE(ps.nama_lengkap, '-') as pasien_pembeli, o.nama as obat, rd.jumlah as jumlah, CASE WHEN rd.jumlah > 0 THEN rd.nilai_kembali / rd.jumlah END as harga_satuan, -rd.nilai_kembali as pendapatan, -rd.jumlah * {$hpp} as hpp, rd.id as sort_id, rt.resep_id as asal_resep_id");

        $jasa = DB::table('bil_tagihan_detail as td')
            ->join('bil_tagihan as t', 't.id', '=', 'td.tagihan_id')
            ->join('erm_resep_item as ri', fn ($join) => $join
                ->on('ri.id', '=', 'td.referensi_id')
                ->where('td.referensi_tipe', '=', 'erm_resep_item'))
            ->join('erm_resep as r', 'r.id', '=', 'ri.resep_id')
            ->join('erm_pemeriksaan as e', 'e.id', '=', 'r.pemeriksaan_id')
            ->join('reg_kunjungan as k', 'k.id', '=', 'e.kunjungan_id')
            ->leftJoin('mtr_pasien as ps', 'ps.id', '=', 'k.pasien_id')
            ->whereIn('td.komponen', ['jasa_racik', 'embalase'])
            ->where('t.jenis', 'farmasi')
            ->where('t.status', '!=', 'batal')
            ->whereBetween('r.diserahkan_pada', [$awal, $akhir])
            ->selectRaw("DATE(r.diserahkan_pada) as tanggal, 'jasa' as sumber, NULL as golongan, r.no_resep as no_dokumen, COALESCE(ps.nama_lengkap, '-') as pasien_pembeli, CASE td.komponen WHEN 'jasa_racik' THEN 'Jasa Racik' ELSE 'Embalase' END as obat, 1 as jumlah, NULL as harga_satuan, td.subtotal as pendapatan, 0 as hpp, td.id as sort_id, NULL as asal_resep_id");

        $union = $resep->unionAll($umum)->unionAll($retur)->unionAll($jasa);

        return DB::query()->fromSub($union, 'baris')
            ->orderByRaw("FIELD(sumber, 'poli', 'umum', 'jasa', 'retur')")
            ->orderBy('tanggal')
            ->orderBy('sort_id')
            ->get()
            ->map(function (object $baris) {
                // Presisi mentah dipertahankan (skala 6) agar jumlah rincian
                // saat dibulatkan sekali di akhir cocok dengan ROUND(SUM) ringkasan.
                $pendapatan = bcadd((string) $baris->pendapatan, '0', 6);
                $hpp = bcadd((string) $baris->hpp, '0', 6);

                return [
                    'tanggal' => (string) $baris->tanggal,
                    'sumber' => (string) $baris->sumber,
                    'asal' => (string) $baris->sumber === 'retur'
                        ? (! empty($baris->asal_resep_id) ? 'poli' : 'umum')
                        : (string) $baris->sumber,
                    'golongan' => $baris->golongan,
                    'no_dokumen' => (string) $baris->no_dokumen,
                    'pasien_pembeli' => (string) $baris->pasien_pembeli,
                    'obat' => (string) $baris->obat,
                    'jumlah' => bcadd((string) $baris->jumlah, '0', 3),
                    'harga_satuan' => $baris->harga_satuan === null ? null : $this->dua($baris->harga_satuan),
                    'pendapatan' => $pendapatan,
                    'hpp' => $hpp,
                    'laba' => bcsub($pendapatan, $hpp, 6),
                ];
            })->values();
    }

    /**
     * Agregasi jasa racik dan embalase per nomor resep untuk sheet Jasa export.
     *
     * @return Collection<int, array{tanggal: string, no_resep: string, pasien: string, jasa_racik: string, embalase: string, total: string}>
     */
    public function penjualanJasaPerResep(CarbonInterface $dari, CarbonInterface $sampai): Collection
    {
        $awal = Carbon::instance($dari)->startOfDay();
        $akhir = Carbon::instance($sampai)->endOfDay();

        return DB::table('bil_tagihan_detail as td')
            ->join('bil_tagihan as t', 't.id', '=', 'td.tagihan_id')
            ->join('erm_resep_item as ri', fn ($join) => $join
                ->on('ri.id', '=', 'td.referensi_id')
                ->where('td.referensi_tipe', '=', 'erm_resep_item'))
            ->join('erm_resep as r', 'r.id', '=', 'ri.resep_id')
            ->join('erm_pemeriksaan as e', 'e.id', '=', 'r.pemeriksaan_id')
            ->join('reg_kunjungan as k', 'k.id', '=', 'e.kunjungan_id')
            ->leftJoin('mtr_pasien as ps', 'ps.id', '=', 'k.pasien_id')
            ->whereIn('td.komponen', ['jasa_racik', 'embalase'])
            ->where('t.jenis', 'farmasi')
            ->where('t.status', '!=', 'batal')
            ->whereBetween('r.diserahkan_pada', [$awal, $akhir])
            ->groupBy('r.id', 'r.no_resep', 'r.diserahkan_pada', 'ps.nama_lengkap')
            ->selectRaw("DATE(r.diserahkan_pada) as tanggal, r.no_resep, COALESCE(ps.nama_lengkap, '-') as pasien, ROUND(SUM(CASE WHEN td.komponen = 'jasa_racik' THEN td.subtotal ELSE 0 END), 2) as jasa_racik, ROUND(SUM(CASE WHEN td.komponen = 'embalase' THEN td.subtotal ELSE 0 END), 2) as embalase, ROUND(SUM(td.subtotal), 2) as total")
            ->orderBy('tanggal')
            ->orderBy('r.id')
            ->get()
            ->map(fn (object $baris) => [
                'tanggal' => (string) $baris->tanggal,
                'no_resep' => (string) $baris->no_resep,
                'pasien' => (string) $baris->pasien,
                'jasa_racik' => $this->dua($baris->jasa_racik),
                'embalase' => $this->dua($baris->embalase),
                'total' => $this->dua($baris->total),
            ])->values();
    }

    /**
     * Rincian faktur pembelian untuk export: posisi terbayar dan kredit dibatasi
     * sampai akhir rentang (`tanggal_bayar` / penerimaan retur).
     *
     * @return Collection<int, array{supplier_id: int, supplier: string, tanggal_faktur: string, no_faktur: string, total: string, terbayar: string, kredit: string, sisa: string}>
     */
    public function pembelianDetail(CarbonInterface $dari, CarbonInterface $sampai): Collection
    {
        $awal = Carbon::instance($dari)->startOfDay();
        $akhir = Carbon::instance($sampai)->endOfDay();

        $faktur = Penerimaan::with(['supplier' => fn ($query) => $query->withTrashed()])
            ->where('status', 'aktif')
            ->whereBetween('tanggal_faktur', [$awal->toDateString(), $akhir->toDateString()])
            ->orderBy('id')
            ->get();

        $terbayarMap = PembayaranSupplier::whereIn('penerimaan_id', $faktur->pluck('id'))
            ->where('status', 'aktif')
            ->whereDate('tanggal_bayar', '<=', $akhir->toDateString())
            ->groupBy('penerimaan_id')
            ->selectRaw('penerimaan_id, SUM(jumlah_bayar) as total')
            ->pluck('total', 'penerimaan_id');

        return $faktur->map(function (Penerimaan $item) use ($akhir, $terbayarMap) {
            $total = bcadd((string) $item->total, '0', 2);
            $terbayar = bcadd((string) ($terbayarMap[$item->id] ?? '0'), '0', 2);
            $kredit = $item->kreditReturSampai($akhir);

            return [
                'id' => (int) $item->id,
                'supplier_id' => (int) $item->supplier_id,
                'supplier' => $item->supplier?->nama ?? '-',
                'tanggal_faktur' => $item->tanggal_faktur->toDateString(),
                'no_faktur' => $item->no_faktur,
                'total' => $total,
                'terbayar' => $terbayar,
                'kredit' => $kredit,
                'sisa' => bcsub(bcsub($total, $terbayar, 2), $kredit, 2),
            ];
        })->sortBy([
            ['supplier', 'asc'],
            ['tanggal_faktur', 'asc'],
            ['id', 'asc'],
        ])->values();
    }

    /**
     * Rekap pembelian per supplier untuk tutup buku: posisi terbayar dan kredit
     * dibatasi sampai akhir rentang (`tanggal_bayar` / penerimaan retur).
     *
     * @return array{baris: Collection<int, array{supplier: string, jumlah_faktur: int, total: string, terbayar: string, kredit: string, sisa: string}>, total: array{jumlah_faktur: int, total: string, terbayar: string, kredit: string, sisa: string}}
     */
    public function pembelianPerSupplier(CarbonInterface $dari, CarbonInterface $sampai): array
    {
        return $this->pembelianPerSupplierDariDetail($this->pembelianDetail($dari, $sampai));
    }

    /**
     * Agregasi rekap per supplier dari rincian yang sudah dihitung sekali.
     *
     * @param  Collection<int, array{supplier_id: int, supplier: string, total: string, terbayar: string, kredit: string, sisa: string}>  $detail
     * @return array{baris: Collection<int, array{supplier: string, jumlah_faktur: int, total: string, terbayar: string, kredit: string, sisa: string}>, total: array{jumlah_faktur: int, total: string, terbayar: string, kredit: string, sisa: string}}
     */
    public function pembelianPerSupplierDariDetail(Collection $detail): array
    {
        $perSupplier = [];

        foreach ($detail as $item) {
            $kunci = $item['supplier_id'];

            $perSupplier[$kunci] ??= [
                'supplier' => $item['supplier'],
                'jumlah_faktur' => 0,
                'total' => '0.00',
                'terbayar' => '0.00',
                'kredit' => '0.00',
                'sisa' => '0.00',
            ];

            $perSupplier[$kunci]['jumlah_faktur']++;
            $perSupplier[$kunci]['total'] = bcadd($perSupplier[$kunci]['total'], $item['total'], 2);
            $perSupplier[$kunci]['terbayar'] = bcadd($perSupplier[$kunci]['terbayar'], $item['terbayar'], 2);
            $perSupplier[$kunci]['kredit'] = bcadd($perSupplier[$kunci]['kredit'], $item['kredit'], 2);
            $perSupplier[$kunci]['sisa'] = bcadd($perSupplier[$kunci]['sisa'], $item['sisa'], 2);
        }

        $baris = collect($perSupplier)->sortBy('supplier')->values();

        $total = ['jumlah_faktur' => 0, 'total' => '0.00', 'terbayar' => '0.00', 'kredit' => '0.00', 'sisa' => '0.00'];

        foreach ($baris as $row) {
            $total['jumlah_faktur'] += $row['jumlah_faktur'];
            $total['total'] = bcadd($total['total'], $row['total'], 2);
            $total['terbayar'] = bcadd($total['terbayar'], $row['terbayar'], 2);
            $total['kredit'] = bcadd($total['kredit'], $row['kredit'], 2);
            $total['sisa'] = bcadd($total['sisa'], $row['sisa'], 2);
        }

        return ['baris' => $baris, 'total' => $total];
    }

    /**
     * @return Collection<string, array{kategori: string, jumlah: string, baris: int}>
     */
    public function pendapatanLab(CarbonInterface $dari, CarbonInterface $sampai): Collection
    {
        $awal = Carbon::instance($dari)->startOfDay();
        $akhir = Carbon::instance($sampai)->endOfDay();

        return DB::table('bil_tagihan_detail as d')
            ->join('bil_tagihan as t', 't.id', '=', 'd.tagihan_id')
            ->join('lab_permintaan_detail as ld', 'ld.id', '=', 'd.referensi_id')
            ->join('mtr_pemeriksaan_lab as l', 'l.id', '=', 'ld.pemeriksaan_lab_id')
            ->where('t.jenis', 'lab')
            ->where('t.status', '!=', 'batal')
            ->where('d.komponen', 'lab')
            ->whereBetween('t.created_at', [$awal, $akhir])
            ->groupBy('l.kategori')
            ->orderBy('l.kategori')
            ->selectRaw('l.kategori, ROUND(SUM(d.subtotal), 2) as jumlah, COUNT(*) as baris')
            ->get()
            ->map(fn (object $baris) => [
                'kategori' => $baris->kategori,
                'jumlah' => $this->dua($baris->jumlah),
                'baris' => (int) $baris->baris,
            ])
            ->keyBy('kategori');
    }

    /**
     * @return Collection<string, array{kategori: string, jumlah: string, baris: int}>
     */
    public function pendapatanRadiologi(CarbonInterface $dari, CarbonInterface $sampai): Collection
    {
        $awal = Carbon::instance($dari)->startOfDay();
        $akhir = Carbon::instance($sampai)->endOfDay();

        return DB::table('bil_tagihan_detail as d')
            ->join('bil_tagihan as t', 't.id', '=', 'd.tagihan_id')
            ->join('rad_permintaan_detail as rd', 'rd.id', '=', 'd.referensi_id')
            ->join('mtr_radiologi as r', 'r.id', '=', 'rd.radiologi_id')
            ->where('t.jenis', 'radiologi')
            ->where('t.status', '!=', 'batal')
            ->where('d.komponen', 'radiologi')
            ->whereBetween('t.created_at', [$awal, $akhir])
            ->groupBy('r.bidang')
            ->orderBy('r.bidang')
            ->selectRaw('r.bidang, ROUND(SUM(d.subtotal), 2) as jumlah, COUNT(*) as baris')
            ->get()
            ->map(fn (object $baris) => [
                'kategori' => $baris->bidang ?: 'Lainnya',
                'jumlah' => $this->dua($baris->jumlah),
                'baris' => (int) $baris->baris,
            ])
            ->keyBy('kategori');
    }

    /**
     * Total kolom 'jumlah' dengan bcmath, agar tidak bergantung pada float.
     */
    public function total(Collection $baris): string
    {
        return $baris->reduce(fn (string $total, array $item) => bcadd($total, (string) $item['jumlah'], 2), '0.00');
    }

    private function dua(mixed $nilai): string
    {
        return bcadd((string) ($nilai ?? '0'), '0', 2);
    }
}
