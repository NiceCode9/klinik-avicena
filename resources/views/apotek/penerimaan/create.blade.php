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
                                <th style="width:160px">Kedaluwarsa</th>
                                <th style="width:110px">Jumlah</th>
                                <th style="width:150px">HNA</th>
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
@endsection

@push('scripts')
    <script>
        (function () {
            var tabel = document.querySelector('#tabel-detail tbody');
            var template = document.getElementById('template-detail');
            var urlCari = @json(route('penerimaan.cari-obat'));
            var berikutnya = {{ max(array_keys($baris)) + 1 }};

            function pasangPencarian(input) {
                var sel = input.closest('td');
                var hidden = sel.querySelector('.obat-id');
                var hasil = sel.querySelector('.hasil-obat');
                var timer = null;

                input.addEventListener('input', function () {
                    hidden.value = '';
                    clearTimeout(timer);
                    var q = input.value.trim();
                    if (q.length < 2) {
                        hasil.innerHTML = '';
                        return;
                    }
                    timer = setTimeout(async function () {
                        var res = await fetch(urlCari + '?q=' + encodeURIComponent(q), {
                            headers: { Accept: 'application/json' },
                        });
                        if (!res.ok) return;
                        var data = await res.json();
                        hasil.innerHTML = '';
                        data.forEach(function (item) {
                            var tombol = document.createElement('button');
                            tombol.type = 'button';
                            tombol.className = 'list-group-item list-group-item-action py-1 small';
                            tombol.textContent = item.kode + ' - ' + item.nama
                                + (item.satuan ? ' (' + item.satuan.nama + ')' : '');
                            tombol.addEventListener('click', function () {
                                hidden.value = item.id;
                                input.value = item.nama;
                                hasil.innerHTML = '';
                            });
                            hasil.appendChild(tombol);
                        });
                    }, 300);
                });

                input.addEventListener('blur', function () {
                    setTimeout(function () { hasil.innerHTML = ''; }, 150);
                });
            }

            function siapkanBaris(scope) {
                scope.querySelectorAll('.cari-obat').forEach(pasangPencarian);
            }

            siapkanBaris(tabel);

            document.getElementById('tambah-detail').addEventListener('click', function () {
                var baris = template.content.cloneNode(true);
                baris.querySelectorAll('input, select').forEach(function (input) {
                    input.name = input.name.replace('__INDEX__', berikutnya);
                });
                siapkanBaris(baris);
                tabel.appendChild(baris);
                berikutnya++;
            });

            tabel.addEventListener('click', function (event) {
                var tombol = event.target.closest('.hapus-detail');
                if (tombol) {
                    tombol.closest('tr').remove();
                }
            });
        })();
    </script>
@endpush
