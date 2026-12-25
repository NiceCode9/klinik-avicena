@extends('layouts.app')

@section('title', 'Obat Masuk')
@section('page-title', 'Obat Masuk')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Daftar Penerimaan Obat</span>
            <form method="get" action="{{ route('penerimaan.index') }}" class="d-flex gap-2 ms-auto me-2">
                <input type="text" name="cari" value="{{ $cari ?? '' }}" class="form-control form-control-sm" placeholder="Cari no. faktur / supplier" style="min-width:220px">
                <button type="submit" class="btn btn-sm btn-outline-primary">Cari</button>
            </form>
            @izin('apotek.penerimaan', 'tambah')
                <a href="{{ route('penerimaan.create') }}" class="btn btn-sm btn-primary ms-auto">
                    <i class="bi bi-plus-lg"></i> Obat Masuk Baru
                </a>
            @endizin
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Tanggal Terima</th>
                            <th>No. Faktur</th>
                            <th>Supplier</th>
                            <th class="text-end">Total</th>
                            <th>Penerima</th>
                            <th style="width:80px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $penerimaan)
                            <tr>
                                <td>{{ $penerimaan->tanggal_terima->format('d-m-Y') }}</td>
                                <td>{{ $penerimaan->no_faktur }} @if ($penerimaan->status === 'batal') <span class="badge text-bg-danger ms-1">Batal</span> @endif</td>
                                <td>{{ $penerimaan->supplier?->nama }}</td>
                                <td class="text-end">{{ number_format($penerimaan->total, 0, ',', '.') }}</td>
                                <td>{{ $penerimaan->penerima?->nama ?? '-' }}</td>
                                <td class="text-end">
                                    <a href="{{ route('penerimaan.show', $penerimaan) }}"
                                        class="btn btn-sm btn-outline-secondary">Lihat</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-3">Belum ada penerimaan obat.</td>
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
