@php
    $item = $item ?? [];
    $bahan = $bahan ?? [];
@endphp

<div class="row g-2 align-items-end mb-2" data-bahan-row>
    <div class="col-md-5">
        <label class="form-label">Bahan</label>
        <select class="form-select" name="items[{{ $index }}][bahan][{{ $bahanIndex }}][obat_id]" data-field="obat_id">
            <option value="">- pilih obat -</option>
            @foreach ($obatList as $obat)
                <option value="{{ $obat->id }}" @selected((string) ($bahan['obat_id'] ?? '') === (string) $obat->id)>
                    {{ $obat->nama }} (stok {{ (float) $obat->stok_tersedia }})
                </option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label class="form-label">Jumlah</label>
        <input type="number" step="0.001" min="0.001" class="form-control"
            name="items[{{ $index }}][bahan][{{ $bahanIndex }}][jumlah_bahan]" value="{{ $bahan['jumlah_bahan'] ?? '' }}" data-field="jumlah_bahan">
    </div>
    <div class="col-md-3">
        <label class="form-label">Satuan</label>
        <select class="form-select" name="items[{{ $index }}][bahan][{{ $bahanIndex }}][satuan_id]" data-field="satuan_id">
            <option value="">- pilih satuan -</option>
            @foreach ($satuanList as $satuan)
                <option value="{{ $satuan->id }}" @selected((string) ($bahan['satuan_id'] ?? '') === (string) $satuan->id)>{{ $satuan->nama }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <button type="button" class="btn btn-outline-danger w-100" data-hapus-bahan>Hapus</button>
    </div>
</div>
