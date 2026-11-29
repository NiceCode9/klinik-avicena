@extends('layouts.app')

@section('title', 'Retur ke Supplier')
@section('page-title', 'Retur ke Supplier')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Daftar Retur Supplier</span>
            @izin('apotek.retur_supplier', 'tambah')
                <a href="{{ route('retur-supplier.create') }}" class="btn btn-sm btn-primary ms-auto">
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
                            <th>Supplier</th>
                            <th>No. Faktur</th>
                            <th>Status</th>
                            <th style="width:80px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $retur)
                            <tr>
                                <td>{{ $retur->no_retur }}</td>
                                <td>{{ $retur->tanggal->format('d-m-Y') }}</td>
                                <td>{{ $retur->supplier?->nama ?? '-' }}</td>
                                <td>{{ $retur->penerimaan?->no_faktur ?? '-' }}</td>
                                <td>
                                    @switch($retur->status)
                                        @case('dikirim')
                                            <span class="badge bg-warning text-dark">Dikirim</span>
                                            @break
                                        @case('diterima_supplier')
                                            <span class="badge bg-success">Diterima Supplier</span>
                                            @break
                                        @case('batal')
                                            <span class="badge bg-secondary">Batal</span>
                                            @break
                                        @default
                                            <span class="badge bg-secondary">Draf</span>
                                    @endswitch
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('retur-supplier.show', $retur) }}"
                                        class="btn btn-sm btn-outline-secondary">Lihat</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-3">Belum ada retur supplier.</td>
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
