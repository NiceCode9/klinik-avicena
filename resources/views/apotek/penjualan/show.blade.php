@extends('layouts.app')

@section('title', 'Detail Penjualan Umum')
@section('page-title', 'Detail Penjualan Umum')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="card mb-3">
        <div class="card-header">Ringkasan</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="text-muted small">No. Penjualan</div>
                    <div class="fw-semibold">{{ $penjualan->no_penjualan }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Tanggal</div>
                    <div class="fw-semibold">{{ $penjualan->tanggal->format('d-m-Y') }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Pembeli</div>
                    <div class="fw-semibold">
                        {{ $penjualan->pasien?->nama_lengkap ?? $penjualan->nama_pembeli ?? '-' }}
                    </div>
                </div>
                @if ($penjualan->pasien)
                    <div class="col-md-4">
                        <div class="text-muted small">Pasien</div>
                        <div class="fw-semibold">
                            {{ $penjualan->pasien->no_rekam_medis }} - {{ $penjualan->pasien->nama_lengkap }}
                        </div>
                    </div>
                @endif
                <div class="col-md-4">
                    <div class="text-muted small">Petugas</div>
                    <div class="fw-semibold">{{ $penjualan->petugas?->nama ?? '-' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Status</div>
                    <div>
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
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">Rincian Obat</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Obat</th>
                            <th>No. Bets</th>
                            <th>Kedaluwarsa</th>
                            <th class="text-end">Jumlah</th>
                            <th class="text-end">Harga Satuan</th>
                            <th class="text-end">Subtotal</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($penjualan->penjualanUmumDetail as $detail)
                            <tr>
                                <td>{{ $detail->obat?->nama ?? '-' }}</td>
                                <td>{{ $detail->stokBatch?->nomor_bets ?? '-' }}</td>
                                <td>{{ $detail->stokBatch?->tanggal_kedaluwarsa?->format('d-m-Y') ?? '-' }}</td>
                                <td class="text-end">{{ number_format($detail->jumlah, 2, ',', '.') }}</td>
                                <td class="text-end">{{ number_format($detail->harga_satuan, 0, ',', '.') }}</td>
                                <td class="text-end">{{ number_format($detail->subtotal, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="5" class="text-end">Total</th>
                            <th class="text-end">{{ number_format($penjualan->total, 0, ',', '.') }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <a href="{{ route('penjualan-umum.index') }}" class="btn btn-secondary">Kembali</a>
@endsection
