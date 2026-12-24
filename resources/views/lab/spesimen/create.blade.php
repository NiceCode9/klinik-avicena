@extends('layouts.app')

@section('title', 'Catat Pengambilan Spesimen')
@section('page-title', 'Catat Pengambilan Spesimen')

@section('content')
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="post" action="{{ route('spesimen.store') }}">
        @csrf
        <div class="card mb-3">
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label">Permintaan Lab *</label>
                    @if($permintaan)
                        <input type="hidden" name="permintaan_id" value="{{ $permintaan->id }}">
                        <div class="form-control bg-light">
                            {{ $permintaan->no_permintaan }}
                            @if($permintaan->kunjungan?->pasien)
                                — {{ $permintaan->kunjungan->pasien->nama_lengkap }}
                            @endif
                        </div>
                    @else
                        <input type="number" name="permintaan_id" value="{{ old('permintaan_id', $permintaanId ?? '') }}" class="form-control" required>
                    @endif
                </div>
                @include('lab.spesimen._fields')
            </div>
        </div>
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">Simpan</button>
            <a href="{{ route('spesimen.index') }}" class="btn btn-secondary">Batal</a>
        </div>
    </form>

    @include('satusehat.terminologi._modal')
@endsection
