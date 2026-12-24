<div class="card mb-3">
    <div class="card-header">Dokter Lab *</div>
    <div class="card-body">
        <select name="dokter_id" id="dokter_id" class="form-select" required>
            <option value="">-- pilih dokter --</option>
        </select>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Pemeriksaan Lab *</div>
    <div class="card-body">
        @foreach ($pemeriksaan as $p)
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="pemeriksaan_lab_ids[]" value="{{ $p->id }}" id="lab_{{ $p->id }}"
                    @checked(in_array((string) $p->id, (array) old('pemeriksaan_lab_ids', [])))>
                <label class="form-check-label" for="lab_{{ $p->id }}">{{ $p->kode }} - {{ $p->nama }} (Rp {{ number_format($p->tarif, 0, ',', '.') }})</label>
            </div>
        @endforeach
    </div>
</div>

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary">Simpan</button>
    <a href="{{ route('lab-mandiri.index') }}" class="btn btn-secondary">Batal</a>
</div>
