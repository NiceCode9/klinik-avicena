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

                            <div id="panel-reguler">
                                <div class="row g-2 mb-2">
                                    <div class="col-md-6">
                                        <label class="form-label">Kode</label>
                                        <input type="text" id="info-kode" class="form-control" readonly>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Jenis</label>
                                        <input type="text" id="info-jenis" class="form-control" readonly>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Sisa</label>
                                        <input type="text" id="info-sisa" class="form-control" readonly>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Satuan</label>
                                        <input type="text" id="info-satuan" class="form-control" readonly>
                                    </div>
                                </div>
                                @include('master.resep._reguler', [
                                    'index' => 0,
                                    'item' => old('entri', []),
                                    'namaDasar' => 'entri',
                                    'sembunyikanHapus' => true,
                                ])
                            </div>

                            <div id="panel-racikan" class="d-none">
                                @include('master.resep._racikan', [
                                    'index' => 0,
                                    'item' => old('entriRacikan', []),
                                    'namaDasar' => 'entriRacikan',
                                    'sembunyikanHapus' => true,
                                ])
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

<datalist id="satuan-dosis-list">
    @foreach ($satuanList ?? [] as $satuan)
        <option value="{{ $satuan->nama }}"></option>
    @endforeach
</datalist>

<template id="tpl-entri-bahan">@include('master.resep._bahan', ['index' => 0, 'bahanIndex' => '__B__', 'bahan' => [], 'namaDasar' => 'entriRacikan[bahan][__B__]'])</template>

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
        const kunciWajib = ['jumlah', 'dosis', 'satuan_dosis', 'frekuensi', 'periode', 'satuan_periode', 'kode_rute', 'lama_hari'];
        let mode = 'reguler';
        let counter = {{ $oldItems !== [] ? max(array_keys($oldItems)) + 1 : 0 }};
        let bahanIndex = 0;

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

        function opsiObat(id) {
            const select = panelReguler.querySelector('[data-field="obat_id"]');

            return select ? [...select.options].find((o) => o.value === String(id)) : null;
        }

        function labelObat(id) {
            const opsi = opsiObat(id);

            return opsi ? opsi.textContent.split(' - stok')[0].trim() : ('Obat #' + id);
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

        const selectObat = panelReguler.querySelector('[data-field="obat_id"]');
        selectObat?.addEventListener('change', () => {
            const opsi = selectObat.selectedOptions[0];
            document.getElementById('info-kode').value = opsi?.dataset.kode ?? '';
            document.getElementById('info-jenis').value = opsi?.dataset.jenis ?? '';
            document.getElementById('info-sisa').value = opsi?.dataset.sisa ?? '';
            document.getElementById('info-satuan').value = opsi?.dataset.satuan ?? '';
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
                    alert('Lengkapi jumlah dan dosis terlebih dahulu.');

                    return;
                }
                const opsi = opsiObat(data.obat_id);
                tambahBaris(data, labelObat(data.obat_id), 'Reguler', opsi?.dataset.satuan ?? '-');
                resetPanel(panelReguler);
                ['info-kode', 'info-jenis', 'info-sisa', 'info-satuan'].forEach((id) => { document.getElementById(id).value = ''; });
            } else {
                const data = nilaiPanel(panelRacikan);
                data.jenis = 'racikan';
                data.bahan = bahanDariPanel(panelRacikan);
                if (!data.nama_racikan || data.bahan.length === 0 || data.bahan.some((b) => !b.obat_id || !b.jumlah_bahan || !b.satuan_id)) {
                    alert('Racikan wajib memiliki nama dan minimal satu bahan yang lengkap.');

                    return;
                }
                if (kunciWajib.some((kunci) => !data[kunci])) {
                    alert('Lengkapi jumlah dan dosis terlebih dahulu.');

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
                    const opsi = opsiObat(item.obat_id);
                    tambahBaris(item, labelObat(item.obat_id), 'Reguler', opsi?.dataset.satuan ?? '-');
                }
            });
        });

        form.addEventListener('submit', (e) => {
            if (daftar.querySelectorAll('tr[data-item]').length === 0) {
                e.preventDefault();
                alert('Tambahkan minimal satu item.');
            }
        });

        renumber();
        perbaruiPratinjau();
    })();
</script>
