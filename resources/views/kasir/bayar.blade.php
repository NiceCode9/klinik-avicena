@extends('layouts.app')

@section('title', $judul)
@section('page-title', $judul)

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

    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header">Rincian Tagihan {{ $tagihan->no_tagihan }}</div>
                <div class="card-body">
                    <p class="mb-1"><span class="fw-semibold">{{ $pasien }}</span></p>
                    <p class="text-muted small">{{ $jenis === 'lab' ? 'Laboratorium' : 'Farmasi' }}</p>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Komponen</th>
                                    <th class="text-end">Jumlah</th>
                                    <th class="text-end">Harga</th>
                                    <th class="text-end">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($tagihan->tagihanDetail as $detail)
                                    <tr>
                                        <td>{{ $detail->deskripsi }}</td>
                                        <td class="text-end">{{ number_format((float) $detail->jumlah, 0, ',', '.') }}</td>
                                        <td class="text-end">{{ number_format((float) $detail->harga_satuan, 0, ',', '.') }}</td>
                                        <td class="text-end">{{ number_format((float) $detail->subtotal, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <dl class="row mb-0">
                        <dt class="col-7">Total</dt>
                        <dd class="col-5 text-end">{{ number_format((float) $tagihan->total, 0, ',', '.') }}</dd>
                        <dt class="col-7">Sudah dibayar</dt>
                        <dd class="col-5 text-end">{{ number_format((float) $dibayar, 0, ',', '.') }}</dd>
                        <dt class="col-7 fw-bold">Sisa</dt>
                        <dd class="col-5 text-end fw-bold">{{ number_format((float) $sisa, 0, ',', '.') }}</dd>
                    </dl>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-header">Pembayaran</div>
                <div class="card-body">
                    <form method="post" action="{{ route($prefix.'.bayar', $tagihan) }}">
                        @csrf

                        <div class="mb-3">
                            <label for="metode_bayar_id" class="form-label">Metode Bayar</label>
                            <select name="metode_bayar_id" id="metode_bayar_id"
                                class="form-select @error('metode_bayar_id') is-invalid @enderror" required>
                                <option value="">Pilih metode</option>
                                @foreach ($metode as $m)
                                    <option value="{{ $m->id }}" @selected((string) old('metode_bayar_id') === (string) $m->id)>
                                        {{ $m->nama }}
                                    </option>
                                @endforeach
                            </select>
                            @error('metode_bayar_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="jumlah" class="form-label">Jumlah Bayar</label>
                            <input type="number" step="0.01" min="0.01" name="jumlah" id="jumlah"
                                class="form-control @error('jumlah') is-invalid @enderror"
                                value="{{ old('jumlah', $sisa) }}" required>
                            @error('jumlah')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text">Kembalian dihitung otomatis bila jumlah melebihi sisa.</div>
                        </div>

                        <div class="mb-3">
                            <label for="nama_bank" class="form-label">Nama Bank</label>
                            <input type="text" name="nama_bank" id="nama_bank" maxlength="100"
                                class="form-control @error('nama_bank') is-invalid @enderror"
                                value="{{ old('nama_bank') }}">
                            @error('nama_bank')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="nama_pengirim" class="form-label">Nama Pengirim</label>
                            <input type="text" name="nama_pengirim" id="nama_pengirim" maxlength="100"
                                class="form-control @error('nama_pengirim') is-invalid @enderror"
                                value="{{ old('nama_pengirim') }}">
                            @error('nama_pengirim')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-3">
                            <label for="no_referensi" class="form-label">No. Referensi Transfer</label>
                            <input type="text" name="no_referensi" id="no_referensi" maxlength="100"
                                class="form-control @error('no_referensi') is-invalid @enderror"
                                value="{{ old('no_referensi') }}">
                            @error('no_referensi')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text">Wajib untuk transfer, opsional untuk tunai.</div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">Bayar</button>
                            <a href="{{ route($prefix.'.index') }}" class="btn btn-secondary">Kembali</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
