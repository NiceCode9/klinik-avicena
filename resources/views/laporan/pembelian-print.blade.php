@php
    $fmt = fn ($nilai) => number_format((float) $nilai, 0, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Lap. Apotek — Pembelian per Supplier</title>
    <style>
@include('laporan.partials.print-style')
    </style>
</head>
<body>
    <h1>LAPORAN APOTEK — PEMBELIAN PER SUPPLIER</h1>
    <p>Periode {{ $dari->format('d-m-Y') }} s/d {{ $sampai->format('d-m-Y') }} &middot; Dicetak {{ now()->format('d-m-Y H:i') }}</p>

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
