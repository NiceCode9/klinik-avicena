@extends('layouts.app')

@section('title', 'Stock Opname')
@section('page-title', 'Stock Opname')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Daftar Stock Opname</span>
            @izin('apotek.opname', 'tambah')
                <a href="{{ route('opname.create') }}" class="btn btn-sm btn-primary ms-auto">
                    <i class="bi bi-plus-lg"></i> Mulai Opname
                </a>
            @endizin
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>No. Opname</th>
                            <th>Tanggal</th>
                            <th>Apoteker</th>
                            <th class="text-end">Jumlah Batch</th>
                            <th>Status</th>
                            <th style="width:80px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $opname)
                            <tr>
                                <td>{{ $opname->no_opname }}</td>
                                <td>{{ $opname->tanggal->format('d-m-Y') }}</td>
                                <td>{{ $opname->apoteker?->nama ?? '-' }}</td>
                                <td class="text-end">{{ $opname->opname_detail_count }}</td>
                                <td>
                                    @if ($opname->status === 'final')
                                        <span class="badge bg-success">Final</span>
                                    @elseif ($opname->status === 'batal')
                                        <span class="badge bg-secondary">Dibatalkan</span>
                                    @else
                                        <span class="badge bg-secondary">Draf</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('opname.show', $opname) }}"
                                        class="btn btn-sm btn-outline-secondary">Lihat</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-3">Belum ada stock opname.</td>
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
