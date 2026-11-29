@extends('layouts.app')

@section('title', 'Retur Supplier Baru')
@section('page-title', 'Retur Supplier Baru')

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

    <div class="card mb-3">
        <div class="card-header">Faktur Asal</div>
        <div class="card-body">
            <form method="get" action="{{ route('retur-supplier.create') }}" class="row g-3 align-items-end">
                <div class="col-md-8">
                    <label for="penerimaan_id" class="form-label">Pilih Faktur Penerimaan</label>
                    <select id="penerimaan_id" name="penerimaan_id" class="form-select">
                        <option value="">Pilih faktur</option>
                        @foreach ($daftarPenerimaan as $faktur)
                            <option value="{{ $faktur->id }}" @selected((string) request('penerimaan_id') === (string) $faktur->id)>
                                {{ $faktur->no_faktur }} - {{ $faktur->supplier?->nama }}
                                ({{ $faktur->tanggal_terima->format('d-m-Y') }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-outline-primary">Pilih Faktur</button>
                </div>
            </form>
        </div>
    </div>

    @if ($penerimaan)
        <form method="post" action="{{ route('retur-supplier.store') }}">
            @csrf
            <input type="hidden" name="penerimaan_id" value="{{ $penerimaan->id }}">

            <div class="card mb-3">
                <div class="card-header">Data Retur</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="text-muted small">Supplier</div>
                            <div class="fw-semibold">{{ $penerimaan->supplier?->nama ?? '-' }}</div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-muted small">No. Faktur</div>
                            <div class="fw-semibold">{{ $penerimaan->no_faktur }}</div>
                        </div>
                        <div class="col-md-3">
                            <label for="alasan" class="form-label">Alasan</label>
                            <select id="alasan" name="alasan"
                                class="form-select @error('alasan') is-invalid @enderror">
                                @foreach ([
                                    'rusak' => 'Rusak',
                                    'cacat' => 'Cacat',
                                    'mendekati_kedaluwarsa' => 'Mendekati Kedaluwarsa',
                                    'kedaluwarsa' => 'Kedaluwarsa',
                                    'lainnya' => 'Lainnya',
                                ] as $nilai => $label)
                                    <option value="{{ $nilai }}" @selected(old('alasan', 'rusak') === $nilai)>
                                        {{ $label }}
                                    </option>
                                @endforeach
                            </select>
                            @error('alasan')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-md-3">
                            <label for="tanggal" class="form-label">Tanggal</label>
                            <input type="date" id="tanggal" name="tanggal"
                                class="form-control @error('tanggal') is-invalid @enderror"
                                value="{{ old('tanggal', today()->toDateString()) }}">
                            @error('tanggal')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-md-6">
                            <label for="catatan" class="form-label">Catatan</label>
                            <input type="text" id="catatan" name="catatan" maxlength="255"
                                class="form-control @error('catatan') is-invalid @enderror"
                                value="{{ old('catatan') }}">
                            @error('catatan')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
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
                                    <th class="text-end">Sisa</th>
                                    <th style="width:150px">Jumlah Retur</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($batch as $index => $item)
                                    <tr>
                                        <td>{{ $item->obat?->nama ?? '-' }}</td>
                                        <td>{{ $item->nomor_bets }}</td>
                                        <td>
                                            {{ $item->tanggal_kedaluwarsa->format('d-m-Y') }}
                                            @if ($item->tanggal_kedaluwarsa->lt(today()))
                                                <span class="badge bg-danger ms-1">Kedaluwarsa</span>
                                            @endif
                                        </td>
                                        <td class="text-end">{{ number_format($item->jumlah_sisa, 2, ',', '.') }}</td>
                                        <td>
                                            <input type="hidden" name="detail[{{ $index }}][stok_batch_id]"
                                                value="{{ $item->id }}">
                                            <input type="number" step="0.01" min="0.01"
                                                name="detail[{{ $index }}][jumlah]"
                                                class="form-control form-control-sm"
                                                value="{{ old("detail.$index.jumlah") }}">
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-3">
                                            Faktur ini tidak memiliki batch dengan sisa stok.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Simpan Draf</button>
                <a href="{{ route('retur-supplier.index') }}" class="btn btn-secondary">Batal</a>
            </div>
        </form>
    @endif
@endsection
