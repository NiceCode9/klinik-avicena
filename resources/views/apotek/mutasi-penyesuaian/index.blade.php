@extends('layouts.app')

@section('title', 'Mutasi & Penyesuaian')
@section('page-title', 'Mutasi & Penyesuaian')

@section('content')
    @php
        $fmt = fn ($nilai) => rtrim(rtrim(number_format((float) $nilai, 3, ',', '.'), '0'), ',') ?: '0';
    @endphp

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
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Daftar Mutasi Stok</span>
            @izin('apotek.opname', 'lihat')
                <a href="{{ route('opname.index') }}" class="btn btn-sm btn-outline-primary">Penyesuaian stok via Stock Opname</a>
            @endizin
        </div>
        <div class="card-body border-bottom">
            <form method="get" action="{{ route('mutasi-penyesuaian.index') }}">
                <div class="row g-2 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label" for="dari">Dari</label>
                        <input type="date" id="dari" name="dari" class="form-control form-control-sm" value="{{ $filter['dari'] ?? '' }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="sampai">Sampai</label>
                        <input type="date" id="sampai" name="sampai" class="form-control form-control-sm" value="{{ $filter['sampai'] ?? '' }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="cari">Nama Obat</label>
                        <input type="text" id="cari" name="cari" maxlength="50" class="form-control form-control-sm" value="{{ $filter['cari'] ?? '' }}" placeholder="Sebagian nama obat">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="jenis_mutasi">Jenis Mutasi</label>
                        <select id="jenis_mutasi" name="jenis_mutasi" class="form-select form-select-sm">
                            <option value="">Semua Jenis</option>
                            @foreach ($daftarJenis as $nilai => $label)
                                <option value="{{ $nilai }}" @selected(($filter['jenis_mutasi'] ?? '') === $nilai)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="petugas_id">Petugas</label>
                        <select id="petugas_id" name="petugas_id" class="form-select form-select-sm">
                            <option value="">Semua Petugas</option>
                            @foreach ($daftarPetugas as $petugas)
                                <option value="{{ $petugas->id }}" @selected((string) ($filter['petugas_id'] ?? '') === (string) $petugas->id)>{{ $petugas->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-1 d-flex gap-2">
                        <button type="submit" class="btn btn-sm btn-primary">Saring</button>
                        <a href="{{ route('mutasi-penyesuaian.index') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                    </div>
                </div>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Tanggal</th>
                            <th>Obat</th>
                            <th>Batch</th>
                            <th>Jenis</th>
                            <th>Keterangan</th>
                            <th>Petugas</th>
                            <th class="text-end">Masuk</th>
                            <th class="text-end">Keluar</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $mutasi)
                            <tr>
                                <td>{{ $mutasi->created_at->format('d-m-Y H:i') }}</td>
                                <td>{{ $mutasi->obat?->nama }}</td>
                                <td>
                                    {{ $mutasi->stokBatch?->nomor_bets ?? '-' }}
                                    @if ($mutasi->stokBatch?->tanggal_kedaluwarsa)
                                        <div class="text-muted small">ED {{ $mutasi->stokBatch->tanggal_kedaluwarsa->format('d-m-Y') }}</div>
                                    @endif
                                </td>
                                <td>{{ $daftarJenis[$mutasi->jenis_mutasi] ?? $mutasi->jenis_mutasi }}</td>
                                <td>{{ $mutasi->keterangan }}</td>
                                <td>{{ $mutasi->pembuat?->nama ?? '-' }}</td>
                                <td class="text-end">{{ bccomp((string) $mutasi->jumlah, '0', 3) > 0 ? $fmt($mutasi->jumlah) : '' }}</td>
                                <td class="text-end">{{ bccomp((string) $mutasi->jumlah, '0', 3) < 0 ? $fmt(bcsub('0', (string) $mutasi->jumlah, 3)) : '' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-3">Tidak ada mutasi yang cocok dengan saringan.</td>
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
