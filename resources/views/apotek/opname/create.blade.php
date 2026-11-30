@extends('layouts.app')

@section('title', 'Mulai Stock Opname')
@section('page-title', 'Mulai Stock Opname')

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

    @if ($drafAktif)
        <div class="alert alert-warning">
            Masih ada draf opname <strong>{{ $drafAktif->no_opname }}</strong>.
            Selesaikan atau batalkan draf tersebut sebelum membuat opname baru.
            <a href="{{ route('opname.show', $drafAktif) }}" class="alert-link">Lihat draf</a>.
        </div>
    @else
        <div class="card mb-3">
            <div class="card-header">Data Opname</div>
            <div class="card-body">
                <form method="post" action="{{ route('opname.store') }}">
                    @csrf
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label for="tanggal" class="form-label">Tanggal</label>
                            <input type="date" id="tanggal" name="tanggal"
                                class="form-control @error('tanggal') is-invalid @enderror"
                                value="{{ old('tanggal', today()->toDateString()) }}">
                            @error('tanggal')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-md-8">
                            <label for="catatan" class="form-label">Catatan</label>
                            <input type="text" id="catatan" name="catatan" maxlength="255"
                                class="form-control @error('catatan') is-invalid @enderror"
                                value="{{ old('catatan') }}">
                            @error('catatan')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>

                    <div class="alert alert-info mt-3 mb-0">
                        Semua batch akan dipotret saat draf dibuat. Stok fisik awal sama dengan stok sistem.
                    </div>

                    <div class="d-flex gap-2 mt-3">
                        <button type="submit" class="btn btn-primary">Mulai Opname</button>
                        <a href="{{ route('opname.index') }}" class="btn btn-secondary">Batal</a>
                    </div>
                </form>
            </div>
        </div>
    @endif
@endsection
