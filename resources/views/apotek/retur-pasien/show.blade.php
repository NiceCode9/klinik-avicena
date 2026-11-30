@extends('layouts.app')

@section('title', 'Detail Retur Pasien')
@section('page-title', 'Detail Retur Pasien')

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
                        @if ($retur->disetujui_oleh)
                            <span class="badge bg-success">Disetujui</span>
                        @else
                            <span class="badge bg-secondary">Draf</span>
                        @endif
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Pasien</div>
                    <div class="fw-semibold">
                        {{ $retur->pasien?->no_rekam_medis }} - {{ $retur->pasien?->nama_lengkap }}
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Sumber</div>
                    <div class="fw-semibold">
                        @if ($retur->resep)
                            Resep {{ $retur->resep->no_resep }}
                        @elseif ($retur->penjualan)
                            Penjualan {{ $retur->penjualan->no_penjualan }}
                        @else
                            -
                        @endif
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Alasan</div>
                    <div class="fw-semibold">{{ $retur->alasan }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Penyetuju</div>
                    <div class="fw-semibold">{{ $retur->penyetuju?->nama ?? '-' }}</div>
                </div>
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
                            <th class="text-end">Nilai Kembali</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($retur->returPasienDetail as $detail)
                            <tr>
                                <td>{{ $detail->obat?->nama ?? '-' }}</td>
                                <td>{{ $detail->stokBatch?->nomor_bets ?? '-' }}</td>
                                <td>{{ $detail->stokBatch?->tanggal_kedaluwarsa?->format('d-m-Y') ?? '-' }}</td>
                                <td class="text-end">{{ number_format($detail->jumlah, 2, ',', '.') }}</td>
                                <td class="text-end">{{ number_format($detail->nilai_kembali, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="4" class="text-end">Total Pengembalian</th>
                            <th class="text-end">{{ number_format($retur->total_pengembalian, 0, ',', '.') }}</th>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <a href="{{ route('retur-pasien.index') }}" class="btn btn-secondary">Kembali</a>

        @if ($retur->disetujui_oleh === null)
            @izin('apotek.retur_pasien', 'ubah')
                <form method="post" action="{{ route('retur-pasien.setujui', $retur) }}"
                    onsubmit="return confirm('Stok akan dikembalikan ke batch asal. Lanjutkan?')">
                    @csrf
                    <button type="submit" class="btn btn-primary">Setujui</button>
                </form>
            @endizin
        @endif
    </div>
@endsection
