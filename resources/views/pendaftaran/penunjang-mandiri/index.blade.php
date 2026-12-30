@extends('layouts.app')

@section('title', 'Pendaftaran Penunjang Mandiri')
@section('page-title', 'Pendaftaran Penunjang Mandiri')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0">Daftar Pendaftaran Penunjang Mandiri</h5>
        @izin('pendaftaran.penunjang_mandiri', 'tambah')
            <a href="{{ route('penunjang-mandiri.create') }}" class="btn btn-primary btn-sm"><i class="bi bi-plus"></i> Baru</a>
        @endizin
    </div>

    <div class="card">
        <div class="card-body p-0">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>No. Kunjungan</th>
                        <th>Pasien</th>
                        <th>No. Lab</th>
                        <th>No. Radiologi</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($kunjungan as $k)
                        <tr>
                            <td>{{ $k->no_kunjungan }}</td>
                            <td>{{ $k->pasien->nama_lengkap ?? '-' }}</td>
                            <td>{{ $k->permintaan->first()?->no_permintaan ?? '-' }}</td>
                            <td>{{ $k->permintaanRadiologi->first()?->no_permintaan ?? '-' }}</td>
                            <td>{{ $k->status }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-3">Belum ada data.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer">
            {{ $kunjungan->links() }}
        </div>
    </div>
@endsection
