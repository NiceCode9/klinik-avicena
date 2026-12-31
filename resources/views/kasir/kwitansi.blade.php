<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kwitansi {{ $pembayaran->tagihan->no_tagihan }}</title>
    <style>
        @page { size: A5; margin: 12mm; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 10pt; color: #111; }
        .kop { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 10px; }
        .kop h1 { font-size: 14pt; margin: 0; }
        .kop p { margin: 2px 0; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .meta td { padding: 2px 4px; vertical-align: top; }
        table.rincian { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        table.rincian th, table.rincian td { border: 1px solid #111; padding: 4px 6px; }
        table.rincian th { background: #eee; text-align: left; }
        .total { width: 100%; border-collapse: collapse; }
        .total td { padding: 3px 4px; }
        .total .label { text-align: right; }
        .total .nilai { text-align: right; width: 30%; }
        .total .akhir { font-weight: bold; border-top: 1px solid #111; }
        .catatan { margin-top: 12px; font-size: 9pt; color: #444; }
        .no-print { margin-top: 16px; text-align: center; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    @php
        $tagihan = $pembayaran->tagihan;
        $nama = $tagihan->kunjungan?->pasien?->nama_lengkap
            ?? $tagihan->penjualanUmum?->pasien?->nama_lengkap
            ?? $tagihan->penjualanUmum?->nama_pembeli
            ?? '-';
    @endphp

    <div class="kop">
        <h1>{{ config('app.name', 'SIM Klinik Avicena') }}</h1>
        <p>Kwitansi Pembayaran</p>
    </div>

    <table class="meta">
        <tr>
            <td style="width:20%">No. Tagihan</td>
            <td style="width:30%">: {{ $tagihan->no_tagihan }}</td>
            <td style="width:20%">Tanggal</td>
            <td style="width:30%">: {{ $pembayaran->dibayar_pada?->format('d-m-Y H:i') }}</td>
        </tr>
        <tr>
            <td>Pasien / Pembeli</td>
            <td>: {{ $nama }}</td>
            <td>Kasir</td>
            <td>: {{ $pembayaran->kasir?->nama ?? '-' }}</td>
        </tr>
        <tr>
            <td>Jenis</td>
            <td>: {{ $tagihan->jenis === 'lab' ? 'Laboratorium' : 'Farmasi' }}</td>
            <td>No. Kwitansi</td>
            <td>: KW-{{ str_pad((string) $pembayaran->id, 6, '0', STR_PAD_LEFT) }}</td>
        </tr>
    </table>

    <table class="rincian">
        <thead>
            <tr>
                <th>Komponen</th>
                <th style="width:12%">Jumlah</th>
                <th style="width:20%">Harga</th>
                <th style="width:20%">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($tagihan->tagihanDetail as $detail)
                <tr>
                    <td>{{ $detail->deskripsi }}</td>
                    <td style="text-align:right">{{ number_format((float) $detail->jumlah, 0, ',', '.') }}</td>
                    <td style="text-align:right">{{ number_format((float) $detail->harga_satuan, 0, ',', '.') }}</td>
                    <td style="text-align:right">{{ number_format((float) $detail->subtotal, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="total">
        <tr>
            <td class="label">Total Tagihan</td>
            <td class="nilai">{{ number_format((float) $tagihan->total, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="label">Jumlah Bayar</td>
            <td class="nilai">{{ number_format((float) $pembayaran->jumlah_bayar, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="label akhir">Kembalian</td>
            <td class="nilai akhir">{{ number_format((float) $pembayaran->kembalian, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="label">Metode</td>
            <td class="nilai">{{ $pembayaran->metodeBayar?->nama ?? '-' }}</td>
        </tr>
        @if ($pembayaran->nama_bank)
            <tr>
                <td class="label">Bank</td>
                <td class="nilai">{{ $pembayaran->nama_bank }}</td>
            </tr>
        @endif
        @if ($pembayaran->nama_pengirim)
            <tr>
                <td class="label">Pengirim</td>
                <td class="nilai">{{ $pembayaran->nama_pengirim }}</td>
            </tr>
        @endif
        @if ($pembayaran->no_referensi)
            <tr>
                <td class="label">No. Referensi</td>
                <td class="nilai">{{ $pembayaran->no_referensi }}</td>
            </tr>
        @endif
    </table>

    <p class="catatan">Terima kasih. Simpan kwitansi ini sebagai bukti pembayaran.</p>

    <div class="no-print">
        <button type="button" onclick="window.print()">Cetak</button>
        <a href="{{ route($prefix.'.index') }}">Kembali ke Kasir</a>
    </div>
</body>
</html>
