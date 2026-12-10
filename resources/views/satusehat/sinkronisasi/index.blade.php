@extends('layouts.app')

@section('title', 'Monitor & Re-sync SATUSEHAT')
@section('page-title', 'Monitor & Re-sync SATUSEHAT')

@section('content')
    <p class="text-muted">
        Ringkasan pengiriman, kegagalan, dan Re-sync. Payload/respons tidak ditampilkan di halaman ini.
    </p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    @if (session('galat'))
        <div class="alert alert-danger">{{ session('galat') }}</div>
    @endif

    @if ($kegagalanListener > 0)
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle"></i>
            {{ $kegagalanListener }} kegagalan listener SATUSEHAT hari ini. Periksa log aplikasi dan log aktivitas sistem.
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header">Ringkasan per Resource</div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Resource</th>
                                <th class="text-end">Menunggu</th>
                                <th class="text-end">Berhasil</th>
                                <th class="text-end">Gagal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($ringkasan as $resource => $status)
                                <tr>
                                    <td>{{ $resource }}</td>
                                    <td class="text-end">{{ $status['menunggu'] }}</td>
                                    <td class="text-end text-success">{{ $status['berhasil'] }}</td>
                                    <td class="text-end {{ $status['gagal'] > 0 ? 'text-danger fw-semibold' : '' }}">
                                        {{ $status['gagal'] }}
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">Belum ada data sinkronisasi.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header">Rasio Composition : Encounter Hari Ini</div>
                <div class="card-body">
                    <div class="fs-2 fw-semibold">
                        {{ $rasio['composition'] }} : {{ $rasio['encounter'] }}
                    </div>
                    <div class="text-muted">
                        @if ($rasio['persen'] === null)
                            Belum ada Encounter finished hari ini.
                        @else
                            Composition berhasil {{ $rasio['persen'] }}% dari Encounter finished.
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Sinkronisasi Gagal</span>
            <a href="{{ route('satusehat.ekspor', array_filter($filter)) }}" class="btn btn-sm btn-outline-secondary">
                Ekspor CSV
            </a>
        </div>
        <div class="card-body border-bottom">
            <div class="d-flex flex-wrap gap-2 align-items-end">
                <form method="GET" action="{{ route('satusehat.index') }}" class="row g-2 align-items-end flex-grow-1">
                    <div class="col-md-3">
                        <label class="form-label" for="tanggal">Tanggal dibuat</label>
                        <input type="date" class="form-control" id="tanggal" name="tanggal"
                            value="{{ $filter['tanggal'] }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="jenis">Jenis resource</label>
                        <select class="form-select" id="jenis" name="jenis">
                            <option value="">Semua</option>
                            @foreach ($jenis as $item)
                                <option value="{{ $item }}" @selected($filter['jenis'] === $item)>{{ $item }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6 d-flex gap-2">
                        <button type="submit" class="btn btn-primary">Terapkan</button>
                        <a href="{{ route('satusehat.index') }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </form>

                @izin('satusehat.sinkronisasi', 'ubah')
                    @if ($gagal->total() > 0)
                        <form method="POST" action="{{ route('satusehat.resync-massal', array_filter($filter)) }}">
                            @csrf
                            <button type="submit" class="btn btn-danger"
                                onclick="return confirm('Jadwalkan ulang {{ $gagal->total() }} sinkronisasi gagal?')">
                                Re-sync semua gagal ({{ $gagal->total() }})
                            </button>
                        </form>
                    @endif
                @endizin
            </div>
        </div>

        @if ($gagal->isEmpty())
            <div class="card-body text-center text-muted py-4">
                Tidak ada sinkronisasi gagal pada filter ini.
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width:150px">Dibuat</th>
                            <th>Resource</th>
                            <th>Referensi</th>
                            <th class="text-end" style="width:90px">Percobaan</th>
                            <th>Pesan galat</th>
                            <th class="text-end pe-3" style="width:110px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($gagal as $baris)
                            <tr>
                                <td>{{ $baris->created_at?->format('d/m/Y H:i') }}</td>
                                <td>
                                    {{ $baris->jenis_resource }}
                                    <span class="badge text-bg-secondary">{{ $baris->aksi }}</span>
                                </td>
                                <td>
                                    {{ $baris->referensi_tabel }}#{{ $baris->referensi_id }}
                                    @if ($baris->sub_kunci !== '')
                                        <span class="text-muted">/ {{ $baris->sub_kunci }}</span>
                                    @endif
                                </td>
                                <td class="text-end">{{ $baris->jumlah_percobaan }}</td>
                                <td class="small text-danger">{{ \Illuminate\Support\Str::limit($baris->pesan_galat, 140) }}</td>
                                <td class="text-end pe-3">
                                    @izin('satusehat.sinkronisasi', 'ubah')
                                        <div class="d-flex gap-1 justify-content-end">
                                            <a href="{{ route('satusehat.detail', $baris) }}" class="btn btn-sm btn-outline-secondary">Detail</a>
                                            <form method="POST" action="{{ route('satusehat.resync', $baris) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-danger">Re-sync</button>
                                            </form>
                                        </div>
                                    @endizin
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($gagal->hasPages())
                <div class="card-footer">{{ $gagal->links() }}</div>
            @endif
        @endif
    </div>

    <div class="card mt-4">
        <div class="card-header">Berhasil Terakhir</div>

        @if ($terbaru->isEmpty())
            <div class="card-body text-center text-muted py-4">Belum ada sinkronisasi berhasil.</div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width:150px">Terkirim</th>
                            <th>Resource</th>
                            <th>Referensi</th>
                            <th>IHS ID</th>
                            <th class="text-end pe-3" style="width:140px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($terbaru as $baris)
                            <tr>
                                <td>{{ $baris->terkirim_pada?->format('d/m/Y H:i') }}</td>
                                <td>
                                    {{ $baris->jenis_resource }}
                                    <span class="badge text-bg-secondary">{{ $baris->aksi }}</span>
                                </td>
                                <td>{{ $baris->referensi_tabel }}#{{ $baris->referensi_id }}</td>
                                <td class="small text-muted">{{ $baris->ihs_id }}</td>
                                <td class="text-end pe-3">
                                    @izin('satusehat.sinkronisasi', 'ubah')
                                        <div class="d-flex gap-1 justify-content-end">
                                            <a href="{{ route('satusehat.detail', $baris) }}" class="btn btn-sm btn-outline-secondary">Detail</a>
                                            <form method="POST" action="{{ route('satusehat.resync', $baris) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-primary">Perbarui (PUT)</button>
                                            </form>
                                        </div>
                                    @endizin
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
