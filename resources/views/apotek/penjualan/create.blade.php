@extends('layouts.app')

@section('title', 'Penjualan Baru')
@section('page-title', 'Penjualan Baru')

@section('content')
    <form method="post" action="{{ route('penjualan-umum.store') }}">
        @csrf

        @include('apotek.penjualan._form')

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">Simpan</button>
            <a href="{{ route('penjualan-umum.index') }}" class="btn btn-secondary">Batal</a>
        </div>
    </form>
@endsection

@push('scripts')
    @include('apotek.penjualan._scripts')
@endpush
