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
    <title>Lap. Apotek — Penjualan per Golongan</title>
    <style>
@include('laporan.partials.print-style')
    </style>
</head>
<body>
    <h1>LAPORAN APOTEK — PENJUALAN PER GOLONGAN</h1>
    <p>Periode {{ $dari->format('d-m-Y') }} s/d {{ $sampai->format('d-m-Y') }} &middot; Dicetak {{ now()->format('d-m-Y H:i') }}</p>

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
    @php($perGolongan = $rincian->filter(fn ($b) => $b['golongan'] !== null)->sortBy([['golongan', 'asc'], ['tanggal', 'asc']])->groupBy('golongan'))
    @forelse ($perGolongan as $golongan => $kelompok)
        @php($labelSubtotal = 'Subtotal '.str_replace('_', ' ', (string) $golongan))
        @php($pesanKosong = 'Tidak ada rincian per golongan pada rentang ini.')
        @include('laporan.partials.rincian-penjualan')
    @empty
        <table>
            <tbody><tr><td>Tidak ada rincian per golongan pada rentang ini.</td></tr></tbody>
        </table>
    @endforelse
</body>
</html>
