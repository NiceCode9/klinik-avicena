<div class="card mb-3">
    <div class="card-header">Pemeriksaan Lab</div>
    <div class="card-body">
        <div class="mb-3" style="max-width:420px">
            <label class="form-label" for="dokter_lab_id">Dokter Lab</label>
            <select name="dokter_lab_id" id="dokter_lab_id" class="form-select">
                <option value="">-- pilih dokter lab --</option>
                @foreach ($dokterLabList as $dokter)
                    <option value="{{ $dokter->id }}" @selected((string) old('dokter_lab_id') === (string) $dokter->id)>{{ $dokter->nama }}</option>
                @endforeach
            </select>
        </div>
        @forelse ($pemeriksaanLab as $p)
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="pemeriksaan_lab_ids[]" value="{{ $p->id }}" id="lab_{{ $p->id }}"
                    @checked(in_array((string) $p->id, (array) old('pemeriksaan_lab_ids', [])))>
                <label class="form-check-label" for="lab_{{ $p->id }}">{{ $p->kode }} - {{ $p->nama }} (Rp {{ number_format($p->tarif, 0, ',', '.') }})</label>
            </div>
        @empty
            <p class="text-muted mb-0">Belum ada pemeriksaan lab aktif.</p>
        @endforelse
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Pemeriksaan Radiologi</div>
    <div class="card-body">
        <div class="mb-3" style="max-width:420px">
            <label class="form-label" for="dokter_radiologi_id">Dokter Radiologi</label>
            <select name="dokter_radiologi_id" id="dokter_radiologi_id" class="form-select">
                <option value="">-- pilih dokter radiologi --</option>
                @foreach ($dokterRadiologiList as $dokter)
                    <option value="{{ $dokter->id }}" @selected((string) old('dokter_radiologi_id') === (string) $dokter->id)>{{ $dokter->nama }}</option>
                @endforeach
            </select>
        </div>
        @forelse ($pemeriksaanRadiologi as $p)
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="radiologi_ids[]" value="{{ $p->id }}" id="rad_{{ $p->id }}"
                    @checked(in_array((string) $p->id, (array) old('radiologi_ids', [])))>
                <label class="form-check-label" for="rad_{{ $p->id }}">{{ $p->kode }} - {{ $p->nama }} (Rp {{ number_format($p->harga_umum, 0, ',', '.') }})</label>
            </div>
        @empty
            <p class="text-muted mb-0">Belum ada pemeriksaan radiologi aktif.</p>
        @endforelse
    </div>
</div>

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary">Simpan</button>
    <a href="{{ route('penunjang-mandiri.index') }}" class="btn btn-secondary">Batal</a>
</div>
