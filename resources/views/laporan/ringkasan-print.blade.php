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
    <title>Lap. Apotek — Ringkasan Penjualan</title>
    <style>
@include('laporan.partials.print-style')
    </style>
</head>
<body>
    <h1>LAPORAN APOTEK — RINGKASAN PENJUALAN</h1>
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

    <h2>Rincian Poli</h2>
    @php($kelompok = $rincian->where('sumber', 'poli'))
    @php($labelSubtotal = 'Subtotal Poli')
    @php($pesanKosong = 'Tidak ada rincian poli pada rentang ini.')
    @include('laporan.partials.rincian-penjualan')

    <h2>Retur dari Resep</h2>
    @php($kelompok = $rincian->where('sumber', 'retur')->where('asal', 'poli'))
    @php($labelSubtotal = 'Subtotal Retur dari Resep')
    @php($pesanKosong = 'Tidak ada retur dari resep pada rentang ini.')
    @include('laporan.partials.rincian-penjualan')

    <h2>Rincian Umum</h2>
    @php($kelompok = $rincian->where('sumber', 'umum'))
    @php($labelSubtotal = 'Subtotal Umum')
    @php($pesanKosong = 'Tidak ada rincian penjualan umum pada rentang ini.')
    @include('laporan.partials.rincian-penjualan')

    <h2>Retur dari Penjualan Umum</h2>
    @php($kelompok = $rincian->where('sumber', 'retur')->where('asal', 'umum'))
    @php($labelSubtotal = 'Subtotal Retur dari Penjualan Umum')
    @php($pesanKosong = 'Tidak ada retur dari penjualan umum pada rentang ini.')
    @include('laporan.partials.rincian-penjualan')

    <h2>Jasa &amp; Embalase per Resep</h2>
    <table>
        <thead>
            <tr><th>Tanggal</th><th>No. Resep</th><th>Pasien</th><th class="num">Jasa Racik</th><th class="num">Embalase</th><th class="num">Total</th></tr>
        </thead>
        <tbody>
            @forelse ($jasa as $baris)
                <tr>
                    <td>{{ $baris['tanggal'] }}</td>
                    <td>{{ $baris['no_resep'] }}</td>
                    <td>{{ $baris['pasien'] }}</td>
                    <td class="num">{{ $fmt($baris['jasa_racik']) }}</td>
                    <td class="num">{{ $fmt($baris['embalase']) }}</td>
                    <td class="num">{{ $fmt($baris['total']) }}</td>
                </tr>
            @empty
                <tr><td colspan="6">Tidak ada jasa &amp; embalase pada rentang ini.</td></tr>
            @endforelse
        </tbody>
        @if ($jasa->isNotEmpty())
            <tfoot>
                <tr class="tutup">
                    <td>Total</td><td colspan="2"></td>
                    <td class="num">{{ $fmt($jasa->reduce(fn ($t, $b) => bcadd($t, $b['jasa_racik'], 2), '0.000000')) }}</td>
                    <td class="num">{{ $fmt($jasa->reduce(fn ($t, $b) => bcadd($t, $b['embalase'], 2), '0.000000')) }}</td>
                    <td class="num">{{ $fmt($jasa->reduce(fn ($t, $b) => bcadd($t, $b['total'], 2), '0.000000')) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>
</body>
</html>
