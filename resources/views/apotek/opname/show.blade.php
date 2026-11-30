@extends('layouts.app')

@section('title', 'Detail Stock Opname')
@section('page-title', 'Detail Stock Opname')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $draf = $opname->status === 'draf';
    @endphp

    <div class="card mb-3">
        <div class="card-header">Ringkasan</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="text-muted small">No. Opname</div>
                    <div class="fw-semibold">{{ $opname->no_opname }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Tanggal</div>
                    <div class="fw-semibold">{{ $opname->tanggal->format('d-m-Y') }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Status</div>
                    <div>
                        @if ($opname->status === 'final')
                            <span class="badge bg-success">Final</span>
                        @else
                            <span class="badge bg-secondary">Draf</span>
                        @endif
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Apoteker</div>
                    <div class="fw-semibold">{{ $opname->apoteker?->nama ?? '-' }}</div>
                </div>
                @if ($opname->catatan)
                    <div class="col-md-8">
                        <div class="text-muted small">Catatan</div>
                        <div class="fw-semibold">{{ $opname->catatan }}</div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if ($draf)
        <form method="post" action="{{ route('opname.update', $opname) }}">
            @csrf

            <div class="card mb-3">
                <div class="card-header">Rincian Batch</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Obat</th>
                                    <th>No. Bets</th>
                                    <th>Kedaluwarsa</th>
                                    <th class="text-end">Stok Sistem</th>
                                    <th style="width:130px">Stok Fisik</th>
                                    <th class="text-end">Selisih</th>
                                    <th style="width:180px">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($opname->opnameDetail as $index => $detail)
                                    <tr>
                                        <td>{{ $detail->stokBatch?->obat?->nama ?? '-' }}</td>
                                        <td>{{ $detail->stokBatch?->nomor_bets ?? '-' }}</td>
                                        <td>{{ $detail->stokBatch?->tanggal_kedaluwarsa?->format('d-m-Y') ?? '-' }}</td>
                                        <td class="text-end">{{ number_format($detail->stok_sistem, 2, ',', '.') }}</td>
                                        <td>
                                            <input type="hidden" name="detail[{{ $index }}][opname_detail_id]"
                                                value="{{ $detail->id }}">
                                            <input type="number" step="0.01" min="0"
                                                name="detail[{{ $index }}][stok_fisik]"
                                                class="form-control form-control-sm"
                                                value="{{ old("detail.$index.stok_fisik", $detail->stok_fisik) }}">
                                            @if (bccomp((string) $detail->stokBatch?->jumlah_sisa, (string) $detail->stok_sistem, 2) !== 0)
                                                <div class="form-text text-warning">
                                                    Stok sistem berubah: snapshot
                                                    {{ number_format($detail->stok_sistem, 2, ',', '.') }}, sekarang
                                                    {{ number_format($detail->stokBatch?->jumlah_sisa ?? 0, 2, ',', '.') }}.
                                                    Final akan memakai saldo terbaru.
                                                </div>
                                            @endif
                                        </td>
                                        <td class="text-end">{{ number_format($detail->selisih, 2, ',', '.') }}</td>
                                        <td>
                                            <input type="text" name="detail[{{ $index }}][keterangan]" maxlength="255"
                                                class="form-control form-control-sm"
                                                value="{{ old("detail.$index.keterangan", $detail->keterangan) }}">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2">
                <a href="{{ route('opname.index') }}" class="btn btn-secondary">Kembali</a>
                <button type="submit" class="btn btn-primary">Simpan Draf</button>
                <button type="submit" class="btn btn-danger"
                    formaction="{{ route('opname.final', $opname) }}"
                    onclick="return confirm('Stok akan disesuaikan ke angka fisik. Lanjutkan?')">
                    Final
                </button>
            </div>
        </form>
    @else
        <div class="card mb-3">
            <div class="card-header">Rincian Batch</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Obat</th>
                                <th>No. Bets</th>
                                <th>Kedaluwarsa</th>
                                <th class="text-end">Stok Sistem</th>
                                <th class="text-end">Stok Fisik</th>
                                <th class="text-end">Selisih</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($opname->opnameDetail as $detail)
                                <tr>
                                    <td>{{ $detail->stokBatch?->obat?->nama ?? '-' }}</td>
                                    <td>{{ $detail->stokBatch?->nomor_bets ?? '-' }}</td>
                                    <td>{{ $detail->stokBatch?->tanggal_kedaluwarsa?->format('d-m-Y') ?? '-' }}</td>
                                    <td class="text-end">{{ number_format($detail->stok_sistem, 2, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format($detail->stok_fisik, 2, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format($detail->selisih, 2, ',', '.') }}</td>
                                    <td>{{ $detail->keterangan ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <a href="{{ route('opname.index') }}" class="btn btn-secondary">Kembali</a>
    @endif
@endsection
