@php
    $baris = old('parameter', isset($pemeriksaanLab)
        ? $pemeriksaanLab->parameterLab->map(fn ($p) => [
            'id' => $p->id,
            'nama_parameter' => $p->nama_parameter,
            'bidang' => $p->bidang,
            'kode_loinc' => $p->kode_loinc,
            'nama_loinc' => $p->nama_loinc,
            'satuan' => $p->satuan,
            'satuan_ucum' => $p->satuan_ucum,
            'jenis_nilai' => $p->jenis_nilai,
            'nilai_rujukan_min' => $p->nilai_rujukan_min,
            'nilai_rujukan_max' => $p->nilai_rujukan_max,
            'nilai_rujukan_min_perempuan' => $p->nilai_rujukan_min_perempuan,
            'nilai_rujukan_max_perempuan' => $p->nilai_rujukan_max_perempuan,
            'keterangan_rujukan' => $p->keterangan_rujukan,
        ])->all()
        : []);
    $baris = $baris ?: [[]];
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

<div class="row">
    <div class="col-md-4 mb-3">
        <label for="kode" class="form-label">Kode</label>
        <input type="text" id="kode" name="kode" maxlength="20"
            class="form-control @error('kode') is-invalid @enderror"
            value="{{ old('kode', $pemeriksaanLab->kode ?? '') }}">
        @error('kode')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-8 mb-3">
        <label for="nama" class="form-label">Nama Pemeriksaan</label>
        <input type="text" id="nama" name="nama" maxlength="150"
            class="form-control @error('nama') is-invalid @enderror"
            value="{{ old('nama', $pemeriksaanLab->nama ?? '') }}">
        @error('nama')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="row">
    <div class="col-md-4 mb-3">
        <label for="bidang" class="form-label">Bidang (opsional)</label>
        <input type="text" id="bidang" name="bidang" maxlength="50"
            class="form-control @error('bidang') is-invalid @enderror"
            value="{{ old('bidang', $pemeriksaanLab->bidang ?? '') }}">
        @error('bidang')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="row">
    <div class="col-md-4 mb-3">
        <label for="kode_loinc" class="form-label">Kode LOINC (opsional)</label>
        <div class="input-group">
            <input type="text" id="kode_loinc" name="kode_loinc" maxlength="20" disabled
                class="form-control @error('kode_loinc') is-invalid @enderror"
                value="{{ old('kode_loinc', $pemeriksaanLab->kode_loinc ?? '') }}">
            <input type="hidden" name="kode_loinc"
                value="{{ old('kode_loinc', $pemeriksaanLab->kode_loinc ?? '') }}">
            @include('satusehat.terminologi._tombol', [
                'sistem' => 'loinc',
                'kodeName' => 'kode_loinc',
                'displayName' => 'nama_loinc',
            ])
        </div>
        @error('kode_loinc')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-8 mb-3">
        <label for="nama_loinc" class="form-label">Nama LOINC (opsional)</label>
        <input type="text" id="nama_loinc" name="nama_loinc" maxlength="255" disabled
            class="form-control @error('nama_loinc') is-invalid @enderror"
            value="{{ old('nama_loinc', $pemeriksaanLab->nama_loinc ?? '') }}">
        <input type="hidden" name="nama_loinc"
            value="{{ old('nama_loinc', $pemeriksaanLab->nama_loinc ?? '') }}">
        @error('nama_loinc')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="row">
    <div class="col-md-4 mb-3">
        <label for="kode_spesimen" class="form-label">Kode Spesimen SNOMED (opsional)</label>
        <div class="input-group">
            <input type="text" id="kode_spesimen" name="kode_spesimen" maxlength="30" disabled
                class="form-control @error('kode_spesimen') is-invalid @enderror"
                value="{{ old('kode_spesimen', $pemeriksaanLab->kode_spesimen ?? '') }}">
            <input type="hidden" name="kode_spesimen"
                value="{{ old('kode_spesimen', $pemeriksaanLab->kode_spesimen ?? '') }}">
            @include('satusehat.terminologi._tombol', [
                'sistem' => 'specimen',
                'kodeName' => 'kode_spesimen',
                'displayName' => 'nama_spesimen',
            ])
        </div>
        @error('kode_spesimen')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-8 mb-3">
        <label for="nama_spesimen" class="form-label">Nama Spesimen (opsional)</label>
        <input type="text" id="nama_spesimen" name="nama_spesimen" maxlength="100" disabled
            class="form-control @error('nama_spesimen') is-invalid @enderror"
            value="{{ old('nama_spesimen', $pemeriksaanLab->nama_spesimen ?? '') }}">
        <input type="hidden" name="nama_spesimen"
            value="{{ old('nama_spesimen', $pemeriksaanLab->nama_spesimen ?? '') }}">
        @error('nama_spesimen')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="row">
    <div class="col-md-4 mb-3">
        <label for="tarif" class="form-label">Tarif (Rp)</label>
        <input type="number" id="tarif" name="tarif" min="0" step="0.01"
            class="form-control @error('tarif') is-invalid @enderror"
            value="{{ old('tarif', $pemeriksaanLab->tarif ?? 0) }}">
        @error('tarif')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-8 d-flex align-items-end mb-3">
        <div class="form-check">
            <input type="hidden" name="aktif" value="0">
            <input type="checkbox" id="aktif" name="aktif" value="1" class="form-check-input"
                @checked(old('aktif', $pemeriksaanLab->aktif ?? true))>
            <label for="aktif" class="form-check-label">Aktif</label>
        </div>
    </div>
</div>

<h6 class="mt-3 mb-1">Parameter Pemeriksaan</h6>
<p class="text-muted small mb-2">Urutan mengikuti urutan baris; baris bernama kosong diabaikan. Pilih parameter yang sudah ada dari katalog agar tidak dibuat dobel. Mengubah baris yang dipakai bersama akan mengubah panel lain juga.</p>

@php($katalog = $parameterKatalog ?? collect())
@if ($katalog->isNotEmpty())
    <div class="mb-3">
        <label for="parameter_ids" class="form-label">Tambah parameter dari katalog</label>
        <select name="parameter_ids[]" id="parameter_ids" multiple class="form-select" style="height:140px">
            @foreach ($katalog as $itemKatalog)
                <option value="{{ $itemKatalog->id }}" @selected(in_array($itemKatalog->id, (array) old('parameter_ids', [])))>
                    {{ $itemKatalog->nama_parameter }}@if ($itemKatalog->satuan) — {{ $itemKatalog->satuan }}@endif
                </option>
            @endforeach
        </select>
        <div class="form-text">Pilih satu atau beberapa parameter yang sudah ada.</div>
    </div>
@endif

<div class="table-responsive">
    <table class="table table-sm align-middle" id="tabel-parameter">
        <thead class="table-light">
            <tr>
                <th>Nama Parameter</th>
                <th style="width:110px">Kode LOINC</th>
                <th style="width:150px">Nama LOINC</th>
                <th style="width:110px">Satuan</th>
                <th style="width:90px">UCUM</th>
                <th style="width:120px">Jenis</th>
                <th style="width:110px">Rujukan Min</th>
                <th style="width:110px">Rujukan Max</th>
                <th style="width:200px">Keterangan</th>
                <th style="width:160px"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($baris as $index => $item)
                @include('master.pemeriksaan_lab._baris_parameter', ['index' => $index, 'baris' => $item])
            @endforeach
        </tbody>
    </table>
</div>

<button type="button" class="btn btn-sm btn-outline-primary" id="tambah-parameter">
    <i class="bi bi-plus-lg"></i> Tambah Baris
</button>

<hr class="my-4">

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary">Simpan</button>
    <a href="{{ route('pemeriksaan-lab.index') }}" class="btn btn-secondary">Batal</a>
</div>

@include('satusehat.terminologi._modal')

<template id="template-parameter">
    @include('master.pemeriksaan_lab._baris_parameter', ['index' => '__INDEX__', 'baris' => []])
</template>

@push('scripts')
    <script>
        (function () {
            var tabel = document.querySelector('#tabel-parameter tbody');
            var template = document.getElementById('template-parameter');
            var berikutnya = {{ count($baris) }};

            function aturTombolGeser() {
                var barisSemua = tabel.querySelectorAll('tr.baris-parameter');
                barisSemua.forEach(function (baris, indeks) {
                    var naik = baris.querySelector('.geser-naik');
                    var turun = baris.querySelector('.geser-turun');
                    if (naik) {
                        naik.disabled = indeks === 0;
                    }
                    if (turun) {
                        turun.disabled = indeks === barisSemua.length - 1;
                    }
                });
            }

            document.getElementById('tambah-parameter').addEventListener('click', function () {
                var baris = template.content.cloneNode(true);
                baris.querySelectorAll('input, select, .pilih-terminologi, .hapus-terminologi').forEach(function (el) {
                    if (el.name) {
                        el.name = el.name.replace('__INDEX__', berikutnya);
                    }
                    if (el.dataset.kodeName) {
                        el.dataset.kodeName = el.dataset.kodeName.replace('__INDEX__', berikutnya);
                    }
                    if (el.dataset.displayName) {
                        el.dataset.displayName = el.dataset.displayName.replace('__INDEX__', berikutnya);
                    }
                });
                tabel.appendChild(baris);
                berikutnya++;
                aturTombolGeser();
            });

            tabel.addEventListener('click', function (event) {
                var tombolHapus = event.target.closest('.hapus-parameter');
                if (tombolHapus) {
                    tombolHapus.closest('tr').remove();
                    aturTombolGeser();
                    return;
                }

                var tombolNaik = event.target.closest('.geser-naik');
                if (tombolNaik) {
                    var barisNaik = tombolNaik.closest('tr');
                    var sebelumnya = barisNaik.previousElementSibling;
                    if (sebelumnya) {
                        tabel.insertBefore(barisNaik, sebelumnya);
                        aturTombolGeser();
                    }
                    return;
                }

                var tombolTurun = event.target.closest('.geser-turun');
                if (tombolTurun) {
                    var barisTurun = tombolTurun.closest('tr');
                    var berikutnyaBaris = barisTurun.nextElementSibling;
                    if (berikutnyaBaris) {
                        tabel.insertBefore(berikutnyaBaris, barisTurun);
                        aturTombolGeser();
                    }
                }
            });

            aturTombolGeser();
        })();
    </script>
@endpush
