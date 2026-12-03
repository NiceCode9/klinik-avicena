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
                <div class="card-header">Tagihan {{ $tagihan->no_tagihan }}</div>
                <div class="card-body">
                    <p class="mb-1"><span class="fw-semibold">{{ $pasien }}</span></p>
                    <p class="text-muted small mb-3">Total {{ number_format((float) $tagihan->total, 0, ',', '.') }}</p>

                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Komponen</th>
                                    <th class="text-end">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($tagihan->tagihanDetail as $detail)
                                    <tr>
                                        <td>{{ $detail->deskripsi }}</td>
                                        <td class="text-end">{{ number_format((float) $detail->subtotal, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card">
                <div class="card-header">Pembatalan</div>
                <div class="card-body">
                    <form method="post" action="{{ route($prefix.'.batalkan', $tagihan) }}">
                        @csrf

                        <div class="mb-3">
                            <label for="alasan" class="form-label">Alasan Pembatalan</label>
                            <textarea name="alasan" id="alasan" rows="3" maxlength="255"
                                class="form-control @error('alasan') is-invalid @enderror" required>{{ old('alasan') }}</textarea>
                            @error('alasan')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text">Pembatalan bersifat final. Stok obat tidak kembali.</div>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-outline-danger">Batalkan Tagihan</button>
                            <a href="{{ route($prefix.'.index') }}" class="btn btn-secondary">Kembali</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
