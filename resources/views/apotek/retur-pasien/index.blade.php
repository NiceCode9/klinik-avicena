@extends('layouts.app')

@section('title', 'Retur dari Pasien')
@section('page-title', 'Retur dari Pasien')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Daftar Retur Pasien</span>
            @izin('apotek.retur_pasien', 'tambah')
                <a href="{{ route('retur-pasien.create') }}" class="btn btn-sm btn-primary ms-auto">
                    <i class="bi bi-plus-lg"></i> Retur Baru
                </a>
            @endizin
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>No. Retur</th>
                            <th>Tanggal</th>
                            <th>Pasien</th>
                            <th>Sumber</th>
                            <th class="text-end">Total Pengembalian</th>
                            <th>Status</th>
                            <th style="width:80px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $retur)
                            <tr>
                                <td>{{ $retur->no_retur }}</td>
                                <td>{{ $retur->tanggal->format('d-m-Y') }}</td>
                                <td>{{ $retur->pasien?->nama_lengkap ?? '-' }}</td>
                                <td>{{ $retur->resep?->no_resep ?? $retur->penjualan?->no_penjualan ?? '-' }}</td>
                                <td class="text-end">{{ number_format($retur->total_pengembalian, 0, ',', '.') }}</td>
                                <td>
                                    @if ($retur->disetujui_oleh)
                                        <span class="badge bg-success">Disetujui</span>
                                    @else
                                        <span class="badge bg-secondary">Draf</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('retur-pasien.show', $retur) }}"
                                        class="btn btn-sm btn-outline-secondary">Lihat</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-3">Belum ada retur pasien.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($data->hasPages())
            <div class="card-footer">{{ $data->links() }}</div>
        @endif
    </div>
@endsection
