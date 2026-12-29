<div class="card mb-3">
    <div class="card-header">Dokter Radiologi *</div>
    <div class="card-body">
        <select name="dokter_id" id="dokter_id" class="form-select" required>
            <option value="">-- pilih dokter --</option>
        </select>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">Pemeriksaan Radiologi *</div>
    <div class="card-body">
        @foreach ($pemeriksaan as $p)
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="radiologi_ids[]" value="{{ $p->id }}" id="rad_{{ $p->id }}"
                    @checked(in_array((string) $p->id, (array) old('radiologi_ids', [])))>
                <label class="form-check-label" for="rad_{{ $p->id }}">{{ $p->kode }} - {{ $p->nama }} (Rp {{ number_format($p->harga_umum, 0, ',', '.') }})</label>
            </div>
        @endforeach
    </div>
</div>

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary">Simpan</button>
    <a href="{{ route('radiologi-mandiri.index') }}" class="btn btn-secondary">Batal</a>
</div>
