<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Resep - {{ $resep->no_resep }}</title>
    <style>
        @page { size: A4; margin: 15mm; }
        body { font-family: 'Times New Roman', serif; font-size: 11pt; color: #000; }
        .kop { text-align: center; border-bottom: 2px solid #000; padding-bottom: 6px; margin-bottom: 10px; }
        .kop h2 { margin: 0; font-size: 14pt; }
        .kop p { margin: 0; font-size: 10pt; }
        .meta { margin-bottom: 10px; }
        .meta table { width: 100%; border-collapse: collapse; }
        .meta td { padding: 2px 4px; vertical-align: top; }
        .resep { margin-top: 8px; }
        .resep-item { margin-bottom: 10px; }
        .resep-item .nama { font-weight: bold; }
        .resep-item ul { margin: 2px 0 2px 18px; padding: 0; }
        .footer { margin-top: 30px; width: 100%; }
        .footer td { width: 50%; text-align: center; vertical-align: top; }
        .ttd { height: 60px; }
        @media print {
            .no-print { display: none; }
        }
    </style>
</head>
<body>
    <div class="kop">
        <h2>KLINIK AVICENA</h2>
        <p>Jl. Contoh No. 1 - Telp. (000) 000000</p>
        <p><strong>RESEP DOKTER</strong></p>
    </div>

    @if ($resep->status === 'batal')
        <p style="border: 2px solid #000; padding: 6px; text-align: center;">
            <strong>Resep ini telah dibatalkan.</strong>
            @if ($resep->catatan)
                Alasan: {{ $resep->catatan }}
            @endif
        </p>
    @endif

    <div class="meta">
        <table>
            <tr>
                <td style="width:20%">No. Resep</td>
                <td style="width:30%">: {{ $resep->no_resep }}</td>
                <td style="width:20%">Tanggal</td>
                <td style="width:30%">: {{ $resep->created_at?->format('d-m-Y') ?? '-' }}</td>
            </tr>
            <tr>
                <td>Nama Pasien</td>
                <td>: {{ $resep->pemeriksaan?->kunjungan?->pasien?->nama_lengkap ?? '-' }}</td>
                <td>No. RM</td>
                <td>: {{ $resep->pemeriksaan?->kunjungan?->pasien?->no_rekam_medis ?? '-' }}</td>
            </tr>
            <tr>
                <td>Jenis Kelamin</td>
                <td>: {{ $resep->pemeriksaan?->kunjungan?->pasien?->jenis_kelamin ?? '-' }}</td>
                <td>Tanggal Lahir</td>
                <td>: {{ optional($resep->pemeriksaan?->kunjungan?->pasien?->tanggal_lahir)->format('d-m-Y') ?? '-' }}</td>
            </tr>
        </table>
    </div>

    <div class="resep">
        @foreach ($resep->resepItem as $index => $item)
            <div class="resep-item">
                <div class="nama">
                    <strong>R/</strong> {{ $index + 1 }}. {{ $item->jenis === 'racikan' ? ($item->nama_racikan ?? 'Racikan') : ($item->obat?->nama ?? '-') }}
                    &mdash; {{ (float) $item->jumlah }} {{ $item->jenis === 'racikan' ? 'bungkus' : ($item->obat?->satuan?->nama ?? '') }}
                </div>
                @if ($item->jenis === 'racikan')
                    <ul>
                        @foreach ($item->resepRacikanBahan as $bahan)
                            <li>
                                {{ $bahan->obat?->nama ?? '-' }}
                                {{ (float) $bahan->jumlah_bahan }} {{ $bahan->satuan?->nama ?? '' }}
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div>S. {{ $item->aturan_pakai ?: '-' }}</div>
            </div>
        @endforeach
    </div>

    <table class="footer">
        <tr>
            <td></td>
            <td>
                Dokter,
                <div class="ttd"></div>
                <strong>{{ $resep->dokter?->nama ?? '-' }}</strong><br>
                SIP: {{ $resep->dokter?->no_sip ?? '-' }}
            </td>
        </tr>
    </table>

    <p class="no-print" style="margin-top: 20px">
        <button type="button" onclick="window.print()">Cetak</button>
        <a href="{{ route('resep.show', $resep) }}">Kembali ke detail resep</a>
    </p>
</body>
</html>
