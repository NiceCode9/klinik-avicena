@php
    $item = $item ?? [];
@endphp

<div class="card mb-3 item-card" data-jenis="racikan" data-index="{{ $index }}">
    <div class="card-header d-flex justify-content-between align-items-center py-2">
        <span>Racikan</span>
        <button type="button" class="btn btn-sm btn-outline-danger" data-hapus>Hapus</button>
    </div>
    <div class="card-body">
        <input type="hidden" name="items[{{ $index }}][jenis]" value="racikan">
        <div class="row g-2 mb-2">
            <div class="col-md-4">
                <label class="form-label">Nama Racikan</label>
                <input type="text" maxlength="150" class="form-control"
                    name="items[{{ $index }}][nama_racikan]" value="{{ $item['nama_racikan'] ?? '' }}" data-field="nama_racikan">
            </div>
            <div class="col-md-4">
                <label class="form-label">Template Racikan</label>
                <select class="form-select" data-racikan-template>
                    <option value="">- pilih template -</option>
                    @foreach ($racikanList as $racikan)
                        <option value="{{ $racikan->id }}">{{ $racikan->nama_menu }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Jumlah Bungkus</label>
                <input type="number" step="0.01" min="0.01" required class="form-control"
                    name="items[{{ $index }}][jumlah]" value="{{ $item['jumlah'] ?? '' }}" data-field="jumlah">
            </div>
        </div>

        <div class="border-top pt-2 mb-2">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="fw-semibold">Bahan Racikan</span>
                <button type="button" class="btn btn-sm btn-outline-primary" data-tambah-bahan>Tambah Bahan</button>
            </div>
            <div data-bahan-list>
                @foreach (($item['bahan'] ?? []) as $bahanIndex => $bahan)
                    @include('master.resep._bahan', ['index' => $index, 'bahanIndex' => $bahanIndex, 'bahan' => $bahan])
                @endforeach
            </div>
        </div>

        @include('master.resep._dosis', ['index' => $index, 'item' => $item])
    </div>
</div>
