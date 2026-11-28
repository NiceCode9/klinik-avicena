@extends('layouts.app')

@section('title', 'Penjualan Umum')
@section('page-title', 'Penjualan Umum')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Daftar Penjualan Umum</span>
            @izin('apotek.penjualan', 'tambah')
                <a href="{{ route('penjualan-umum.create') }}" class="btn btn-sm btn-primary ms-auto">
                    <i class="bi bi-plus-lg"></i> Penjualan Baru
                </a>
            @endizin
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>No. Penjualan</th>
                            <th>Tanggal</th>
                            <th>Pembeli</th>
                            <th class="text-end">Total</th>
                            <th>Status</th>
                            <th style="width:80px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $penjualan)
                            <tr>
                                <td>{{ $penjualan->no_penjualan }}</td>
                                <td>{{ $penjualan->tanggal->format('d-m-Y') }}</td>
                                <td>{{ $penjualan->pasien?->nama_lengkap ?? $penjualan->nama_pembeli ?? '-' }}</td>
                                <td class="text-end">{{ number_format($penjualan->total, 0, ',', '.') }}</td>
                                <td>
                                    @switch($penjualan->status)
                                        @case('menunggu_bayar')
                                            <span class="badge bg-warning text-dark">Menunggu Bayar</span>
                                            @break
                                        @case('lunas')
                                            <span class="badge bg-success">Lunas</span>
                                            @break
                                        @case('batal')
                                            <span class="badge bg-secondary">Batal</span>
                                            @break
                                        @default
                                            <span class="badge bg-secondary">Draf</span>
                                    @endswitch
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('penjualan-umum.show', $penjualan) }}"
                                        class="btn btn-sm btn-outline-secondary">Lihat</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-3">Belum ada penjualan umum.</td>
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
