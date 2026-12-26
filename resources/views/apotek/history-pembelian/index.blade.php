@extends('layouts.app')

@section('title', 'History Pembelian')
@section('page-title', 'History Pembelian')

@section('content')
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <span>Riwayat Pembelian Obat</span>
        </div>
        <div class="card-body border-bottom">
            <form method="get" action="{{ route('history-pembelian.index') }}">
                <div class="row g-2 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label" for="cari">No. Faktur</label>
                        <input type="text" id="cari" name="cari" maxlength="50" class="form-control form-control-sm"
                            value="{{ $filter['cari'] ?? '' }}" placeholder="Sebagian nomor faktur">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="supplier_id">Supplier</label>
                        <select id="supplier_id" name="supplier_id" class="form-select form-select-sm">
                            <option value="">Semua Supplier</option>
                            @foreach ($daftarSupplier as $supplier)
                                <option value="{{ $supplier->id }}" @selected((string) ($filter['supplier_id'] ?? '') === (string) $supplier->id)>{{ $supplier->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="status_pembayaran">Status Pembayaran</label>
                        <select id="status_pembayaran" name="status_pembayaran" class="form-select form-select-sm">
                            <option value="semua" @selected(($filter['status_pembayaran'] ?? 'semua') === 'semua')>Semua Status</option>
                            <option value="belum_bayar" @selected(($filter['status_pembayaran'] ?? '') === 'belum_bayar')>Belum Bayar</option>
                            <option value="sebagian" @selected(($filter['status_pembayaran'] ?? '') === 'sebagian')>Sebagian</option>
                            <option value="lunas" @selected(($filter['status_pembayaran'] ?? '') === 'lunas')>Lunas</option>
                            <option value="lewat" @selected(($filter['status_pembayaran'] ?? '') === 'lewat')>Lewat Jatuh Tempo</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="dari">Tanggal Faktur Dari</label>
                        <input type="date" id="dari" name="dari" class="form-control form-control-sm" value="{{ $filter['dari'] ?? '' }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="sampai">Tanggal Faktur Sampai</label>
                        <input type="date" id="sampai" name="sampai" class="form-control form-control-sm" value="{{ $filter['sampai'] ?? '' }}">
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-sm btn-primary">Saring</button>
                        <a href="{{ route('history-pembelian.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                    </div>
                </div>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Tanggal Faktur</th>
                            <th>No. Faktur</th>
                            <th>Supplier</th>
                            <th class="text-end">Total</th>
                            <th>Jatuh Tempo</th>
                            <th class="text-end">Sisa</th>
                            <th>Status Bayar</th>
                            <th style="width:80px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $penerimaan)
                            <tr>
                                <td>{{ $penerimaan->tanggal_faktur->format('d-m-Y') }}</td>
                                <td>
                                    {{ $penerimaan->no_faktur }}
                                    @if ($penerimaan->status === 'batal')
                                        <span class="badge text-bg-danger ms-1">Batal</span>
                                    @endif
                                </td>
                                <td>{{ $penerimaan->supplier?->nama }}</td>
                                <td class="text-end">{{ number_format((float) $penerimaan->total, 2, ',', '.') }}</td>
                                <td>{{ $penerimaan->tanggal_jatuh_tempo?->format('d-m-Y') ?? '-' }}</td>
                                <td class="text-end">{{ number_format((float) $penerimaan->sisa_bayar, 2, ',', '.') }}</td>
                                <td>
                                    @if ($penerimaan->status === 'batal')
                                        <span class="text-muted">-</span>
                                    @else
                                        @switch($penerimaan->status_bayar)
                                            @case('sebagian')
                                                <span class="badge text-bg-warning">Sebagian</span>
                                                @break
                                            @case('lunas')
                                                <span class="badge text-bg-success">Lunas</span>
                                                @break
                                            @default
                                                <span class="badge text-bg-secondary">Belum Bayar</span>
                                        @endswitch
                                        @if ($penerimaan->lewat_jatuh_tempo)
                                            <span class="badge text-bg-danger">Lewat Jatuh Tempo</span>
                                        @endif
                                    @endif
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('penerimaan.show', $penerimaan) }}" class="btn btn-sm btn-outline-secondary">Lihat</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-3">Tidak ada pembelian yang cocok dengan saringan.</td>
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
