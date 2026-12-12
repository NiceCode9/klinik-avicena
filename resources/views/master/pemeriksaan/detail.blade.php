@extends('layouts.app')

@section('title', 'Detail Pasien')
@section('page-title', 'Detail Pasien')

@section('content')
    <div class="card mb-3">
        <div class="card-header">Identitas Pasien</div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-4 mb-2">
                    <span class="text-muted">Nama</span><br>
                    <strong>{{ $pasien?->nama_lengkap ?? '-' }}</strong>
                </div>
                <div class="col-md-4 mb-2">
                    <span class="text-muted">Tanggal Lahir</span><br>
                    {{ $pasien?->tanggal_lahir?->format('d-m-Y') ?? '-' }}
                </div>
                <div class="col-md-4 mb-2">
                    <span class="text-muted">Usia Saat Kunjungan</span><br>
                    {{ $usia }}
                </div>
                <div class="col-md-4 mb-2">
                    <span class="text-muted">No. Rekam Medis</span><br>
                    {{ $pasien?->no_rekam_medis ?? '-' }}
                </div>
                <div class="col-md-4 mb-2">
                    <span class="text-muted">No. Registrasi</span><br>
                    {{ $kunjungan->no_kunjungan ?? '-' }}
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">Riwayat Kunjungan</div>
        <div class="card-body p-0">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Tanggal</th>
                        <th>No. Registrasi</th>
                        <th>Diagnosa Utama</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($riwayat as $baris)
                        <tr @class(['table-active fw-semibold' => $baris->is($kunjungan)])>
                            <td>{{ $baris->tanggal_kunjungan?->format('d-m-Y') ?? '-' }}</td>
                            <td>
                                @if ($baris->pemeriksaan->isNotEmpty())
                                    <a href="{{ route('pemeriksaan.edit', $baris->pemeriksaan->first()) }}">{{ $baris->no_kunjungan }}</a>
                                @else
                                    {{ $baris->no_kunjungan }}
                                @endif
                                @if ($baris->is($kunjungan))
                                    <span class="badge text-bg-primary">Saat ini</span>
                                @endif
                            </td>
                            <td>{{ $baris->diagnosa_utama ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="text-center text-muted py-3">Belum ada riwayat kunjungan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
