@extends('layouts.app')

@section('title', 'Buat Resep')
@section('page-title', 'Buat Resep')

@section('content')
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-body">
            <form method="get" action="{{ route('resep.create') }}" class="row g-2">
                <div class="col-md-6">
                    <label class="form-label">ID Pemeriksaan</label>
                    <input type="number" name="pemeriksaan_id" class="form-control" value="{{ $pemeriksaan?->id }}">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">Muat</button>
                </div>
            </form>
        </div>
    </div>

    @if ($pemeriksaan)
        @php
            $oldItems = old('items', []);
            $initialItems = is_array($oldItems) && count($oldItems) > 0 ? array_values($oldItems) : [[]];
            $initialItems = collect($initialItems)->map(function ($item) {
                if (is_array($item) && isset($item['bahan']) && is_array($item['bahan'])) {
                    $item['bahan'] = array_values($item['bahan']);
                }

                return $item;
            })->all();
            $bahanIndexAwal = collect($initialItems)->sum(fn ($item) => count($item['bahan'] ?? []));
        @endphp

        <div class="card mb-3">
            <div class="card-body">
                <p class="mb-1">
                    Pasien: <strong>{{ $pemeriksaan->kunjungan?->pasien?->nama_lengkap ?? '-' }}</strong>
                    ({{ $pemeriksaan->kunjungan?->pasien?->no_rekam_medis ?? '-' }})
                </p>
                <p class="mb-0">
                    Poli: {{ $pemeriksaan->poli?->nama ?? '-' }}
                    &middot; Dokter: {{ $pemeriksaan->dokter?->nama ?? '-' }}
                    &middot; Tanggal: {{ $pemeriksaan->created_at?->format('d-m-Y') ?? '-' }}
                </p>
            </div>
        </div>

        @if ($riwayat)
            <div class="card mb-3">
                <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>
                        Riwayat e-Resep &mdash; {{ $riwayat->no_resep }}
                        ({{ $riwayat->created_at?->format('d-m-Y') }})
                    </span>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="copy-riwayat"
                        data-url="{{ route('resep.riwayat', ['pemeriksaan_id' => $pemeriksaan->id]) }}">
                        Copy Riwayat e-Resep
                    </button>
                </div>
                <div class="card-body">
                    <ul class="mb-0">
                        @foreach ($riwayat->resepItem as $item)
                            <li>
                                {{ $item->jenis === 'reguler' ? ($item->obat?->nama ?? '-') : ($item->nama_racikan ?? 'Racikan') }}
                                &mdash; {{ (float) $item->jumlah }}
                                &middot; {{ $item->aturan_pakai ?: '-' }}
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <form id="form-resep" method="post" action="{{ route('resep.store') }}">
            @csrf
            <input type="hidden" name="pemeriksaan_id" value="{{ $pemeriksaan->id }}">

            <div id="item-list">
                @foreach ($initialItems as $index => $item)
                    @if (($item['jenis'] ?? 'reguler') === 'racikan')
                        @include('master.resep._racikan', ['index' => $index, 'item' => $item])
                    @else
                        @include('master.resep._reguler', ['index' => $index, 'item' => $item])
                    @endif
                @endforeach
            </div>

            <div class="d-flex gap-2 mb-3">
                <button type="button" class="btn btn-outline-primary" id="tambah-reguler">Tambah Obat</button>
                <button type="button" class="btn btn-outline-primary" id="tambah-racikan">Tambah Racikan</button>
            </div>

            <button type="submit" class="btn btn-primary">Simpan Resep</button>
        </form>

        <datalist id="satuan-dosis-list">
            @foreach ($satuanList as $satuan)
                <option value="{{ $satuan->nama }}"></option>
            @endforeach
        </datalist>

        <template id="tpl-reguler">@include('master.resep._reguler', ['index' => '__INDEX__', 'item' => []])</template>
        <template id="tpl-racikan">@include('master.resep._racikan', ['index' => '__INDEX__', 'item' => []])</template>
        <template id="tpl-bahan">@include('master.resep._bahan', ['index' => '__INDEX__', 'bahanIndex' => '__B__', 'bahan' => []])</template>

        <script>
            (() => {
                'use strict';

                const itemList = document.getElementById('item-list');
                const form = document.getElementById('form-resep');
                let itemIndex = {{ count($initialItems) }};
                let bahanIndex = {{ $bahanIndexAwal }};

                window.racikanTemplates = @json($racikanTemplates);

                function isiNilai(kartu, data) {
                    kartu.querySelectorAll('[data-field]').forEach((el) => {
                        const kunci = el.dataset.field;
                        if (data[kunci] !== undefined && data[kunci] !== null) {
                            el.value = String(data[kunci]);
                        }
                    });
                }

                function kartuDariTemplate(idTemplate, index, data) {
                    const html = document.getElementById(idTemplate).innerHTML.replaceAll('__INDEX__', index);
                    const wadah = document.createElement('div');
                    wadah.innerHTML = html.trim();
                    const kartu = wadah.firstElementChild;
                    isiNilai(kartu, data || {});

                    return kartu;
                }

                function hapusKartuKosong() {
                    if (itemList.children.length !== 1) {
                        return;
                    }
                    const kartu = itemList.firstElementChild;
                    const terisi = Array.from(kartu.querySelectorAll('[data-field]')).some((el) => {
                        if (el.type === 'hidden') {
                            return false;
                        }
                        const kunci = el.dataset.field;
                        if ((kunci === 'satuan_periode' && el.value === 'hari') || (kunci === 'kode_rute' && el.value === 'PO')) {
                            return false;
                        }

                        return el.value !== '';
                    });
                    if (!terisi) {
                        itemList.innerHTML = '';
                    }
                }

                function tambahBahan(kartu, data) {
                    const daftar = kartu.querySelector('[data-bahan-list]');
                    const html = document.getElementById('tpl-bahan').innerHTML
                        .replaceAll('__INDEX__', kartu.dataset.index)
                        .replaceAll('__B__', bahanIndex++);
                    const wadah = document.createElement('div');
                    wadah.innerHTML = html.trim();
                    const baris = wadah.firstElementChild;
                    isiNilai(baris, data || {});
                    daftar.appendChild(baris);
                }

                function tambahReguler(data) {
                    hapusKartuKosong();
                    itemList.appendChild(kartuDariTemplate('tpl-reguler', itemIndex++, data));
                }

                function tambahRacikan(data) {
                    hapusKartuKosong();
                    const kartu = kartuDariTemplate('tpl-racikan', itemIndex++, data);
                    itemList.appendChild(kartu);
                    ((data || {}).bahan || []).forEach((bahan) => tambahBahan(kartu, bahan));
                }

                document.getElementById('tambah-reguler').addEventListener('click', () => tambahReguler({}));
                document.getElementById('tambah-racikan').addEventListener('click', () => tambahRacikan({}));

                itemList.addEventListener('click', (e) => {
                    if (e.target.closest('[data-hapus-bahan]')) {
                        e.target.closest('[data-bahan-row]').remove();
                    } else if (e.target.closest('[data-tambah-bahan]')) {
                        tambahBahan(e.target.closest('.item-card'), {});
                    } else if (e.target.closest('[data-hapus]')) {
                        e.target.closest('.item-card').remove();
                    }
                });

                itemList.addEventListener('change', (e) => {
                    if (!e.target.matches('[data-racikan-template]')) {
                        return;
                    }
                    const kartu = e.target.closest('.item-card');
                    const template = window.racikanTemplates[e.target.value];
                    if (!template) {
                        return;
                    }
                    const nama = kartu.querySelector('[data-field="nama_racikan"]');
                    if (nama && !nama.value) {
                        nama.value = template.nama || '';
                    }
                    kartu.querySelector('[data-bahan-list]').innerHTML = '';
                    (template.bahan || []).forEach((bahan) => tambahBahan(kartu, bahan));
                });

                const copy = document.getElementById('copy-riwayat');
                if (copy) {
                    copy.addEventListener('click', async () => {
                        if (itemList.children.length > 0 && !confirm('Ganti item saat ini dengan riwayat resep?')) {
                            return;
                        }
                        const res = await fetch(copy.dataset.url, { headers: { Accept: 'application/json' } });
                        if (!res.ok) {
                            alert('Riwayat tidak dapat dimuat.');
                            return;
                        }
                        const data = await res.json();
                        itemList.innerHTML = '';
                        (data.items || []).forEach((item) => {
                            if (item.jenis === 'racikan') {
                                tambahRacikan(item);
                            } else {
                                tambahReguler(item);
                            }
                        });
                    });
                }

                form.addEventListener('submit', (e) => {
                    if (itemList.children.length === 0) {
                        e.preventDefault();
                        alert('Tambahkan minimal satu item.');
                    }
                });
            })();
        </script>

        @include('master.resep._preset-js')
    @endif
@endsection
