@extends('layouts.app')

@section('title', 'Retur Pasien Baru')
@section('page-title', 'Retur Pasien Baru')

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
        <div class="card-header">Pasien</div>
        <div class="card-body">
            <form method="get" action="{{ route('retur-pasien.create') }}" class="row g-3 align-items-end">
                <div class="col-md-8">
                    <label for="pasien_cari" class="form-label">Cari Pasien</label>
                    <input type="hidden" name="pasien_id" id="pasien_id" value="{{ $pasien?->id }}">
                    <input type="text" id="pasien_cari" class="form-control cari-pasien" autocomplete="off"
                        placeholder="Ketik nama atau nomor rekam medis"
                        value="{{ $pasien ? $pasien->no_rekam_medis.' - '.$pasien->nama_lengkap : '' }}">
                    <div class="list-group list-group-flush hasil-pasien"></div>
                    @if ($pasien)
                        <div class="form-text">
                            Pasien terpilih: {{ $pasien->no_rekam_medis }} - {{ $pasien->nama_lengkap }}
                        </div>
                    @endif
                </div>
                <div class="col-md-4">
                    <button type="submit" class="btn btn-outline-primary">Tampilkan Sumber</button>
                </div>
            </form>
        </div>
    </div>

    @if ($pasien)
        <div class="card mb-3">
            <div class="card-header">Sumber Retur</div>
            <div class="card-body">
                <form method="get" action="{{ route('retur-pasien.create') }}" class="row g-3 align-items-end">
                    <input type="hidden" name="pasien_id" value="{{ $pasien->id }}">
                    <div class="col-md-4">
                        <label for="sumber_tipe" class="form-label">Jenis Sumber</label>
                        <select id="sumber_tipe" name="sumber_tipe" class="form-select">
                            <option value="resep" @selected($sumberTipe === 'resep')>Resep</option>
                            <option value="penjualan" @selected($sumberTipe === 'penjualan')>Penjualan Umum</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label for="sumber_id" class="form-label">Dokumen Sumber</label>
                        <select id="sumber_id" name="sumber_id" class="form-select">
                            <option value="">Pilih sumber</option>
                            @foreach ($daftarSumber as $item)
                                <option value="{{ $item->id }}" @selected((string) request('sumber_id') === (string) $item->id)>
                                    @if ($sumberTipe === 'resep')
                                        {{ $item->no_resep }} - {{ $item->diserahkan_pada?->format('d-m-Y') ?? '-' }}
                                    @else
                                        {{ $item->no_penjualan }} - {{ $item->tanggal->format('d-m-Y') }}
                                        - Rp {{ number_format($item->total, 0, ',', '.') }}
                                    @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn-outline-primary">Pilih Sumber</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if ($sumber)
        <form method="post" action="{{ route('retur-pasien.store') }}">
            @csrf
            <input type="hidden" name="pasien_id" value="{{ $pasien->id }}">
            <input type="hidden" name="sumber_tipe" value="{{ $sumberTipe }}">
            <input type="hidden" name="sumber_id" value="{{ $sumber->id }}">

            <div class="card mb-3">
                <div class="card-header">Data Retur</div>
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="text-muted small">Pasien</div>
                            <div class="fw-semibold">{{ $pasien->no_rekam_medis }} - {{ $pasien->nama_lengkap }}</div>
                        </div>
                        <div class="col-md-6">
                            <div class="text-muted small">Sumber</div>
                            <div class="fw-semibold">
                                @if ($sumber instanceof \App\Models\Erm\Resep)
                                    Resep {{ $sumber->no_resep }}
                                @else
                                    Penjualan {{ $sumber->no_penjualan }}
                                @endif
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label for="alasan" class="form-label">Alasan</label>
                            <input type="text" id="alasan" name="alasan" maxlength="255"
                                class="form-control @error('alasan') is-invalid @enderror"
                                value="{{ old('alasan') }}">
                            @error('alasan')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-md-3">
                            <label for="tanggal" class="form-label">Tanggal</label>
                            <input type="date" id="tanggal" name="tanggal"
                                class="form-control @error('tanggal') is-invalid @enderror"
                                value="{{ old('tanggal', today()->toDateString()) }}">
                            @error('tanggal')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <div class="form-check">
                                <input type="checkbox" id="obat_utuh" name="obat_utuh" value="1"
                                    class="form-check-input @error('obat_utuh') is-invalid @enderror"
                                    @checked(old('obat_utuh'))>
                                <label for="obat_utuh" class="form-check-label">
                                    Obat belum dibuka atau tidak rusak
                                </label>
                                @error('obat_utuh')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header">Rincian Batch</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Obat</th>
                                    <th>No. Bets</th>
                                    <th>Kedaluwarsa</th>
                                    <th class="text-end">Jumlah Sumber</th>
                                    <th class="text-end">Sudah Diretur</th>
                                    <th class="text-end">Sisa Dapat Diretur</th>
                                    <th style="width:130px">Jumlah Retur</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($baris as $index => $item)
                                    <tr>
                                        <td>{{ $item['obat']?->nama ?? '-' }}</td>
                                        <td>{{ $item['batch']?->nomor_bets ?? '-' }}</td>
                                        <td>{{ $item['batch']?->tanggal_kedaluwarsa?->format('d-m-Y') ?? '-' }}</td>
                                        <td class="text-end">{{ number_format($item['jumlah_sumber'], 3, ',', '.') }}</td>
                                        <td class="text-end">{{ number_format($item['sudah_retur'], 3, ',', '.') }}</td>
                                        <td class="text-end">{{ number_format($item['tersedia'], 3, ',', '.') }}</td>
                                        <td>
                                            <input type="hidden" name="detail[{{ $index }}][stok_batch_id]"
                                                value="{{ $item['stok_batch_id'] }}">
                                            <input type="number" step="0.001" min="0.001"
                                                name="detail[{{ $index }}][jumlah]"
                                                class="form-control form-control-sm"
                                                value="{{ old("detail.$index.jumlah") }}">
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-3">
                                            Tidak ada batch yang dapat diretur dari sumber ini.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">Simpan Draf</button>
                <a href="{{ route('retur-pasien.index') }}" class="btn btn-secondary">Batal</a>
            </div>
        </form>
    @endif
@endsection

@push('scripts')
    <script>
        (function () {
            var input = document.getElementById('pasien_cari');
            if (!input) return;

            var hidden = document.getElementById('pasien_id');
            var hasil = document.querySelector('.hasil-pasien');
            var url = @json(route('penjualan-umum.cari-pasien'));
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
                    var res = await fetch(url + '?q=' + encodeURIComponent(q), {
                        headers: { Accept: 'application/json' },
                    });
                    if (!res.ok) return;
                    var data = await res.json();
                    hasil.innerHTML = '';
                    data.forEach(function (item) {
                        var tombol = document.createElement('button');
                        tombol.type = 'button';
                        tombol.className = 'list-group-item list-group-item-action py-1 small';
                        tombol.textContent = item.no_rekam_medis + ' - ' + item.nama_lengkap;
                        tombol.addEventListener('click', function () {
                            hidden.value = item.id;
                            input.value = item.no_rekam_medis + ' - ' + item.nama_lengkap;
                            hasil.innerHTML = '';
                        });
                        hasil.appendChild(tombol);
                    });
                }, 300);
            });

            input.addEventListener('blur', function () {
                setTimeout(function () { hasil.innerHTML = ''; }, 150);
            });
        })();
    </script>
@endpush
