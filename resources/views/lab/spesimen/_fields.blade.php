<div class="mb-3">
    <label class="form-label">Kode Spesimen (SNOMED)</label>
    <div class="input-group">
        <input type="text" name="kode_spesimen" maxlength="30" disabled
            class="form-control" value="{{ old('kode_spesimen') }}" placeholder="Otomatis dari panel">
        <input type="hidden" name="kode_spesimen" value="{{ old('kode_spesimen') }}">
        @include('satusehat.terminologi._tombol', [
            'sistem' => 'specimen',
            'kodeName' => 'kode_spesimen',
            'displayName' => 'nama_spesimen',
        ])
    </div>
    <div class="form-text">Kosongkan untuk memakai kode dari panel pertama permintaan.</div>
</div>
<div class="mb-3">
    <label class="form-label">Nama Spesimen</label>
    <input type="text" name="nama_spesimen" maxlength="100" disabled
        class="form-control" value="{{ old('nama_spesimen') }}" placeholder="Otomatis dari panel">
    <input type="hidden" name="nama_spesimen" value="{{ old('nama_spesimen') }}">
</div>
<div class="mb-3">
    <label class="form-label">Status Awal</label>
    <select name="status" class="form-select">
        <option value="diambil" @selected(old('status', 'diambil') === 'diambil')>Diambil</option>
        <option value="menunggu_diambil" @selected(old('status') === 'menunggu_diambil')>Menunggu Diambil</option>
        <option value="diterima" @selected(old('status') === 'diterima')>Diterima</option>
    </select>
</div>
<div class="mb-3">
    <label class="form-label">Catatan</label>
    <textarea name="catatan" class="form-control" rows="2">{{ old('catatan') }}</textarea>
</div>
