@php
    $fmt = fn ($nilai) => number_format((float) $nilai, 0, ',', '.');
    $fmtQty = fn ($nilai) => rtrim(rtrim(number_format((float) $nilai, 3, ',', '.'), '0'), ',') ?: '0';
    $labelSumber = [
        'poli' => 'Poli',
        'umum' => 'Umum',
        'jasa' => 'Jasa & embalase',
        'retur' => 'Retur',
    ];
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Lap. Apotek</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        h2 { font-size: 13px; margin: 16px 0 6px; }
        p { margin: 2px 0; }
        table { border-collapse: collapse; width: 100%; margin-bottom: 10px; }
        th, td { border: 1px solid #999; padding: 3px 5px; }
        th { background: #eee; }
        .num { text-align: right; }
        .tutup { font-weight: bold; background: #f3f3f3; }
        thead { display: table-header-group; }
        tfoot { display: table-footer-group; }
    </style>
</head>
<body>
    <h1>LAPORAN APOTEK</h1>
    <p>Periode {{ $dari->format('d-m-Y') }} s/d {{ $sampai->format('d-m-Y') }} &middot; Dicetak {{ now()->format('d-m-Y H:i') }}</p>

    <h2>Ringkasan Penjualan</h2>
    <table>
        <thead>
            <tr><th>Sumber</th><th class="num">Pendapatan</th><th class="num">HPP</th><th class="num">Laba Kotor</th></tr>
        </thead>
        <tbody>
            @foreach (['poli' => 'Poli', 'umum' => 'Umum', 'jasa' => 'Jasa & embalase', 'retur' => 'Retur'] as $kunci => $label)
                <tr>
                    <td>{{ $label }}</td>
                    <td class="num">{{ $fmt($hasil['sumber'][$kunci]['pendapatan']) }}</td>
                    <td class="num">{{ $fmt($hasil['sumber'][$kunci]['hpp']) }}</td>
                    <td class="num">{{ $fmt($hasil['sumber'][$kunci]['laba']) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr class="tutup">
                <td>Neto</td>
                <td class="num">{{ $fmt($hasil['neto']['pendapatan']) }}</td>
                <td class="num">{{ $fmt($hasil['neto']['hpp']) }}</td>
                <td class="num">{{ $fmt($hasil['neto']['laba']) }}</td>
            </tr>
        </tfoot>
    </table>
    <p>Tagihan dibatalkan: {{ $fmt($hasil['dibatalkan']) }} &middot; Tagihan farmasi belum dibayar: {{ $fmt($hasil['belum_dibayar']) }}</p>

    <h2>Rincian Penjualan</h2>
    <table>
        <thead>
            <tr>
                <th>Tanggal</th><th>Sumber</th><th>Golongan</th><th>No. Dokumen</th><th>Pasien/Pembeli</th>
                <th>Obat/Komponen</th><th class="num">Jumlah</th><th class="num">Harga Satuan</th>
                <th class="num">Pendapatan</th><th class="num">HPP</th><th class="num">Laba</th>
            </tr>
        </thead>
        <tbody>
            @if ($rincian->isEmpty())
                <tr><td colspan="11">Tidak ada rincian penjualan pada rentang ini.</td></tr>
            @endif
            @forelse (['poli', 'umum', 'jasa', 'retur'] as $kunciSumber)
                @php($kelompok = $rincian->where('sumber', $kunciSumber))
                @foreach ($kelompok as $baris)
                    <tr>
                        <td>{{ $baris['tanggal'] }}</td>
                        <td>{{ $labelSumber[$kunciSumber] }}</td>
                        <td>{{ $baris['golongan'] ?? '' }}</td>
                        <td>{{ $baris['no_dokumen'] }}</td>
                        <td>{{ $baris['pasien_pembeli'] }}</td>
                        <td>{{ $baris['obat'] }}</td>
                        <td class="num">{{ $fmtQty($baris['jumlah']) }}</td>
                        <td class="num">{{ $baris['harga_satuan'] === null ? '' : $fmt($baris['harga_satuan']) }}</td>
                        <td class="num">{{ $fmt($baris['pendapatan']) }}</td>
                        <td class="num">{{ $fmt($baris['hpp']) }}</td>
                        <td class="num">{{ $fmt($baris['laba']) }}</td>
                    </tr>
                @endforeach
                @if ($kelompok->isNotEmpty())
                    <tr class="tutup">
                        <td>Subtotal {{ $labelSumber[$kunciSumber] }}</td>
                        <td colspan="7"></td>
                        <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['pendapatan'], 6), '0.00')) }}</td>
                        <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['hpp'], 6), '0.00')) }}</td>
                        <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['laba'], 6), '0.00')) }}</td>
                    </tr>
                @endif
            @empty
                <tr><td colspan="11">Tidak ada rincian penjualan pada rentang ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Penjualan per Golongan</h2>
    <table>
        <thead>
            <tr><th>Golongan</th><th class="num">Pendapatan</th><th class="num">HPP</th><th class="num">Laba Kotor</th></tr>
        </thead>
        <tbody>
            @forelse ($hasil['golongan'] as $item)
                <tr>
                    <td>{{ str_replace('_', ' ', $item['golongan']) }}</td>
                    <td class="num">{{ $fmt($item['pendapatan']) }}</td>
                    <td class="num">{{ $fmt($item['hpp']) }}</td>
                    <td class="num">{{ $fmt($item['laba']) }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Belum ada penjualan obat pada rentang ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Rincian per Golongan</h2>
    <table>
        <thead>
            <tr>
                <th>Tanggal</th><th>Sumber</th><th>Golongan</th><th>No. Dokumen</th><th>Pasien/Pembeli</th>
                <th>Obat/Komponen</th><th class="num">Jumlah</th><th class="num">Harga Satuan</th>
                <th class="num">Pendapatan</th><th class="num">HPP</th><th class="num">Laba</th>
            </tr>
        </thead>
        <tbody>
            @php($perGolongan = $rincian->filter(fn ($b) => $b['golongan'] !== null)->sortBy([['golongan', 'asc'], ['tanggal', 'asc']])->groupBy('golongan'))
            @forelse ($perGolongan as $golongan => $kelompok)
                @foreach ($kelompok as $baris)
                    <tr>
                        <td>{{ $baris['tanggal'] }}</td>
                        <td>{{ $labelSumber[$baris['sumber']] ?? $baris['sumber'] }}</td>
                        <td>{{ str_replace('_', ' ', (string) $golongan) }}</td>
                        <td>{{ $baris['no_dokumen'] }}</td>
                        <td>{{ $baris['pasien_pembeli'] }}</td>
                        <td>{{ $baris['obat'] }}</td>
                        <td class="num">{{ $fmtQty($baris['jumlah']) }}</td>
                        <td class="num">{{ $baris['harga_satuan'] === null ? '' : $fmt($baris['harga_satuan']) }}</td>
                        <td class="num">{{ $fmt($baris['pendapatan']) }}</td>
                        <td class="num">{{ $fmt($baris['hpp']) }}</td>
                        <td class="num">{{ $fmt($baris['laba']) }}</td>
                    </tr>
                @endforeach
                <tr class="tutup">
                    <td>Subtotal {{ str_replace('_', ' ', (string) $golongan) }}</td>
                    <td colspan="7"></td>
                    <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['pendapatan'], 6), '0.00')) }}</td>
                    <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['hpp'], 6), '0.00')) }}</td>
                    <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['laba'], 6), '0.00')) }}</td>
                </tr>
            @empty
                <tr><td colspan="11">Tidak ada rincian per golongan pada rentang ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Pembelian per Supplier</h2>
    <table>
        <thead>
            <tr><th>Supplier</th><th class="num">Faktur</th><th class="num">Total Pembelian</th><th class="num">Terbayar</th><th class="num">Kredit Retur</th><th class="num">Sisa Hutang</th></tr>
        </thead>
        <tbody>
            @forelse ($pembelian['baris'] as $item)
                <tr>
                    <td>{{ $item['supplier'] }}</td>
                    <td class="num">{{ $item['jumlah_faktur'] }}</td>
                    <td class="num">{{ $fmt($item['total']) }}</td>
                    <td class="num">{{ $fmt($item['terbayar']) }}</td>
                    <td class="num">{{ $fmt($item['kredit']) }}</td>
                    <td class="num">{{ $fmt($item['sisa']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6">Belum ada pembelian pada rentang ini.</td></tr>
            @endforelse
        </tbody>
        @if ($pembelian['baris']->isNotEmpty())
            <tfoot>
                <tr class="tutup">
                    <td>Total</td>
                    <td class="num">{{ $pembelian['total']['jumlah_faktur'] }}</td>
                    <td class="num">{{ $fmt($pembelian['total']['total']) }}</td>
                    <td class="num">{{ $fmt($pembelian['total']['terbayar']) }}</td>
                    <td class="num">{{ $fmt($pembelian['total']['kredit']) }}</td>
                    <td class="num">{{ $fmt($pembelian['total']['sisa']) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <h2>Rincian Pembelian per Faktur</h2>
    <table>
        <thead>
            <tr><th>Tanggal Faktur</th><th>No. Faktur</th><th>Supplier</th><th class="num">Total</th><th class="num">Terbayar</th><th class="num">Kredit Retur</th><th class="num">Sisa</th></tr>
        </thead>
        <tbody>
            @forelse ($pembelianDetail->groupBy('supplier_id') as $kelompok)
                @php($supplier = $kelompok->first()['supplier'])
                @foreach ($kelompok as $baris)
                    <tr>
                        <td>{{ $baris['tanggal_faktur'] }}</td>
                        <td>{{ $baris['no_faktur'] }}</td>
                        <td>{{ $baris['supplier'] }}</td>
                        <td class="num">{{ $fmt($baris['total']) }}</td>
                        <td class="num">{{ $fmt($baris['terbayar']) }}</td>
                        <td class="num">{{ $fmt($baris['kredit']) }}</td>
                        <td class="num">{{ $fmt($baris['sisa']) }}</td>
                    </tr>
                @endforeach
                <tr class="tutup">
                    <td>Subtotal {{ $supplier }}</td>
                    <td colspan="2"></td>
                    <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['total'], 2), '0.00')) }}</td>
                    <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['terbayar'], 2), '0.00')) }}</td>
                    <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['kredit'], 2), '0.00')) }}</td>
                    <td class="num">{{ $fmt($kelompok->reduce(fn ($t, $b) => bcadd($t, $b['sisa'], 2), '0.00')) }}</td>
                </tr>
            @empty
                <tr><td colspan="7">Tidak ada rincian pembelian pada rentang ini.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
