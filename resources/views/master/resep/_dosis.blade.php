@php
    $item = $item ?? [];
    $labelJumlah = $labelJumlah ?? 'Jumlah';
    $namaDasar = $namaDasar ?? "items[{$index}]";
    $atributWajib = ($wajibDiisi ?? true) ? 'required' : '';
@endphp

<div class="row g-2">
    @include('master.resep._preset')
    <div class="col-md-2">
        <label class="form-label">{{ $labelJumlah }}</label>
        <input type="number" step="0.001" min="0.001" {{ $atributWajib }} class="form-control"
            name="{{ $namaDasar }}[jumlah]" value="{{ $item['jumlah'] ?? '' }}" data-field="jumlah">
    </div>
    <div class="col-md-2">
        <label class="form-label">Dosis</label>
        <input type="number" step="0.001" min="0.001" {{ $atributWajib }} class="form-control"
            name="{{ $namaDasar }}[dosis]" value="{{ $item['dosis'] ?? '' }}" data-field="dosis">
    </div>
    <div class="col-md-2">
        <label class="form-label">Satuan Dosis</label>
        <input type="text" list="satuan-dosis-list" {{ $atributWajib }} maxlength="30" class="form-control"
            name="{{ $namaDasar }}[satuan_dosis]" value="{{ $item['satuan_dosis'] ?? '' }}" data-field="satuan_dosis">
    </div>
    <div class="col-md-2">
        <label class="form-label">Frekuensi</label>
        <input type="number" min="1" {{ $atributWajib }} class="form-control"
            name="{{ $namaDasar }}[frekuensi]" value="{{ $item['frekuensi'] ?? '' }}" data-field="frekuensi">
    </div>
    <div class="col-md-2">
        <label class="form-label">Periode</label>
        <div class="input-group">
            <input type="number" min="1" {{ $atributWajib }} class="form-control"
                name="{{ $namaDasar }}[periode]" value="{{ $item['periode'] ?? '' }}" data-field="periode">
            <select class="form-select" name="{{ $namaDasar }}[satuan_periode]" data-field="satuan_periode">
                @foreach (['jam' => 'Jam', 'hari' => 'Hari', 'minggu' => 'Minggu'] as $kode => $nama)
                    <option value="{{ $kode }}" @selected(($item['satuan_periode'] ?? 'hari') === $kode)>{{ $nama }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="col-md-2">
        <label class="form-label">Rute</label>
        <select class="form-select" {{ $atributWajib }} name="{{ $namaDasar }}[kode_rute]" data-field="kode_rute">
            @foreach (\App\Services\Erm\ResepService::RUTE as $kode => $nama)
                <option value="{{ $kode }}" @selected(($item['kode_rute'] ?? 'PO') === $kode)>{{ $kode }} - {{ $nama }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-2">
        <label class="form-label">Lama (hari)</label>
        <input type="number" min="1" {{ $atributWajib }} class="form-control"
            name="{{ $namaDasar }}[lama_hari]" value="{{ $item['lama_hari'] ?? '' }}" data-field="lama_hari">
    </div>
    <div class="col-md-10">
        <label class="form-label">Aturan Tambahan</label>
        <input type="text" maxlength="255" class="form-control" placeholder="mis. diminum setelah makan"
            name="{{ $namaDasar }}[aturan_tambahan]" value="{{ $item['aturan_tambahan'] ?? '' }}" data-field="aturan_tambahan">
    </div>
</div>
