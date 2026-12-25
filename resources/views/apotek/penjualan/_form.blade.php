@php
    $baris = old('detail', []);
    $baris = is_array($baris) && $baris !== [] ? $baris : [[]];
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
    <div class="card-header">Data Pembeli</div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <label for="pasien_cari" class="form-label">Pasien (opsional)</label>
                <input type="hidden" name="pasien_id" id="pasien_id" value="{{ old('pasien_id') }}">
                <input type="text" id="pasien_cari" class="form-control cari-pasien" autocomplete="off"
                    placeholder="Ketik nama atau nomor rekam medis"
                    value="{{ ! empty($pasienTerpilih) ? $pasienTerpilih->no_rekam_medis.' - '.$pasienTerpilih->nama_lengkap : '' }}">
                <div class="list-group list-group-flush hasil-pasien"></div>
                <div class="form-text">Kosongkan pasien bila pembeli umum.</div>
            </div>
            <div class="col-md-6">
                <label for="nama_pembeli" class="form-label">Nama Pembeli</label>
                <input type="text" id="nama_pembeli" name="nama_pembeli" maxlength="150"
                    class="form-control @error('nama_pembeli') is-invalid @enderror"
                    value="{{ old('nama_pembeli') }}">
                @error('nama_pembeli')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
                <div class="form-text">Wajib bila pasien tidak dipilih.</div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Rincian Obat</div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-sm align-middle" id="tabel-detail">
                <thead class="table-light">
                    <tr>
                        <th>Obat</th>
                        <th style="width:130px">Jumlah</th>
                        <th style="width:50px"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($baris as $index => $item)
                        @include('apotek.penjualan._baris', ['index' => $index, 'baris' => $item])
                    @endforeach
                </tbody>
            </table>
        </div>

        <button type="button" class="btn btn-sm btn-outline-primary" id="tambah-detail">
            <i class="bi bi-plus-lg"></i> Tambah Baris
        </button>
    </div>
</div>

<template id="template-detail">
    @include('apotek.penjualan._baris', ['index' => '__INDEX__', 'baris' => []])
</template>
