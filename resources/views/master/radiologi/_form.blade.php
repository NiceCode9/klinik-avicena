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
    <div class="col-md-3 mb-3">
        <label for="kode" class="form-label">Kode</label>
        <input type="text" id="kode" name="kode" maxlength="20" required
            class="form-control @error('kode') is-invalid @enderror"
            value="{{ old('kode', $radiologi->kode ?? '') }}">
        @error('kode')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-6 mb-3">
        <label for="nama" class="form-label">Nama Pemeriksaan</label>
        <input type="text" id="nama" name="nama" maxlength="150" required
            class="form-control @error('nama') is-invalid @enderror"
            value="{{ old('nama', $radiologi->nama ?? '') }}">
        @error('nama')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-3 mb-3">
        <label for="bidang" class="form-label">Bidang</label>
        <input type="text" id="bidang" name="bidang" maxlength="50"
            class="form-control @error('bidang') is-invalid @enderror"
            value="{{ old('bidang', $radiologi->bidang ?? '') }}" placeholder="mis. XRAY">
        @error('bidang')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>
</div>

<div class="row">
    <div class="col-md-4 mb-3">
        <label for="harga_umum" class="form-label">Harga Umum (Rp)</label>
        <input type="number" step="0.01" min="0" id="harga_umum" name="harga_umum" required
            class="form-control @error('harga_umum') is-invalid @enderror"
            value="{{ old('harga_umum', $radiologi->harga_umum ?? '') }}">
        @error('harga_umum')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-4 mb-3">
        <label for="harga_bpjs" class="form-label">Harga BPJS (Rp)</label>
        <input type="number" step="0.01" min="0" id="harga_bpjs" name="harga_bpjs"
            class="form-control @error('harga_bpjs') is-invalid @enderror"
            value="{{ old('harga_bpjs', $radiologi->harga_bpjs ?? '') }}">
        @error('harga_bpjs')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
        <div class="form-text">Opsional; tidak dipakai penagihan saat ini.</div>
    </div>

    <div class="col-md-4 mb-3">
        <label class="form-label d-block">Aktif</label>
        <input type="hidden" name="aktif" value="0">
        <input type="checkbox" id="aktif" name="aktif" value="1" class="form-check-input"
            @checked(old('aktif', $radiologi->aktif ?? true))>
        <label for="aktif" class="form-check-label">Ya, pemeriksaan ini aktif</label>
    </div>
</div>

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary">Simpan</button>
    <a href="{{ route('radiologi.index') }}" class="btn btn-secondary">Batal</a>
</div>
