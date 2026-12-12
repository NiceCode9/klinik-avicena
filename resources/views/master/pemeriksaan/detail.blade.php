@extends('layouts.app')

@section('title', 'Detail Pasien')
@section('page-title', 'Detail Pasien')

@section('content')
    <div class="card mb-3">
        <div class="card-header">IDENTITAS PASIEN</div>
        <div class="card-body">
            <div class="row">
                <div class="col-md-9">
                    <div class="row">
                        <div class="col-md-6 mb-2">
                            <span class="text-muted">Nama</span><br>
                            <strong>{{ $pasien?->nama_lengkap ?? '-' }}</strong>
                        </div>
                        <div class="col-md-6 mb-2">
                            <span class="text-muted">Tanggal Lahir</span><br>
                            {{ $pasien?->tanggal_lahir?->format('d-m-Y') ?? '-' }}
                        </div>
                        <div class="col-md-6 mb-2">
                            <span class="text-muted">Usia Saat Kunjungan</span><br>
                            {{ $usia }}
                        </div>
                        <div class="col-md-6 mb-2">
                            <span class="text-muted">No. Rekam Medis</span><br>
                            {{ $pasien?->no_rekam_medis ?? '-' }}
                        </div>
                    </div>
                </div>
                <div class="col-md-3 d-flex align-items-center justify-content-center text-secondary" data-icon="{{ $pasien?->jenis_kelamin === 'L' ? 'laki-laki' : 'perempuan' }}">
                    @if ($pasien?->jenis_kelamin === 'L')
                        <svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Laki-laki">
                            <circle cx="10" cy="14" r="6" />
                            <path d="M14.5 9.5 20 4" />
                            <path d="M15 4h5v5" />
                        </svg>
                    @else
                        <svg xmlns="http://www.w3.org/2000/svg" width="80" height="80" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" role="img" aria-label="Perempuan">
                            <circle cx="12" cy="9" r="6" />
                            <path d="M12 15v6" />
                            <path d="M9 18h6" />
                        </svg>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">RIWAYAT KUNJUNGAN</div>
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
                                    <a href="{{ route('pemeriksaan.edit', $baris->pemeriksaan->first()) }}" target="_blank" rel="noopener">{{ $baris->no_kunjungan }}</a>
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
