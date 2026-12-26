@extends('layouts.app')

@section('title', 'Obat Masuk Baru')
@section('page-title', 'Obat Masuk Baru')

@section('content')
    @php
        $baris = old('detail', []);
        $baris = is_array($baris) && $baris !== [] ? $baris : [[]];
    @endphp

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="post" action="{{ route('penerimaan.store') }}">
        @csrf

        <div class="card mb-3">
            <div class="card-header">Data Faktur</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label for="supplier_id" class="form-label">Supplier / PBF</label>
                        <select id="supplier_id" name="supplier_id"
                            class="form-select @error('supplier_id') is-invalid @enderror">
                            <option value="">Pilih supplier</option>
                            @foreach ($supplier as $s)
                                <option value="{{ $s->id }}" @selected((string) old('supplier_id') === (string) $s->id)>
                                    {{ $s->nama }}
                                </option>
                            @endforeach
                        </select>
                        @error('supplier_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="no_faktur" class="form-label">No. Faktur</label>
                        <input type="text" id="no_faktur" name="no_faktur" maxlength="50"
                            class="form-control @error('no_faktur') is-invalid @enderror" value="{{ old('no_faktur') }}">
                        @error('no_faktur')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-2">
                        <label for="ppn_persen" class="form-label">PPN (%)</label>
                        <input type="number" step="0.01" min="0" max="100" id="ppn_persen" name="ppn_persen"
                            class="form-control @error('ppn_persen') is-invalid @enderror" value="{{ old('ppn_persen') }}">
                        @error('ppn_persen')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text">Kosongkan bila HNA sudah termasuk PPN.</div>
                    </div>
                    <div class="col-md-2">
                        <label for="tanggal_faktur" class="form-label">Tanggal Faktur</label>
                        <input type="date" id="tanggal_faktur" name="tanggal_faktur"
                            class="form-control @error('tanggal_faktur') is-invalid @enderror"
                            value="{{ old('tanggal_faktur', today()->toDateString()) }}">
                        @error('tanggal_faktur')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-2">
                        <label for="tanggal_terima" class="form-label">Tanggal Terima</label>
                        <input type="date" id="tanggal_terima" name="tanggal_terima"
                            class="form-control @error('tanggal_terima') is-invalid @enderror"
                            value="{{ old('tanggal_terima', today()->toDateString()) }}">
                        @error('tanggal_terima')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-4">
                        <label for="catatan" class="form-label">Catatan</label>
                        <input type="text" id="catatan" name="catatan" maxlength="255"
                            class="form-control @error('catatan') is-invalid @enderror" value="{{ old('catatan') }}">
                        @error('catatan')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-2">
                        <label for="no_po_sp" class="form-label">No. PO / SP</label>
                        <input type="text" id="no_po_sp" name="no_po_sp" maxlength="50"
                            class="form-control @error('no_po_sp') is-invalid @enderror" value="{{ old('no_po_sp') }}">
                        @error('no_po_sp')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-2">
                        <label for="tanggal_jatuh_tempo" class="form-label">Jatuh Tempo</label>
                        <input type="date" id="tanggal_jatuh_tempo" name="tanggal_jatuh_tempo"
                            class="form-control @error('tanggal_jatuh_tempo') is-invalid @enderror"
                            value="{{ old('tanggal_jatuh_tempo') }}">
                        @error('tanggal_jatuh_tempo')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-2">
                        <label for="jatuh-tempo-hari" class="form-label">Jatuh Tempo (Hari)</label>
                        <input type="number" min="0" id="jatuh-tempo-hari" class="form-control" placeholder="dari Tgl Faktur">
                        <div class="form-text">Mengisi tanggal jatuh tempo otomatis.</div>
                    </div>
                    <div class="col-md-2">
                        <label for="diskon_faktur_mode" class="form-label">Diskon Faktur</label>
                        <select id="diskon_faktur_mode" name="diskon_faktur_mode" class="form-select">
                            <option value="" @selected(old('diskon_faktur_mode') === null || old('diskon_faktur_mode') === '')>Tanpa Diskon</option>
                            <option value="persen" @selected(old('diskon_faktur_mode') === 'persen')>%</option>
                            <option value="rupiah" @selected(old('diskon_faktur_mode') === 'rupiah')>Rupiah</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label for="diskon_faktur_value" class="form-label">Nilai Diskon Faktur</label>
                        <input type="number" step="0.01" min="0" id="diskon_faktur_value" name="diskon_faktur_value"
                            class="form-control @error('diskon_faktur_value') is-invalid @enderror" value="{{ old('diskon_faktur_value') }}">
                        @error('diskon_faktur_value')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-2">
                        <label for="materai" class="form-label">Materai (Rp)</label>
                        <input type="number" step="0.01" min="0" id="materai" name="materai"
                            class="form-control @error('materai') is-invalid @enderror" value="{{ old('materai') }}">
                        @error('materai')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-md-2">
                        <label for="koreksi" class="form-label">Koreksi (Rp)</label>
                        <input type="number" step="0.01" id="koreksi" name="koreksi"
                            class="form-control @error('koreksi') is-invalid @enderror" value="{{ old('koreksi') }}">
                        @error('koreksi')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text">Boleh negatif; menambah/mengurangi total tagihan.</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-3">
            <div class="card-header">Rincian Obat</div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-sm align-middle" id="tabel-detail">
                        <thead class="table-light">
                            <tr>
                                <th>Obat</th>
                                <th style="width:130px">No. Bets</th>
                                <th style="width:220px">Kedaluwarsa</th>
                                <th style="width:110px">Jumlah</th>
                                <th style="width:150px">HNA</th>
                                <th style="width:190px">Diskon</th>
                                <th style="width:50px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($baris as $index => $item)
                                @include('apotek.penerimaan._baris', ['index' => $index, 'baris' => $item])
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <button type="button" class="btn btn-sm btn-outline-primary" id="tambah-detail">
                    <i class="bi bi-plus-lg"></i> Tambah Baris
                </button>
            </div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">Simpan</button>
            <a href="{{ route('penerimaan.index') }}" class="btn btn-secondary">Batal</a>
        </div>

        <template id="template-detail">
            @include('apotek.penerimaan._baris', ['index' => '__INDEX__', 'baris' => []])
        </template>
    </form>

    @include('apotek.penerimaan._modal-list-obat')
@endsection

@push('scripts')
    <script>
        (function () {
            var tabel = document.querySelector('#tabel-detail tbody');
            var template = document.getElementById('template-detail');
            var modalEl = document.getElementById('modal-list-obat');
            var LIST_URL = @json(route('penerimaan.daftar-obat'));
            var berikutnya = {{ max(array_keys($baris)) + 1 }};

            var cacheListObat = {};
            var targetBaris = null;
            var targetHidden = null;
            var targetTeks = null;
            var listPage = 1;
            var listPerPage = 10;
            var listQ = '';

            function instanceModal(el) {
                return window.bootstrap && el ? bootstrap.Modal.getOrCreateInstance(el) : null;
            }

            function renderHalamanList(lastPage) {
                var ul = document.getElementById('halaman-list-obat');
                ul.innerHTML = '';

                function buatItem(label, halaman, aktif, nonaktif) {
                    var li = document.createElement('li');
                    li.className = 'page-item' + (aktif ? ' active' : '') + (nonaktif ? ' disabled' : '');
                    var tombol = document.createElement('button');
                    tombol.type = 'button';
                    tombol.className = 'page-link';
                    tombol.textContent = label;
                    tombol.dataset.halaman = halaman;
                    li.appendChild(tombol);
                    ul.appendChild(li);
                }

                buatItem('Previous', Math.max(1, listPage - 1), false, listPage <= 1);

                var halamanSet = new Set([1, lastPage]);
                for (var p = listPage - 2; p <= listPage + 2; p++) {
                    if (p >= 1 && p <= lastPage) {
                        halamanSet.add(p);
                    }
                }

                var sebelumnya = 0;
                Array.from(halamanSet).sort(function (a, b) { return a - b; }).forEach(function (p) {
                    if (p - sebelumnya > 1) {
                        buatItem('...', listPage, false, true);
                    }
                    buatItem(String(p), p, p === listPage);
                    sebelumnya = p;
                });

                buatItem('Next', Math.min(lastPage, listPage + 1), false, listPage >= lastPage);
            }

            async function muatListObat() {
                var tbody = document.getElementById('daftar-list-obat');

                try {
                    var res = await fetch(LIST_URL + '?q=' + encodeURIComponent(listQ) + '&page=' + listPage + '&per_page=' + listPerPage, { headers: { Accept: 'application/json' } });
                    if (!res.ok) {
                        throw new Error('gagal');
                    }
                    var json = await res.json();
                    tbody.innerHTML = '';

                    if (json.data.length === 0) {
                        tbody.innerHTML = '<tr><td colspan="6" class="text-center text-muted">Tidak ada obat yang cocok.</td></tr>';
                    }

                    json.data.forEach(function (row) {
                        cacheListObat[row.id] = row;
                        var tr = document.createElement('tr');
                        [row.nama, row.jenis, row.zat_aktif, row.komposisi, row.stok_label].forEach(function (nilai) {
                            var td = document.createElement('td');
                            td.textContent = nilai ?? '';
                            tr.appendChild(td);
                        });
                        var selAksi = document.createElement('td');
                        var tombol = document.createElement('button');
                        tombol.type = 'button';
                        tombol.className = 'btn btn-sm btn-dark';
                        tombol.title = 'Pilih obat ini';
                        tombol.dataset.pilihObat = row.id;
                        tombol.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M2.5 8.5 6 12 13.5 4"/></svg>';
                        selAksi.appendChild(tombol);
                        tr.appendChild(selAksi);
                        tbody.appendChild(tr);
                    });

                    var dari = json.total === 0 ? 0 : (listPage - 1) * listPerPage + 1;
                    var sampai = Math.min(listPage * listPerPage, json.total);
                    document.getElementById('info-list-obat').textContent = 'Showing ' + dari + ' to ' + sampai + ' of ' + json.total + ' entries';
                    renderHalamanList(json.last_page);
                } catch (e) {
                    tbody.innerHTML = '<tr><td colspan="6" class="text-center text-danger">Daftar obat gagal dimuat.</td></tr>';
                }
            }

            function pilihObat(row) {
                cacheListObat[row.id] = row;
                if (targetHidden) {
                    targetHidden.value = row.id;
                }
                if (targetTeks) {
                    targetTeks.value = row.nama;
                }
                instanceModal(modalEl)?.hide();
                var bets = targetBaris?.querySelector('input[name*="[nomor_bets]"]');
                bets?.focus();
            }

            modalEl?.addEventListener('shown.bs.modal', function () {
                muatListObat();
            });

            var timerCari = null;
            document.getElementById('list-cari')?.addEventListener('input', function (e) {
                clearTimeout(timerCari);
                timerCari = setTimeout(function () {
                    listQ = e.target.value.trim();
                    listPage = 1;
                    muatListObat();
                }, 300);
            });

            document.getElementById('list-tombol-cari')?.addEventListener('click', function () {
                listQ = document.getElementById('list-cari').value.trim();
                listPage = 1;
                muatListObat();
            });

            document.getElementById('list-per-page')?.addEventListener('change', function (e) {
                listPerPage = Number(e.target.value);
                listPage = 1;
                muatListObat();
            });

            document.getElementById('daftar-list-obat')?.addEventListener('click', function (e) {
                var tombol = e.target.closest('[data-pilih-obat]');
                if (tombol && cacheListObat[tombol.dataset.pilihObat]) {
                    pilihObat(cacheListObat[tombol.dataset.pilihObat]);
                }
            });

            document.getElementById('halaman-list-obat')?.addEventListener('click', function (e) {
                var tombol = e.target.closest('[data-halaman]');
                if (tombol && !tombol.parentElement.classList.contains('disabled')) {
                    listPage = Number(tombol.dataset.halaman);
                    muatListObat();
                }
            });

            document.getElementById('tambah-detail').addEventListener('click', function () {
                var baris = template.content.cloneNode(true);
                baris.querySelectorAll('input, select').forEach(function (input) {
                    input.name = input.name.replace('__INDEX__', berikutnya);
                });
                tabel.appendChild(baris);
                berikutnya++;
            });

            function terapkanModeEd(selectEl) {
                var tr = selectEl.closest('tr');
                if (!tr) {
                    return;
                }

                var spesifik = tr.querySelector('.ed-spesifik');
                var bulanan = tr.querySelector('.ed-bulanan');

                if (spesifik) {
                    spesifik.style.display = selectEl.value === 'spesifik' ? '' : 'none';
                }

                if (bulanan) {
                    bulanan.style.display = selectEl.value === 'bulan_tahun' ? 'flex' : 'none';
                }
            }

            tabel.addEventListener('change', function (event) {
                if (event.target.classList.contains('ed-mode')) {
                    terapkanModeEd(event.target);
                }
            });

            tabel.querySelectorAll('.ed-mode').forEach(terapkanModeEd);

            function hitungJatuhTempo() {
                var hari = parseInt(document.getElementById('jatuh-tempo-hari').value, 10);
                var tgl = document.getElementById('tanggal_faktur').value;

                if (isNaN(hari) || !tgl) {
                    return;
                }

                var d = new Date(tgl + 'T00:00:00');
                d.setDate(d.getDate() + hari);

                var pad = function (n) { return String(n).padStart(2, '0'); };
                document.getElementById('tanggal_jatuh_tempo').value =
                    d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
            }

            document.getElementById('jatuh-tempo-hari').addEventListener('change', hitungJatuhTempo);
            document.getElementById('tanggal_faktur').addEventListener('change', hitungJatuhTempo);

            tabel.addEventListener('click', function (event) {
                var buka = event.target.closest('.buka-list-obat');
                if (buka) {
                    targetBaris = buka.closest('tr');
                    targetHidden = targetBaris.querySelector('.obat-id');
                    targetTeks = targetBaris.querySelector('.cari-obat');
                    listQ = '';
                    document.getElementById('list-cari').value = '';
                    listPage = 1;
                    instanceModal(modalEl)?.show();
                    return;
                }

                var tombol = event.target.closest('.hapus-detail');
                if (tombol) {
                    tombol.closest('tr').remove();
                }
            });
        })();
    </script>
@endpush
