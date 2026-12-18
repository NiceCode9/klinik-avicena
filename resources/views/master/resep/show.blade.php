@extends('layouts.app')

@section('title', 'Detail Resep')
@section('page-title', 'Detail Resep')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <div class="card-body">
            @if ($resep->status !== 'diterbitkan')
                <div class="alert alert-warning">
                    Resep sudah {{ $resep->status }} dan tidak dapat diubah.
                </div>
            @endif

            <p>No. Resep: <strong>{{ $resep->no_resep }}</strong> ({{ $resep->status }})</p>
            <p>Pasien: {{ $resep->pemeriksaan?->kunjungan?->pasien?->nama_lengkap ?? '-' }}</p>
            <p>
                Dokter: {{ $resep->dokter?->nama ?? '-' }}
                &middot; SIP: {{ $resep->dokter?->no_sip ?? '-' }}
            </p>
            @if ($resep->status === 'batal' && $resep->catatan)
                <p>Alasan pembatalan: <strong>{{ $resep->catatan }}</strong></p>
            @endif

            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Jenis</th>
                        <th>Obat/Racikan</th>
                        <th>Jumlah</th>
                        <th>Aturan Pakai</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($resep->resepItem as $item)
                        <tr>
                            <td>{{ $item->jenis }}</td>
                            <td>
                                @if ($item->jenis === 'reguler')
                                    {{ $item->obat?->nama ?? '-' }}
                                    @if (! $item->obat?->kode_kfa)
                                        <span class="badge text-bg-warning">Belum terpetakan ke KFA</span>
                                    @endif
                                @else
                                    {{ $item->nama_racikan ?? '-' }}
                                    <ul class="mb-0 mt-1 small text-body-secondary">
                                        @foreach ($item->resepRacikanBahan as $bahan)
                                            <li>
                                                {{ $bahan->obat?->nama ?? '-' }}
                                                {{ (float) $bahan->jumlah_bahan }} {{ $bahan->satuan?->nama ?? '' }}
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                            <td>{{ $item->jumlah }}</td>
                            <td>{{ $item->aturan_pakai }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="d-flex flex-wrap gap-2 align-items-center">
                <a href="{{ route('resep.index') }}" class="btn btn-secondary">Kembali</a>
                @if ($resep->status !== 'batal')
                    <a href="{{ route('resep.cetak', $resep) }}" class="btn btn-primary" target="_blank">Cetak Resep</a>
                @endif
                @if ($bolehUbah ?? false)
                @izin('erm.resep', 'ubah')
                    <a href="{{ route('resep.edit', $resep) }}" class="btn btn-warning">Ubah Resep</a>
                    <form method="post" action="{{ route('resep.batalkan', $resep) }}"
                        class="d-flex gap-2 align-items-center"
                        onsubmit="return confirm('Batalkan resep ini?');">
                        @csrf
                        <input type="text" name="alasan" class="form-control" style="min-width: 220px"
                            placeholder="Alasan pembatalan" maxlength="255" required>
                        <button type="submit" class="btn btn-danger">Batalkan Resep</button>
                    </form>
                @endizin
                @endif
            </div>
        </div>
    </div>
@endsection
