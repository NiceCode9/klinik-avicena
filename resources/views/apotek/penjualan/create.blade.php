@extends('layouts.app')

@section('title', 'Penjualan Baru')
@section('page-title', 'Penjualan Baru')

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

    <form method="post" action="{{ route('penjualan-umum.store') }}">
        @csrf

        <div class="card mb-3">
            <div class="card-header">Data Pembeli</div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="pasien_cari" class="form-label">Pasien (opsional)</label>
                        <input type="hidden" name="pasien_id" id="pasien_id" value="{{ old('pasien_id') }}">
                        <input type="text" id="pasien_cari" class="form-control cari-pasien" autocomplete="off"
                            placeholder="Ketik nama atau nomor rekam medis"
                            value="{{ $pasienTerpilih ? $pasienTerpilih->no_rekam_medis.' - '.$pasienTerpilih->nama_lengkap : '' }}">
                        <div class="list-group list-group-flush hasil-pasien"></div>
                        <div class="form-text">Kosongkan pasien bila pembeli umum.</div>
                    </div>
                    <div class="col-md-6">
                        <label for="nama_pembeli" class="form-label">Nama Pembeli</label>
                        <input type="text" id="nama_pembeli" name="nama_pembeli" maxlength="150"
                            class="form-control @error('nama_pembeli') is-invalid @enderror"
                            value="{{ old('nama_pembeli') }}">
                        @error('nama_pembeli')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div class="form-text">Wajib bila pasien tidak dipilih.</div>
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
                                <th style="width:130px">Jumlah</th>
                                <th style="width:50px"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($baris as $index => $item)
                                @include('apotek.penjualan._baris', ['index' => $index, 'baris' => $item])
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
            <a href="{{ route('penjualan-umum.index') }}" class="btn btn-secondary">Batal</a>
        </div>

        <template id="template-detail">
            @include('apotek.penjualan._baris', ['index' => '__INDEX__', 'baris' => []])
        </template>
    </form>
@endsection

@push('scripts')
    <script>
        (function () {
            var tabel = document.querySelector('#tabel-detail tbody');
            var template = document.getElementById('template-detail');
            var urlObat = @json(route('penerimaan.cari-obat'));
            var urlPasien = @json(route('penjualan-umum.cari-pasien'));
            var berikutnya = {{ max(array_keys($baris)) + 1 }};

            function pasangPencarian(input, url, wadahHasil, hidden, formatLabel) {
                var timer = null;

                input.addEventListener('input', function () {
                    if (hidden) {
                        hidden.value = '';
                    }
                    clearTimeout(timer);
                    var q = input.value.trim();
                    if (q.length < 2) {
                        wadahHasil.innerHTML = '';
                        return;
                    }
                    timer = setTimeout(async function () {
                        var res = await fetch(url + '?q=' + encodeURIComponent(q), {
                            headers: { Accept: 'application/json' },
                        });
                        if (!res.ok) return;
                        var data = await res.json();
                        wadahHasil.innerHTML = '';
                        data.forEach(function (item) {
                            var tombol = document.createElement('button');
                            tombol.type = 'button';
                            tombol.className = 'list-group-item list-group-item-action py-1 small';
                            tombol.textContent = formatLabel(item);
                            tombol.addEventListener('click', function () {
                                if (hidden) {
                                    hidden.value = item.id;
                                }
                                input.value = formatLabel(item);
                                wadahHasil.innerHTML = '';
                            });
                            wadahHasil.appendChild(tombol);
                        });
                    }, 300);
                });

                input.addEventListener('blur', function () {
                    setTimeout(function () { wadahHasil.innerHTML = ''; }, 150);
                });
            }

            function siapkanBaris(scope) {
                scope.querySelectorAll('.cari-obat').forEach(function (input) {
                    pasangPencarian(
                        input,
                        urlObat,
                        input.closest('td').querySelector('.hasil-obat'),
                        input.closest('td').querySelector('.obat-id'),
                        function (item) {
                            return item.kode + ' - ' + item.nama
                                + (item.satuan ? ' (' + item.satuan.nama + ')' : '');
                        },
                    );
                });
            }

            siapkanBaris(tabel);

            pasangPencarian(
                document.getElementById('pasien_cari'),
                urlPasien,
                document.querySelector('.hasil-pasien'),
                document.getElementById('pasien_id'),
                function (item) {
                    return item.no_rekam_medis + ' - ' + item.nama_lengkap;
                },
            );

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
