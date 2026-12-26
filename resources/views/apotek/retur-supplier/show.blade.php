@extends('layouts.app')

@section('title', 'Detail Retur Supplier')
@section('page-title', 'Detail Retur Supplier')

@section('content')
    @php
        $labelAlasan = [
            'rusak' => 'Rusak',
            'cacat' => 'Cacat',
            'mendekati_kedaluwarsa' => 'Mendekati Kedaluwarsa',
            'kedaluwarsa' => 'Kedaluwarsa',
            'lainnya' => 'Lainnya',
        ][$retur->alasan] ?? $retur->alasan;
    @endphp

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

    <div class="card mb-3">
        <div class="card-header">Ringkasan</div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="text-muted small">No. Retur</div>
                    <div class="fw-semibold">{{ $retur->no_retur }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Tanggal</div>
                    <div class="fw-semibold">{{ $retur->tanggal->format('d-m-Y') }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Status</div>
                    <div>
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
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Supplier</div>
                    <div class="fw-semibold">{{ $retur->supplier?->nama ?? '-' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">No. Faktur</div>
                    <div class="fw-semibold">{{ $retur->penerimaan?->no_faktur ?? '-' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Alasan</div>
                    <div class="fw-semibold">{{ $labelAlasan }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Petugas</div>
                    <div class="fw-semibold">{{ $retur->petugas?->nama ?? '-' }}</div>
                </div>
                @if ($retur->status === 'diterima_supplier')
                    <div class="col-md-4">
                        <div class="text-muted small">Kredit Tagihan</div>
                        <div class="fw-semibold">Rp {{ number_format((float) $retur->totalKredit(), 2, ',', '.') }}</div>
                    </div>
                @endif
                @if ($retur->catatan)
                    <div class="col-md-8">
                        <div class="text-muted small">Catatan</div>
                        <div class="fw-semibold">{{ $retur->catatan }}</div>
                    </div>
                @endif
            </div>
        </div>
    </div>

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
                            <th class="text-end">Jumlah</th>
                            <th class="text-end">HNA</th>
                            <th class="text-end">Subtotal HNA</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($retur->returSupplierDetail as $detail)
                            <tr>
                                <td>{{ $detail->stokBatch?->obat?->nama ?? '-' }}</td>
                                <td>{{ $detail->stokBatch?->nomor_bets ?? '-' }}</td>
                                <td>{{ $detail->stokBatch?->tanggal_kedaluwarsa?->format('d-m-Y') ?? '-' }}</td>
                                <td class="text-end">{{ number_format($detail->jumlah, 3, ',', '.') }}</td>
                                <td class="text-end">{{ number_format($detail->stokBatch?->harga_beli ?? 0, 0, ',', '.') }}</td>
                                <td class="text-end">
                                    {{ number_format((float) $detail->nilai_baris, 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <a href="{{ route('retur-supplier.index') }}" class="btn btn-secondary">Kembali</a>

        @if ($retur->status === 'draf')
            @izin('apotek.retur_supplier', 'ubah')
                <a href="{{ route('retur-supplier.edit', $retur) }}" class="btn btn-outline-primary">Ubah</a>
            @endizin
            <form method="post" action="{{ route('retur-supplier.kirim', $retur) }}"
                onsubmit="return confirm('Stok akan dipotong sekarang. Lanjutkan?')">
                @csrf
                <button type="submit" class="btn btn-primary">Kirim</button>
            </form>
            <form method="post" action="{{ route('retur-supplier.batal', $retur) }}"
                onsubmit="return confirm('Batalkan retur ini?')">
                @csrf
                <button type="submit" class="btn btn-outline-danger">Batal</button>
            </form>
        @elseif ($retur->status === 'dikirim')
            <form method="post" action="{{ route('retur-supplier.terima', $retur) }}"
                onsubmit="return confirm('Tandai retur sudah diterima supplier?')">
                @csrf
                <button type="submit" class="btn btn-primary">Terima</button>
            </form>
            <form method="post" action="{{ route('retur-supplier.batal', $retur) }}"
                onsubmit="return confirm('Stok akan dikembalikan. Lanjutkan?')">
                @csrf
                <button type="submit" class="btn btn-outline-danger">Batal</button>
            </form>
        @endif
    </div>
@endsection
