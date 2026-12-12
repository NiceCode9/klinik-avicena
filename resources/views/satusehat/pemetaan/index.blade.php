@extends('layouts.app')

@section('title', 'Kesiapan Data')
@section('page-title', 'Kesiapan Data')

@section('content')
    <p class="text-muted">
        Master yang belum lengkap untuk SATUSEHAT. Lengkapi lewat form edit, cari IHS otomatis, atau verifikasi IHS Location.
    </p>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    @if (session('galat'))
        <div class="alert alert-danger">{{ session('galat') }}</div>
    @endif

    @if ($hasilIhs)
        <div class="alert {{ $hasilIhs['berhasil'] ? 'alert-success' : 'alert-danger' }}">
            {{ $hasilIhs['pesan'] }}
        </div>
    @endif

    @if ($ihsDiproses)
        <div class="alert alert-info d-flex justify-content-between align-items-center">
            <span>Pencarian IHS sedang diproses di antrean.</span>
            <a href="{{ route('satusehat-pemetaan.index', ['kategori' => $terpilih]) }}" class="btn btn-sm btn-outline-primary">
                Muat ulang
            </a>
        </div>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Organization</span>
                    @izin('satusehat.pemetaan', 'ubah')
                        <form method="POST" action="{{ route('satusehat-pemetaan.organization.sync') }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="bi bi-arrow-repeat"></i> Sync
                            </button>
                        </form>
                    @endizin
                </div>
                <div class="card-body">
                    @if ($organization)
                        <div class="fs-5 fw-semibold">{{ $organization->nama }}</div>
                        <div class="small text-muted">IHS: {{ $organization->ihs_id ?: '-' }}</div>
                        @if ($organization->alamat)
                            <div class="small mt-1">{{ $organization->alamat }}</div>
                        @endif
                        @if ($organization->telepon || $organization->email)
                            <div class="small text-muted mt-1">
                                {{ $organization->telepon }}
                                @if ($organization->telepon && $organization->email) · @endif
                                {{ $organization->email }}
                            </div>
                        @endif
                    @else
                        <p class="text-muted mb-0">
                            Belum ada data Organization. Klik Sync untuk mengambil dari SATUSEHAT.
                        </p>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Location</span>
                    @izin('satusehat.pemetaan', 'ubah')
                        <form method="POST" action="{{ route('satusehat-pemetaan.location.sync') }}">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-primary">
                                <i class="bi bi-arrow-repeat"></i> Sync
                            </button>
                        </form>
                    @endizin
                </div>
                <div class="card-body">
                    <div class="fs-3 fw-semibold">{{ $ringkasanLokasi['total'] }}</div>
                    <div class="small text-muted">
                        {{ $ringkasanLokasi['terpetakan'] }} sudah punya IHS Location.
                    </div>
                    <div class="small text-muted mt-2">
                        Sync menambah/menautkan baris di Master Lokasi; tidak menghapus data lokal.
                    </div>
                    <a href="{{ route('satusehat-pemetaan.index', ['kategori' => 'lokasi']) }}" class="small">
                        Lihat daftar lokasi
                    </a>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        @foreach ($kategori as $kunci => $item)
            <div class="col-6 col-md-4 col-xl-3">
                <a href="{{ route('satusehat-pemetaan.index', ['kategori' => $kunci]) }}"
                    class="card h-100 text-decoration-none {{ $terpilih === $kunci ? 'border-primary' : '' }}">
                    <div class="card-body">
                        <div class="small text-muted">{{ $item['label'] }}</div>
                        <div class="fs-3 fw-semibold {{ $item['jumlah'] > 0 ? 'text-warning' : 'text-success' }}">
                            {{ $item['jumlah'] }}
                        </div>
                        <div class="small text-muted">{{ $item['keterangan'] }}</div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    @php($aktif = $kategori[$terpilih])
    @php($kategoriIhs = in_array($terpilih, ['pasien', 'dokter', 'nakes'], true))

    <div class="card mt-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>{{ $aktif['label'] }} belum lengkap</span>
            <span class="badge text-bg-secondary">{{ $aktif['jumlah'] }}</span>
        </div>

        @if ($aktif['daftar']->isEmpty())
            <div class="card-body text-center text-muted py-4">
                Semua {{ strtolower($aktif['label']) }} sudah lengkap.
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Nama</th>
                            <th style="width:160px">Kode</th>
                            <th>Yang belum lengkap</th>
                            <th class="text-end pe-3" style="width:230px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($aktif['daftar'] as $baris)
                            <tr>
                                <td>
                                    {{ $baris['judul'] }}
                                    @if ($baris['catatan'])
                                        <div class="small text-muted">{{ $baris['catatan'] }}</div>
                                    @endif
                                </td>
                                <td>{{ $baris['kode'] ?? '-' }}</td>
                                <td>
                                    @foreach ($baris['kurang'] as $kurang)
                                        <span class="badge text-bg-warning">{{ $kurang }}</span>
                                    @endforeach
                                </td>
                                <td class="text-end pe-3">
                                    <div class="d-flex gap-1 justify-content-end">
                                        @if ($baris['bisa_cari_ihs'])
                                            <form method="POST"
                                                action="{{ route('satusehat-pemetaan.ihs', ['kategori' => $terpilih, 'id' => $baris['id']]) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-primary">Cari IHS</button>
                                            </form>
                                        @endif

                                        @if ($baris['bisa_verifikasi'])
                                            <form method="POST"
                                                action="{{ route('satusehat-pemetaan.ihs', ['kategori' => $terpilih, 'id' => $baris['id']]) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-primary">Verifikasi</button>
                                            </form>
                                        @endif

                                        <a href="{{ $baris['rute_edit'] }}" class="btn btn-sm btn-warning">
                                            {{ $kategoriIhs && ! $baris['nik_terisi'] ? 'Lengkapi NIK' : 'Lengkapi' }}
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($aktif['daftar']->hasPages())
                <div class="card-footer">
                    {{ $aktif['daftar']->appends(['kategori' => $terpilih])->links() }}
                </div>
            @endif
        @endif
    </div>

    @if (in_array($terpilih, ['poli', 'lokasi'], true)
        && ($lokasiTerisi['poli']->isNotEmpty() || $lokasiTerisi['lokasi']->isNotEmpty()))
        <div class="card mt-4">
            <div class="card-header">Verifikasi IHS Location</div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Jenis</th>
                            <th>Nama</th>
                            <th>Kode</th>
                            <th>IHS Location</th>
                            <th class="text-end pe-3" style="width:120px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach (['poli' => 'Poli', 'lokasi' => 'Lokasi'] as $kunci => $label)
                            @foreach ($lokasiTerisi[$kunci] as $lokasi)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td>{{ $lokasi->nama }}</td>
                                    <td>{{ $lokasi->kode }}</td>
                                    <td class="text-break">{{ $lokasi->ihs_location_id }}</td>
                                    <td class="text-end pe-3">
                                        <form method="POST"
                                            action="{{ route('satusehat-pemetaan.ihs', ['kategori' => $kunci, 'id' => $lokasi->id]) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-primary">Verifikasi</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
