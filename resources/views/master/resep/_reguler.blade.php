@php
    $item = $item ?? [];
    $namaDasar = $namaDasar ?? "items[{$index}]";
@endphp

<div class="card mb-3 item-card" data-jenis="reguler" data-index="{{ $index }}">
    <div class="card-header d-flex justify-content-between align-items-center py-2">
        <span>Obat</span>
        @unless ($sembunyikanHapus ?? false)
            <button type="button" class="btn btn-sm btn-outline-danger" data-hapus>Hapus</button>
        @endunless
    </div>
    <div class="card-body">
        <input type="hidden" name="{{ $namaDasar }}[jenis]" value="reguler">
        <div class="row g-2 mb-2">
            <div class="col-md-6">
                <label class="form-label">Obat</label>
                <select class="form-select" name="{{ $namaDasar }}[obat_id]" data-field="obat_id">
                    <option value="">- pilih obat -</option>
                    @foreach ($obatList as $obat)
                        <option value="{{ $obat->id }}"
                            data-kode="{{ $obat->kode }}"
                            data-jenis="{{ \App\Models\Master\Obat::GOLONGAN[$obat->golongan] ?? $obat->golongan }}"
                            data-sisa="{{ (float) $obat->stok_tersedia }}"
                            data-satuan="{{ $obat->satuan?->nama ?? '-' }}"
                            @selected((string) ($item['obat_id'] ?? '') === (string) $obat->id)>
                            {{ $obat->nama }} ({{ $obat->satuan?->nama }}) - stok {{ (float) $obat->stok_tersedia }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        @include('master.resep._dosis', ['index' => $index, 'item' => $item, 'namaDasar' => $namaDasar, 'wajibDiisi' => ! ($sembunyikanHapus ?? false)])
    </div>
</div>
