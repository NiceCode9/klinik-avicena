<div class="modal fade" id="modal-resep" tabindex="-1" aria-labelledby="modal-resep-judul" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form id="form-resep-modal" method="post" action="{{ route('resep.store') }}">
            @csrf
            <input type="hidden" name="pemeriksaan_id" value="{{ $pemeriksaan->id }}">
            <input type="hidden" name="modal" value="modal-resep">

            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-resep-judul">Resep Elektronik</h5>
                    <button type="button" class="btn btn-sm btn-dark ms-3" id="copy-riwayat-modal"
                        data-url="{{ route('resep.riwayat', ['pemeriksaan_id' => $pemeriksaan->id]) }}">
                        Copy Riwayat e-Resep
                    </button>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <div class="btn-group mb-3" role="group" aria-label="Jenis resep">
                                <button type="button" class="btn btn-outline-primary active" id="mode-reguler">Obat Reguler</button>
                                <button type="button" class="btn btn-outline-primary" id="mode-racikan">Racikan</button>
                            </div>

                            <div id="panel-reguler" data-preset-scope>
                                @include('master.resep._preset')
                                @php
                                    $obatTerpilihOld = old('entri.obat_id')
                                        ? collect($obatList ?? [])->firstWhere('id', (int) old('entri.obat_id'))
                                        : null;
                                @endphp
                                <div class="mb-2">
                                    <label class="form-label">Kode</label>
                                    <input type="text" id="info-kode" class="form-control" readonly
                                        value="{{ $obatTerpilihOld?->kode ?? '' }}">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Obat</label>
                                    <div class="input-group">
                                        <input type="text" id="pilih-obat-nama" class="form-control" readonly
                                            placeholder="Klik tombol cari untuk memilih obat"
                                            value="{{ $obatTerpilihOld?->nama ?? '' }}">
                                        <button type="button" class="btn btn-dark" id="buka-list-obat">
                                            <i class="bi bi-search"></i> Cari
                                        </button>
                                    </div>
                                    <input type="hidden" name="entri[obat_id]" data-field="obat_id" id="entri-obat-id"
                                        value="{{ old('entri.obat_id', '') }}">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Jenis</label>
                                    <input type="text" id="info-jenis" class="form-control" readonly
                                        value="{{ $obatTerpilihOld ? (\App\Models\Master\Obat::GOLONGAN[$obatTerpilihOld->golongan] ?? $obatTerpilihOld->golongan) : '' }}">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Sisa</label>
                                    <input type="text" id="info-sisa" class="form-control" readonly
                                        value="{{ $obatTerpilihOld ? (float) $obatTerpilihOld->stok_tersedia : '' }}">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Satuan</label>
                                    <input type="text" id="info-satuan" class="form-control" readonly
                                        value="{{ $obatTerpilihOld?->satuan?->nama ?? '' }}">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Jumlah</label>
                                    <input type="number" step="0.001" min="0.001" name="entri[jumlah]" data-field="jumlah"
                                        class="form-control" value="{{ old('entri.jumlah', '') }}">
                                </div>
                                <div class="row g-2 mb-2">
                                    <div class="col-6">
                                        <label class="form-label">Dosis</label>
                                        <input type="number" step="0.001" min="0.001" name="entri[dosis]" data-field="dosis"
                                            class="form-control" value="{{ old('entri.dosis', '') }}">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">Satuan Dosis</label>
                                        <input type="text" list="satuan-dosis-list" maxlength="30" name="entri[satuan_dosis]"
                                            data-field="satuan_dosis" class="form-control" value="{{ old('entri.satuan_dosis', '') }}">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">Frekuensi</label>
                                        <input type="number" min="1" name="entri[frekuensi]" data-field="frekuensi"
                                            class="form-control" value="{{ old('entri.frekuensi', '') }}">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">Periode</label>
                                        <div class="input-group">
                                            <input type="number" min="1" name="entri[periode]" data-field="periode"
                                                class="form-control" value="{{ old('entri.periode', '') }}">
                                            <select class="form-select" name="entri[satuan_periode]" data-field="satuan_periode">
                                                @foreach (['jam' => 'Jam', 'hari' => 'Hari', 'minggu' => 'Minggu'] as $kodePeriode => $namaPeriode)
                                                    <option value="{{ $kodePeriode }}" @selected(old('entri.satuan_periode', 'hari') === $kodePeriode)>{{ $namaPeriode }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">Rute</label>
                                        <select class="form-select" name="entri[kode_rute]" data-field="kode_rute">
                                            @foreach (\App\Services\Erm\ResepService::RUTE as $kodeRute => $namaRute)
                                                <option value="{{ $kodeRute }}" @selected(old('entri.kode_rute', 'PO') === $kodeRute)>{{ $kodeRute }} - {{ $namaRute }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">Lama (hari)</label>
                                        <input type="number" min="1" name="entri[lama_hari]" data-field="lama_hari"
                                            class="form-control" value="{{ old('entri.lama_hari', '') }}">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Aturan Tambahan</label>
                                        <input type="text" maxlength="255" name="entri[aturan_tambahan]" data-field="aturan_tambahan"
                                            class="form-control" placeholder="mis. diminum setelah makan" value="{{ old('entri.aturan_tambahan', '') }}">
                                    </div>
                                </div>
                            </div>

                            <div id="panel-racikan" class="d-none" data-preset-scope>
                                @php
                                    $bahanAwal = old('entriRacikan.bahan', [[]]);
                                    $bahanAwal = is_array($bahanAwal) && $bahanAwal !== [] ? array_values($bahanAwal) : [[]];
                                @endphp
                                <div class="mb-2">
                                    <label class="form-label">Nama Racikan</label>
                                    <input type="text" maxlength="150" name="entriRacikan[nama_racikan]" data-field="nama_racikan"
                                        class="form-control" value="{{ old('entriRacikan.nama_racikan', '') }}">
                                </div>
                                <div class="mb-2">
                                    <label class="form-label">Template Racikan</label>
                                    <select class="form-select" data-racikan-template>
                                        <option value="">- pilih template -</option>
                                        @foreach ($racikanList ?? [] as $racikan)
                                            <option value="{{ $racikan->id }}">{{ $racikan->nama_menu }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <label class="form-label mb-0">Bahan Racikan</label>
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-tambah-bahan>Tambah Bahan</button>
                                    </div>
                                    <div data-bahan-list>
                                        @foreach ($bahanAwal as $bIdx => $bahanRow)
                                            <div class="border rounded p-2 mb-2" data-bahan-row>
                                                <div class="mb-2">
                                                    <label class="form-label">Bahan</label>
                                                    <select name="entriRacikan[bahan][{{ $bIdx }}][obat_id]" data-field="obat_id" class="form-select">
                                                        <option value="">- pilih obat -</option>
                                                        @foreach ($obatList ?? [] as $obat)
                                                            <option value="{{ $obat->id }}" @selected((string) ($bahanRow['obat_id'] ?? '') === (string) $obat->id)>
                                                                {{ $obat->nama }} ({{ $obat->satuan?->nama }}) - stok {{ (float) $obat->stok_tersedia }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="row g-2 mb-2">
                                                    <div class="col-6">
                                                        <label class="form-label">Jumlah</label>
                                                        <input type="number" step="0.001" min="0.001" name="entriRacikan[bahan][{{ $bIdx }}][jumlah_bahan]"
                                                            data-field="jumlah_bahan" class="form-control" value="{{ $bahanRow['jumlah_bahan'] ?? '' }}">
                                                    </div>
                                                    <div class="col-6">
                                                        <label class="form-label">Satuan</label>
                                                        <select name="entriRacikan[bahan][{{ $bIdx }}][satuan_id]" data-field="satuan_id" class="form-select">
                                                            <option value="">- pilih satuan -</option>
                                                            @foreach ($satuanList ?? [] as $satuan)
                                                                <option value="{{ $satuan->id }}" @selected((string) ($bahanRow['satuan_id'] ?? '') === (string) $satuan->id)>{{ $satuan->nama }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                </div>
                                                <button type="button" class="btn btn-sm btn-outline-danger w-100" data-hapus-bahan>Hapus Bahan</button>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="row g-2 mb-2">
                                    @include('master.resep._preset')
                                    <div class="col-6">
                                        <label class="form-label">Jumlah (bungkus/kapsul)</label>
                                        <input type="number" step="0.001" min="0.001" name="entriRacikan[jumlah]" data-field="jumlah"
                                            class="form-control" value="{{ old('entriRacikan.jumlah', '') }}">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">Dosis</label>
                                        <input type="number" step="0.001" min="0.001" name="entriRacikan[dosis]" data-field="dosis"
                                            class="form-control" value="{{ old('entriRacikan.dosis', '') }}">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">Satuan Dosis</label>
                                        <input type="text" list="satuan-dosis-list" maxlength="30" name="entriRacikan[satuan_dosis]"
                                            data-field="satuan_dosis" class="form-control" value="{{ old('entriRacikan.satuan_dosis', '') }}">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">Frekuensi</label>
                                        <input type="number" min="1" name="entriRacikan[frekuensi]" data-field="frekuensi"
                                            class="form-control" value="{{ old('entriRacikan.frekuensi', '') }}">
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">Periode</label>
                                        <div class="input-group">
                                            <input type="number" min="1" name="entriRacikan[periode]" data-field="periode"
                                                class="form-control" value="{{ old('entriRacikan.periode', '') }}">
                                            <select class="form-select" name="entriRacikan[satuan_periode]" data-field="satuan_periode">
                                                @foreach (['jam' => 'Jam', 'hari' => 'Hari', 'minggu' => 'Minggu'] as $kodePeriode => $namaPeriode)
                                                    <option value="{{ $kodePeriode }}" @selected(old('entriRacikan.satuan_periode', 'hari') === $kodePeriode)>{{ $namaPeriode }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">Rute</label>
                                        <select class="form-select" name="entriRacikan[kode_rute]" data-field="kode_rute">
                                            @foreach (\App\Services\Erm\ResepService::RUTE as $kodeRute => $namaRute)
                                                <option value="{{ $kodeRute }}" @selected(old('entriRacikan.kode_rute', 'PO') === $kodeRute)>{{ $kodeRute }} - {{ $namaRute }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-6">
                                        <label class="form-label">Lama (hari)</label>
                                        <input type="number" min="1" name="entriRacikan[lama_hari]" data-field="lama_hari"
                                            class="form-control" value="{{ old('entriRacikan.lama_hari', '') }}">
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Aturan Tambahan</label>
                                        <input type="text" maxlength="255" name="entriRacikan[aturan_tambahan]" data-field="aturan_tambahan"
                                            class="form-control" placeholder="mis. diminum setelah makan" value="{{ old('entriRacikan.aturan_tambahan', '') }}">
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Signa</label>
                                <input type="text" id="pratinjau-signa" class="form-control" readonly placeholder="Signa terbentuk otomatis dari dosis">
                            </div>

                            <button type="button" class="btn btn-dark" id="tambah-item">Tambahkan</button>
                        </div>

                        <div class="col-md-7">
                            <div class="table-responsive">
                                <table class="table table-sm align-middle">
                                    <thead>
                                        <tr>
                                            <th style="width:40px">No</th>
                                            <th>Obat</th>
                                            <th>Jenis</th>
                                            <th>Jumlah</th>
                                            <th>Satuan</th>
                                            <th>Signa</th>
                                            <th style="width:80px">Hapus</th>
                                        </tr>
                                    </thead>
                                    <tbody id="daftar-item-modal">
                                        @php
                                            $oldItems = old('items', []);
                                            $oldItems = is_array($oldItems) ? $oldItems : [];
                                            if ($oldItems === [] && isset($resepAktif) && $resepAktif !== null && $resepAktif->status === 'diterbitkan') {
                                                $oldItems = app(\App\Services\Erm\ResepService::class)->payloadRiwayat($resepAktif);
                                            }
                                            $obatById = collect($obatList ?? [])->keyBy('id');
                                            $signaOld = function ($item) {
                                                $bagian = [];
                                                if (! empty($item['dosis']) && ! empty($item['satuan_dosis'])) {
                                                    $bagian[] = 'Dosis '.$item['dosis'].' '.$item['satuan_dosis'];
                                                }
                                                if (! empty($item['frekuensi']) && ! empty($item['periode']) && ! empty($item['satuan_periode'])) {
                                                    $bagian[] = $item['frekuensi'].'x per '.$item['periode'].' '.$item['satuan_periode'];
                                                }
                                                if (! empty($item['kode_rute'])) {
                                                    $bagian[] = 'rute '.$item['kode_rute'];
                                                }
                                                if (! empty($item['lama_hari'])) {
                                                    $bagian[] = 'selama '.$item['lama_hari'].' hari';
                                                }
                                                if (! empty($item['aturan_tambahan'])) {
                                                    $bagian[] = $item['aturan_tambahan'];
                                                }

                                                return implode(', ', $bagian);
                                            };
                                        @endphp
                                        @foreach ($oldItems as $idxOld => $itemOld)
                                            @php
                                                $regulerOld = ($itemOld['jenis'] ?? 'reguler') === 'reguler';
                                                $obatOld = $regulerOld ? $obatById->get($itemOld['obat_id'] ?? null) : null;
                                                $labelOld = $regulerOld
                                                    ? ($obatOld?->nama ?? ('Obat #'.($itemOld['obat_id'] ?? '-')))
                                                    : ($itemOld['nama_racikan'] ?? 'Racikan');
                                                $satuanOld = $regulerOld ? ($obatOld?->satuan?->nama ?? '-') : 'Bungkus';
                                            @endphp
                                            <tr data-item>
                                                <td class="nomor">{{ $loop->iteration }}</td>
                                                <td>{{ $labelOld }}</td>
                                                <td>{{ $regulerOld ? 'Reguler' : 'Racikan' }}</td>
                                                <td>{{ $itemOld['jumlah'] ?? '' }}</td>
                                                <td>{{ $satuanOld }}</td>
                                                <td>{{ $signaOld($itemOld) }}</td>
                                                <td><button type="button" class="btn btn-sm btn-outline-danger" data-hapus-baris>Hapus</button></td>
                                                <span class="d-none">
                                                    @foreach (['jenis', 'obat_id', 'nama_racikan', 'jumlah', 'dosis', 'satuan_dosis', 'frekuensi', 'periode', 'satuan_periode', 'kode_rute', 'lama_hari', 'aturan_tambahan', 'catatan'] as $fieldOld)
                                                        @if (array_key_exists($fieldOld, $itemOld))
                                                            <input type="hidden" name="items[{{ $idxOld }}][{{ $fieldOld }}]" value="{{ $itemOld[$fieldOld] }}">
                                                        @endif
                                                    @endforeach
                                                    @foreach (($itemOld['bahan'] ?? []) as $bIdxOld => $bahanOld)
                                                        @foreach (['obat_id', 'jumlah_bahan', 'satuan_id'] as $fieldBahanOld)
                                                            @if (array_key_exists($fieldBahanOld, $bahanOld))
                                                                <input type="hidden" name="items[{{ $idxOld }}][bahan][{{ $bIdxOld }}][{{ $fieldBahanOld }}]" value="{{ $bahanOld[$fieldBahanOld] }}">
                                                            @endif
                                                        @endforeach
                                                    @endforeach
                                                </span>
                                            </tr>
                                        @endforeach
                                        @if ($oldItems === [])
                                            <tr id="baris-kosong-modal">
                                                <td colspan="7" class="text-center text-muted">Belum ada item. Tambahkan obat di panel kiri.</td>
                                            </tr>
                                        @endif
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary">Simpan</button>
                </div>
            </div>
        </form>
    </div>
</div>

<div class="modal fade" id="modal-list-obat" tabindex="-1" aria-labelledby="modal-list-obat-judul" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modal-list-obat-judul">List Obat</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
                    <div>
                        <label class="form-label mb-1" for="list-per-page">Show</label>
                        <select id="list-per-page" class="form-select form-select-sm" style="width: 120px">
                            <option value="10" selected>10</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                            <option value="100">100</option>
                        </select>
                        <div class="form-text">entries</div>
                    </div>
                    <div class="input-group" style="max-width: 320px">
                        <input type="text" id="list-cari" class="form-control" placeholder="Cari..">
                        <button type="button" class="btn btn-dark" id="list-tombol-cari" title="Cari">
                            <i class="bi bi-search"></i>
                        </button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                            <tr>
                                <th>Obat</th>
                                <th>Jenis</th>
                                <th>Zat Aktif</th>
                                <th>Komposisi</th>
                                <th>Stok</th>
                                <th style="width:80px">Action</th>
                            </tr>
                        </thead>
                        <tbody id="daftar-list-obat">
                            <tr>
                                <td colspan="6" class="text-center text-muted">Memuat daftar obat...</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div id="info-list-obat" class="small">Showing 0 to 0 of 0 entries</div>
                    <nav aria-label="Halaman daftar obat">
                        <ul class="pagination pagination-sm mb-0" id="halaman-list-obat"></ul>
                    </nav>
                </div>
            </div>
        </div>
    </div>
</div>

<datalist id="satuan-dosis-list">
    @foreach ($satuanList ?? [] as $satuan)
        <option value="{{ $satuan->nama }}"></option>
    @endforeach
</datalist>

<template id="tpl-entri-bahan">
    <div class="border rounded p-2 mb-2" data-bahan-row>
        <div class="mb-2">
            <label class="form-label">Bahan</label>
            <select name="entriRacikan[bahan][__B__][obat_id]" data-field="obat_id" class="form-select">
                <option value="">- pilih obat -</option>
                @foreach ($obatList ?? [] as $obat)
                    <option value="{{ $obat->id }}">{{ $obat->nama }} ({{ $obat->satuan?->nama }}) - stok {{ (float) $obat->stok_tersedia }}</option>
                @endforeach
            </select>
        </div>
        <div class="row g-2 mb-2">
            <div class="col-6">
                <label class="form-label">Jumlah</label>
                <input type="number" step="0.001" min="0.001" name="entriRacikan[bahan][__B__][jumlah_bahan]" data-field="jumlah_bahan" class="form-control">
            </div>
            <div class="col-6">
                <label class="form-label">Satuan</label>
                <select name="entriRacikan[bahan][__B__][satuan_id]" data-field="satuan_id" class="form-select">
                    <option value="">- pilih satuan -</option>
                    @foreach ($satuanList ?? [] as $satuan)
                        <option value="{{ $satuan->id }}">{{ $satuan->nama }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <button type="button" class="btn btn-sm btn-outline-danger w-100" data-hapus-bahan>Hapus Bahan</button>
    </div>
</template>

<script>
    (() => {
        'use strict';

        const form = document.getElementById('form-resep-modal');
        if (!form) {
            return;
        }

        const daftar = document.getElementById('daftar-item-modal');
        const panelReguler = document.getElementById('panel-reguler');
        const panelRacikan = document.getElementById('panel-racikan');
        const pratinjau = document.getElementById('pratinjau-signa');
        const kunciWajib = ['jumlah', 'frekuensi', 'periode', 'satuan_periode', 'kode_rute', 'lama_hari'];
        let mode = 'reguler';
        let counter = {{ $oldItems !== [] ? max(array_keys($oldItems)) + 1 : 0 }};
        let bahanIndex = {{ count(old('entriRacikan.bahan', [])) ?: 1 }};

        window.racikanTemplates = @json($racikanTemplates ?? []);

        function signaDari(d) {
            const bagian = [];
            if (d.dosis && d.satuan_dosis) { bagian.push('Dosis ' + d.dosis + ' ' + d.satuan_dosis); }
            if (d.frekuensi && d.periode && d.satuan_periode) { bagian.push(d.frekuensi + 'x per ' + d.periode + ' ' + d.satuan_periode); }
            if (d.kode_rute) { bagian.push('rute ' + d.kode_rute); }
            if (d.lama_hari) { bagian.push('selama ' + d.lama_hari + ' hari'); }
            if (d.aturan_tambahan) { bagian.push(d.aturan_tambahan); }

            return bagian.join(', ');
        }

        function nilaiPanel(panel) {
            const data = {};
            panel.querySelectorAll('[data-field]').forEach((el) => { data[el.dataset.field] = el.value; });

            return data;
        }

        function bahanDariPanel(panel) {
            return [...panel.querySelectorAll('[data-bahan-row]')].map((baris) => {
                const bahan = {};
                baris.querySelectorAll('[data-field]').forEach((el) => { bahan[el.dataset.field] = el.value; });

                return bahan;
            });
        }

        function buatHidden(nama, nilai) {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = nama;
            input.value = nilai ?? '';

            return input;
        }

        const cacheListObat = {};

        function labelObat(id) {
            return cacheListObat[id]?.nama ?? ('Obat #' + id);
        }

        function satuanObat(id) {
            return cacheListObat[id]?.satuan ?? '-';
        }

        function pilihObat(row) {
            cacheListObat[row.id] = row;
            document.getElementById('entri-obat-id').value = row.id;
            document.getElementById('pilih-obat-nama').value = row.nama;
            document.getElementById('info-kode').value = row.kode ?? '';
            document.getElementById('info-jenis').value = row.jenis ?? '';
            document.getElementById('info-sisa').value = row.stok ?? '';
            document.getElementById('info-satuan').value = row.satuan ?? '';
            instanceModal(document.getElementById('modal-list-obat'))?.hide();
            perbaruiPratinjau();
        }

        function renumber() {
            daftar.querySelectorAll('tr[data-item]').forEach((tr, i) => {
                tr.querySelector('.nomor').textContent = i + 1;
            });
            document.getElementById('baris-kosong-modal')?.remove();
        }

        function tambahBaris(data, label, jenisLabel, satuanLabel) {
            const idx = counter++;
            const tr = document.createElement('tr');
            tr.dataset.item = '';

            const sel = document.createElement('td');
            sel.className = 'nomor';
            tr.appendChild(sel);
            ['label', 'jenisLabel', 'jumlah', 'satuanLabel'].forEach(() => {});
            const buatSel = (teks) => {
                const td = document.createElement('td');
                td.textContent = teks ?? '';
                tr.appendChild(td);

                return td;
            };

            buatSel(label);
            buatSel(jenisLabel);
            buatSel(data.jumlah);
            buatSel(satuanLabel);
            buatSel(signaDari(data));

            const selHapus = document.createElement('td');
            const tombol = document.createElement('button');
            tombol.type = 'button';
            tombol.className = 'btn btn-sm btn-outline-danger';
            tombol.textContent = 'Hapus';
            tombol.dataset.hapusBaris = '';
            selHapus.appendChild(tombol);
            tr.appendChild(selHapus);

            const wadah = document.createElement('span');
            wadah.className = 'd-none';
            const fields = ['jenis', 'obat_id', 'nama_racikan', 'jumlah', 'dosis', 'satuan_dosis', 'frekuensi', 'periode', 'satuan_periode', 'kode_rute', 'lama_hari', 'aturan_tambahan', 'catatan'];
            fields.forEach((field) => {
                if (data[field] !== undefined && data[field] !== null) {
                    wadah.appendChild(buatHidden('items[' + idx + '][' + field + ']', data[field]));
                }
            });
            (data.bahan || []).forEach((bahan, bIdx) => {
                ['obat_id', 'jumlah_bahan', 'satuan_id'].forEach((field) => {
                    if (bahan[field] !== undefined && bahan[field] !== null) {
                        wadah.appendChild(buatHidden('items[' + idx + '][bahan][' + bIdx + '][' + field + ']', bahan[field]));
                    }
                });
            });
            tr.appendChild(wadah);

            daftar.appendChild(tr);
            renumber();
        }

        function resetPanel(panel) {
            panel.querySelectorAll('[data-field]').forEach((el) => {
                if (el.dataset.field === 'satuan_periode') {
                    el.value = 'hari';
                } else if (el.dataset.field === 'kode_rute') {
                    el.value = 'PO';
                } else {
                    el.value = '';
                }
            });
            panel.querySelectorAll('[data-bahan-list]').forEach((el) => { el.innerHTML = ''; });
        }

        function perbaruiPratinjau() {
            const panel = mode === 'reguler' ? panelReguler : panelRacikan;
            pratinjau.value = signaDari(nilaiPanel(panel));
        }

        function aturMode(baru) {
            mode = baru;
            document.getElementById('mode-reguler').classList.toggle('active', mode === 'reguler');
            document.getElementById('mode-racikan').classList.toggle('active', mode === 'racikan');
            panelReguler.classList.toggle('d-none', mode !== 'reguler');
            panelRacikan.classList.toggle('d-none', mode !== 'racikan');
            perbaruiPratinjau();
        }

        document.getElementById('mode-reguler').addEventListener('click', () => aturMode('reguler'));
        document.getElementById('mode-racikan').addEventListener('click', () => aturMode('racikan'));

        const LIST_URL = '{{ route('resep.obat') }}';
        const modalResepEl = document.getElementById('modal-resep');
        const modalListEl = document.getElementById('modal-list-obat');
        let menungguPicker = false;

        function instanceModal(el) {
            return window.bootstrap && el ? bootstrap.Modal.getOrCreateInstance(el) : null;
        }

        modalResepEl?.addEventListener('hidden.bs.modal', () => {
            if (menungguPicker) {
                menungguPicker = false;
                instanceModal(modalListEl)?.show();
            }
        });

        modalListEl?.addEventListener('shown.bs.modal', () => {
            muatListObat();
        });

        modalListEl?.addEventListener('hidden.bs.modal', () => {
            if (modalResepEl && !modalResepEl.classList.contains('show')) {
                instanceModal(modalResepEl)?.show();
            }
        });

        let listPage = 1;
        let listPerPage = 10;
        let listQ = '';

        function renderHalamanList(lastPage) {
            const ul = document.getElementById('halaman-list-obat');
            ul.innerHTML = '';

            const buatItem = (label, halaman, aktif = false, nonaktif = false) => {
                const li = document.createElement('li');
                li.className = 'page-item' + (aktif ? ' active' : '') + (nonaktif ? ' disabled' : '');
                const tombol = document.createElement('button');
                tombol.type = 'button';
                tombol.className = 'page-link';
                tombol.textContent = label;
                tombol.dataset.halaman = halaman;
                li.appendChild(tombol);
                ul.appendChild(li);
            };

            buatItem('Previous', Math.max(1, listPage - 1), false, listPage <= 1);

            const halamanSet = new Set([1, lastPage]);
            for (let p = listPage - 2; p <= listPage + 2; p++) {
                if (p >= 1 && p <= lastPage) {
                    halamanSet.add(p);
                }
            }

            let sebelumnya = 0;
            [...halamanSet].sort((a, b) => a - b).forEach((p) => {
                if (p - sebelumnya > 1) {
                    buatItem('...', listPage, false, true);
                }
                buatItem(String(p), p, p === listPage);
                sebelumnya = p;
            });

            buatItem('Next', Math.min(lastPage, listPage + 1), false, listPage >= lastPage);
        }

        async function muatListObat() {
            const tbody = document.getElementById('daftar-list-obat');

            try {
                const res = await fetch(LIST_URL + '?q=' + encodeURIComponent(listQ) + '&page=' + listPage + '&per_page=' + listPerPage, { headers: { Accept: 'application/json' } });
                if (!res.ok) {
                    throw new Error('gagal');
                }
                const json = await res.json();
                tbody.innerHTML = '';

                if (json.data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted">Tidak ada obat yang cocok.</td></tr>';
                }

                json.data.forEach((row) => {
                    cacheListObat[row.id] = row;
                    const tr = document.createElement('tr');
                    [row.nama, row.jenis, row.zat_aktif, row.komposisi, row.stok_label].forEach((nilai) => {
                        const td = document.createElement('td');
                        td.textContent = nilai ?? '';
                        tr.appendChild(td);
                    });
                    const selAksi = document.createElement('td');
                    const tombol = document.createElement('button');
                    tombol.type = 'button';
                    tombol.className = 'btn btn-sm btn-dark';
                    tombol.title = 'Pilih obat ini';
                    tombol.dataset.pilihObat = row.id;
                    tombol.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 8.5 6 12 13.5 4"/></svg>';
                    selAksi.appendChild(tombol);
                    tr.appendChild(selAksi);
                    tbody.appendChild(tr);
                });

                const dari = json.total === 0 ? 0 : (listPage - 1) * listPerPage + 1;
                const sampai = Math.min(listPage * listPerPage, json.total);
                document.getElementById('info-list-obat').textContent = 'Showing ' + dari + ' to ' + sampai + ' of ' + json.total + ' entries';
                renderHalamanList(json.last_page);
            } catch (e) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger">Daftar obat gagal dimuat.</td></tr>';
            }
        }

        document.getElementById('buka-list-obat')?.addEventListener('click', () => {
            listQ = '';
            document.getElementById('list-cari').value = '';
            listPage = 1;
            menungguPicker = true;
            instanceModal(modalResepEl)?.hide();
        });

        let timerCari = null;
        document.getElementById('list-cari')?.addEventListener('input', (e) => {
            clearTimeout(timerCari);
            timerCari = setTimeout(() => {
                listQ = e.target.value.trim();
                listPage = 1;
                muatListObat();
            }, 300);
        });

        document.getElementById('list-tombol-cari')?.addEventListener('click', () => {
            listQ = document.getElementById('list-cari').value.trim();
            listPage = 1;
            muatListObat();
        });

        document.getElementById('list-per-page')?.addEventListener('change', (e) => {
            listPerPage = Number(e.target.value);
            listPage = 1;
            muatListObat();
        });

        document.getElementById('daftar-list-obat')?.addEventListener('click', (e) => {
            const tombol = e.target.closest('[data-pilih-obat]');
            if (tombol && cacheListObat[tombol.dataset.pilihObat]) {
                pilihObat(cacheListObat[tombol.dataset.pilihObat]);
            }
        });

        document.getElementById('halaman-list-obat')?.addEventListener('click', (e) => {
            const tombol = e.target.closest('[data-halaman]');
            if (tombol && !tombol.parentElement.classList.contains('disabled')) {
                listPage = Number(tombol.dataset.halaman);
                muatListObat();
            }
        });

        document.getElementById('form-resep-modal').addEventListener('input', perbaruiPratinjau);

        panelRacikan.addEventListener('click', (e) => {
            if (e.target.closest('[data-hapus-bahan]')) {
                e.target.closest('[data-bahan-row]').remove();
            } else if (e.target.closest('[data-tambah-bahan]')) {
                const html = document.getElementById('tpl-entri-bahan').innerHTML.replaceAll('__B__', bahanIndex++);
                const wadah = document.createElement('div');
                wadah.innerHTML = html.trim();
                panelRacikan.querySelector('[data-bahan-list]').appendChild(wadah.firstElementChild);
            }
        });

        panelRacikan.addEventListener('change', (e) => {
            if (!e.target.matches('[data-racikan-template]')) {
                return;
            }
            const template = window.racikanTemplates[e.target.value];
            if (!template) {
                return;
            }
            const nama = panelRacikan.querySelector('[data-field="nama_racikan"]');
            if (nama && !nama.value) {
                nama.value = template.nama || '';
            }
            const list = panelRacikan.querySelector('[data-bahan-list]');
            list.innerHTML = '';
            (template.bahan || []).forEach((bahan) => {
                const html = document.getElementById('tpl-entri-bahan').innerHTML.replaceAll('__B__', bahanIndex++);
                const wadah = document.createElement('div');
                wadah.innerHTML = html.trim();
                const baris = wadah.firstElementChild;
                baris.querySelectorAll('[data-field]').forEach((el) => {
                    const kunci = el.dataset.field;
                    if (bahan[kunci] !== undefined && bahan[kunci] !== null) {
                        el.value = String(bahan[kunci]);
                    }
                });
                list.appendChild(baris);
            });
            perbaruiPratinjau();
        });

        document.getElementById('tambah-item').addEventListener('click', () => {
            if (mode === 'reguler') {
                const data = nilaiPanel(panelReguler);
                data.jenis = 'reguler';
                if (!data.obat_id) {
                    alert('Pilih obat terlebih dahulu.');

                    return;
                }
                if (kunciWajib.some((kunci) => !data[kunci])) {
                    alert('Lengkapi jumlah dan aturan pakai terlebih dahulu.');

                    return;
                }
                tambahBaris(data, document.getElementById('pilih-obat-nama').value.trim() || labelObat(data.obat_id), 'Reguler', document.getElementById('info-satuan').value || '-');
                resetPanel(panelReguler);
                ['info-kode', 'info-jenis', 'info-sisa', 'info-satuan', 'pilih-obat-nama'].forEach((id) => { document.getElementById(id).value = ''; });
            } else {
                const data = nilaiPanel(panelRacikan);
                data.jenis = 'racikan';
                data.bahan = bahanDariPanel(panelRacikan);
                if (!data.nama_racikan || data.bahan.length === 0 || data.bahan.some((b) => !b.obat_id || !b.jumlah_bahan || !b.satuan_id)) {
                    alert('Racikan wajib memiliki nama dan minimal satu bahan yang lengkap.');

                    return;
                }
                if (kunciWajib.some((kunci) => !data[kunci])) {
                    alert('Lengkapi jumlah dan aturan pakai terlebih dahulu.');

                    return;
                }
                tambahBaris(data, data.nama_racikan, 'Racikan', 'Bungkus');
                resetPanel(panelRacikan);
            }
            perbaruiPratinjau();
        });

        daftar.addEventListener('click', (e) => {
            if (e.target.closest('[data-hapus-baris]')) {
                e.target.closest('tr[data-item]').remove();
                renumber();
                if (daftar.querySelectorAll('tr[data-item]').length === 0) {
                    daftar.innerHTML = '<tr id="baris-kosong-modal"><td colspan="7" class="text-center text-muted">Belum ada item. Tambahkan obat di panel kiri.</td></tr>';
                }
            }
        });

        document.getElementById('copy-riwayat-modal')?.addEventListener('click', async (e) => {
            const res = await fetch(e.currentTarget.dataset.url, { headers: { Accept: 'application/json' } });
            if (!res.ok) {
                alert('Riwayat tidak dapat dimuat.');

                return;
            }
            const data = await res.json();
            if (!data.items || data.items.length === 0) {
                alert('Tidak ada riwayat resep sebelumnya.');

                return;
            }
            if (daftar.querySelectorAll('tr[data-item]').length > 0 && !confirm('Ganti item saat ini dengan riwayat resep?')) {
                return;
            }
            daftar.querySelectorAll('tr[data-item]').forEach((tr) => tr.remove());
            data.items.forEach((item) => {
                if (item.jenis === 'racikan') {
                    tambahBaris(item, item.nama_racikan ?? 'Racikan', 'Racikan', 'Bungkus');
                } else {
                    tambahBaris(item, item.nama_obat || labelObat(item.obat_id), 'Reguler', item.satuan || satuanObat(item.obat_id));
                }
            });
        });

        form.addEventListener('submit', (e) => {
            if (daftar.querySelectorAll('tr[data-item]').length === 0) {
                e.preventDefault();
                e.stopImmediatePropagation();
                alert('Tambahkan minimal satu item.');
            }
        });

        form.addEventListener('reset', () => {
            daftar.querySelectorAll('tr[data-item]').forEach((tr) => tr.remove());
            daftar.innerHTML = '<tr id="baris-kosong-modal"><td colspan="7" class="text-center text-muted">Belum ada item. Tambahkan obat di panel kiri.</td></tr>';
            ['info-kode', 'info-jenis', 'info-sisa', 'info-satuan', 'pilih-obat-nama', 'entri-obat-id'].forEach((id) => {
                const el = document.getElementById(id);
                if (el) el.value = '';
            });
            resetPanel(panelReguler);
            resetPanel(panelRacikan);
            perbaruiPratinjau();
        });

        renumber();
        perbaruiPratinjau();
    })();
</script>

@include('master.resep._preset-js')
