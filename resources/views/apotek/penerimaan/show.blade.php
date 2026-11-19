@extends('layouts.app')

@section('title', 'Penerimaan Obat')
@section('page-title', 'Penerimaan Obat')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Faktur {{ $penerimaan->no_faktur }}</span>
            <a href="{{ route('penerimaan.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="text-muted small">Supplier / PBF</div>
                    <div>{{ $penerimaan->supplier?->nama }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-muted small">Tanggal Faktur</div>
                    <div>{{ $penerimaan->tanggal_faktur->format('d-m-Y') }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-muted small">Tanggal Terima</div>
                    <div>{{ $penerimaan->tanggal_terima->format('d-m-Y') }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-muted small">PPN</div>
                    <div>{{ $penerimaan->ppn_persen === null ? 'Termasuk HNA' : $penerimaan->ppn_persen.'%' }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-muted small">Penerima</div>
                    <div>{{ $penerimaan->penerima?->nama ?? '-' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Catatan</div>
                    <div>{{ $penerimaan->catatan ?: '-' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Total</div>
                    <div class="fs-5">Rp {{ number_format($penerimaan->total, 0, ',', '.') }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">Rincian Obat</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Obat</th>
                            <th>No. Bets</th>
                            <th>Kedaluwarsa</th>
                            <th class="text-end">Jumlah</th>
                            <th class="text-end">HNA</th>
                            <th class="text-end">Harga Jual Batch</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($penerimaan->penerimaanDetail as $detail)
                            <tr>
                                <td>{{ $detail->obat?->nama }}</td>
                                <td>{{ $detail->nomor_bets }}</td>
                                <td>{{ $detail->tanggal_kedaluwarsa->format('d-m-Y') }}</td>
                                <td class="text-end">{{ rtrim(rtrim($detail->jumlah, '0'), '.') }}</td>
                                <td class="text-end">{{ number_format($detail->harga_beli, 0, ',', '.') }}</td>
                                <td class="text-end">
                                    {{ number_format($detail->stokBatch->first()?->harga_jual ?? 0, 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
