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
    <div class="col-md-6 mb-3">
        <label for="nama_parameter" class="form-label">Nama Parameter</label>
        <input type="text" id="nama_parameter" name="nama_parameter" maxlength="150" required
            class="form-control @error('nama_parameter') is-invalid @enderror"
            value="{{ old('nama_parameter', $parameterLab->nama_parameter ?? '') }}">
        @error('nama_parameter')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-3 mb-3">
        <label for="bidang" class="form-label">Bidang</label>
        <input type="text" id="bidang" name="bidang" maxlength="50"
            class="form-control @error('bidang') is-invalid @enderror"
            value="{{ old('bidang', $parameterLab->bidang ?? '') }}" placeholder="mis. HEMATOLOGI">
        @error('bidang')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-3 mb-3">
        <label for="jenis_nilai" class="form-label">Jenis Nilai</label>
        <select id="jenis_nilai" name="jenis_nilai" class="form-select @error('jenis_nilai') is-invalid @enderror">
            <option value="numerik" @selected(old('jenis_nilai', $parameterLab->jenis_nilai ?? 'numerik') === 'numerik')>Numerik</option>
            <option value="kualitatif" @selected(old('jenis_nilai', $parameterLab->jenis_nilai ?? '') === 'kualitatif')>Kualitatif</option>
        </select>
        @error('jenis_nilai')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="row">
    <div class="col-md-4 mb-3">
        <label for="kode_loinc" class="form-label">Kode LOINC</label>
        <div class="input-group">
            <input type="text" id="kode_loinc" name="kode_loinc" maxlength="20" disabled
                class="form-control @error('kode_loinc') is-invalid @enderror"
                value="{{ old('kode_loinc', $parameterLab->kode_loinc ?? '') }}">
            <input type="hidden" name="kode_loinc"
                value="{{ old('kode_loinc', $parameterLab->kode_loinc ?? '') }}">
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
        <label for="nama_loinc" class="form-label">Nama LOINC</label>
        <input type="text" id="nama_loinc" name="nama_loinc" maxlength="255" disabled
            class="form-control @error('nama_loinc') is-invalid @enderror"
            value="{{ old('nama_loinc', $parameterLab->nama_loinc ?? '') }}">
        <input type="hidden" name="nama_loinc"
            value="{{ old('nama_loinc', $parameterLab->nama_loinc ?? '') }}">
        @error('nama_loinc')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="row">
    <div class="col-md-3 mb-3">
        <label for="satuan" class="form-label">Satuan</label>
        <input type="text" id="satuan" name="satuan" maxlength="50"
            class="form-control @error('satuan') is-invalid @enderror"
            value="{{ old('satuan', $parameterLab->satuan ?? '') }}">
        @error('satuan')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-3 mb-3">
        <label for="satuan_ucum" class="form-label">Satuan UCUM</label>
        <input type="text" id="satuan_ucum" name="satuan_ucum" maxlength="30"
            class="form-control @error('satuan_ucum') is-invalid @enderror"
            value="{{ old('satuan_ucum', $parameterLab->satuan_ucum ?? '') }}">
        @error('satuan_ucum')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-3 mb-3">
        <label for="nilai_rujukan_min" class="form-label">Nilai Rujukan Min (Laki-laki)</label>
        <input type="number" step="0.001" id="nilai_rujukan_min" name="nilai_rujukan_min"
            class="form-control @error('nilai_rujukan_min') is-invalid @enderror"
            value="{{ old('nilai_rujukan_min', $parameterLab->nilai_rujukan_min ?? '') }}">
        @error('nilai_rujukan_min')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-3 mb-3">
        <label for="nilai_rujukan_max" class="form-label">Nilai Rujukan Max (Laki-laki)</label>
        <input type="number" step="0.001" id="nilai_rujukan_max" name="nilai_rujukan_max"
            class="form-control @error('nilai_rujukan_max') is-invalid @enderror"
            value="{{ old('nilai_rujukan_max', $parameterLab->nilai_rujukan_max ?? '') }}">
        @error('nilai_rujukan_max')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="row">
    <div class="col-md-3 mb-3">
        <label for="nilai_rujukan_min_perempuan" class="form-label">Nilai Rujukan Min (Perempuan)</label>
        <input type="number" step="0.001" id="nilai_rujukan_min_perempuan" name="nilai_rujukan_min_perempuan"
            class="form-control @error('nilai_rujukan_min_perempuan') is-invalid @enderror"
            value="{{ old('nilai_rujukan_min_perempuan', $parameterLab->nilai_rujukan_min_perempuan ?? '') }}">
        @error('nilai_rujukan_min_perempuan')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-3 mb-3">
        <label for="nilai_rujukan_max_perempuan" class="form-label">Nilai Rujukan Max (Perempuan)</label>
        <input type="number" step="0.001" id="nilai_rujukan_max_perempuan" name="nilai_rujukan_max_perempuan"
            class="form-control @error('nilai_rujukan_max_perempuan') is-invalid @enderror"
            value="{{ old('nilai_rujukan_max_perempuan', $parameterLab->nilai_rujukan_max_perempuan ?? '') }}">
        @error('nilai_rujukan_max_perempuan')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="mb-3">
    <label for="keterangan_rujukan" class="form-label">Keterangan Rujukan</label>
    <input type="text" id="keterangan_rujukan" name="keterangan_rujukan" maxlength="255"
        class="form-control @error('keterangan_rujukan') is-invalid @enderror"
        value="{{ old('keterangan_rujukan', $parameterLab->keterangan_rujukan ?? '') }}"
        placeholder="mis. L: 13.4 - 17.7 g/dL; P: 11.4 - 15.1 g/dL">
    @error('keterangan_rujukan')
        <div class="invalid-feedback">{{ $message }}</div>
    @enderror
</div>

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary">Simpan</button>
    <a href="{{ route('parameter-lab.index') }}" class="btn btn-secondary">Batal</a>
</div>

@include('satusehat.terminologi._modal')
