<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Cetak Hasil Radiologi - {{ $permintaan->no_permintaan }}</title>
    <style>
        @page { size: A4; margin: 15mm; }
        body { font-family: 'Times New Roman', serif; font-size: 11pt; color: #000; }
        .kop { text-align: center; border-bottom: 2px solid #000; padding-bottom: 6px; margin-bottom: 10px; }
        .kop h2 { margin: 0; font-size: 14pt; }
        .kop p { margin: 0; font-size: 10pt; }
        .meta { margin-bottom: 10px; }
        .meta table { width: 100%; border-collapse: collapse; }
        .meta td { padding: 2px 4px; vertical-align: top; }
        h3 { font-size: 12pt; margin: 10px 0 4px; }
        .periksa { border: 1px solid #000; padding: 8px; margin-bottom: 10px; }
        .periksa h4 { margin: 0 0 6px; font-size: 11pt; }
        .label { font-weight: bold; }
        .footer { margin-top: 30px; width: 100%; }
        .footer td { width: 50%; text-align: center; vertical-align: top; }
        .ttd { height: 60px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>
    <div class="kop">
        <h2>KLINIK AVICENA</h2>
        <p>Jl. Contoh No. 1 - Telp. (000) 000000</p>
        <p><strong>HASIL PEMERIKSAAN RADIOLOGI</strong></p>
    </div>

    <div class="meta">
        <table>
            <tr>
                <td style="width:20%">No. Permintaan</td>
                <td style="width:30%">: {{ $permintaan->no_permintaan }}</td>
                <td style="width:20%">Tanggal Hasil</td>
                <td style="width:30%">: {{ optional($permintaan->dikunci_pada)->format('d-m-Y H:i') ?? $permintaan->updated_at->format('d-m-Y H:i') }}</td>
            </tr>
            <tr>
                <td>Nama Pasien</td>
                <td>: {{ $permintaan->kunjungan->pasien->nama_lengkap ?? '-' }}</td>
                <td>No. RM</td>
                <td>: {{ $permintaan->kunjungan->pasien->no_rekam_medis ?? '-' }}</td>
            </tr>
            <tr>
                <td>Jenis Kelamin</td>
                <td>: {{ $permintaan->kunjungan->pasien->jenis_kelamin ?? '-' }}</td>
                <td>Tanggal Lahir</td>
                <td>: {{ optional($permintaan->kunjungan->pasien->tanggal_lahir)->format('d-m-Y') ?? '-' }}</td>
            </tr>
            <tr>
                <td>Dokter Radiologi</td>
                <td>: {{ $permintaan->dokter->nama ?? '-' }}</td>
                <td>Sumber</td>
                <td>: {{ ucfirst($permintaan->sumber) }}</td>
            </tr>
        </table>
    </div>

    @foreach ($permintaan->permintaanDetail as $detail)
        <div class="periksa">
            <h4>{{ $detail->radiologi?->nama }}</h4>
            <p><span class="label">Temuan:</span><br>{{ $detail->hasil?->temuan ?? '-' }}</p>
            <p><span class="label">Kesimpulan:</span><br>{{ $detail->hasil?->kesimpulan ?? '-' }}</p>
            <p><span class="label">Lampiran:</span>
                @forelse ($detail->lampiran as $lampiran)
                    {{ $lampiran->nama_asli }}@unless($loop->last), @endunless
                @empty
                    -
                @endforelse
            </p>
        </div>
    @endforeach

    <table class="footer">
        <tr>
            <td>
                <p>Petugas Radiologi</p>
                <div class="ttd"></div>
                <p>( ____________________ )</p>
            </td>
            <td>
                <p>Dokter Penanggung Jawab</p>
                <div class="ttd"></div>
                <p>( {{ $permintaan->dokter->nama ?? '____________________' }} )</p>
            </td>
        </tr>
    </table>

    <div class="no-print" style="margin-top:16px; text-align:center;">
        <button onclick="window.print()">Cetak</button>
        <a href="{{ route('radiologi-hasil.index') }}">Kembali</a>
    </div>
</body>
</html>
