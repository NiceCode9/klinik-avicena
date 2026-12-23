@extends('layouts.app')

@section('title', 'Pemeriksaan (SOAP)')
@section('page-title', 'Pemeriksaan (SOAP)')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @if (session('galat'))
        <div class="alert alert-danger">{{ session('galat') }}</div>
    @endif

    <form method="get" action="{{ route('pemeriksaan.index') }}" class="card mb-3">
        <div class="card-body">
            <div class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label" for="filter-tanggal">Tanggal</label>
                    <input type="date" id="filter-tanggal" name="tanggal" class="form-control" value="{{ $tanggal }}">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="filter-cari">Cari No. Registrasi / No. RM / Nama</label>
                    <input type="text" id="filter-cari" name="cari" class="form-control" value="{{ $cari }}" placeholder="Ketik noreg, NRM, atau nama pasien">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-primary">Tampilkan</button>
                </div>
            </div>
        </div>
    </form>

    <div class="card">
        <div class="card-header">Pemeriksaan Saya</div>
        <div class="card-body p-0">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>No. Kunjungan</th>
                        <th>Pasien</th>
                        <th>Poli</th>
                        <th>Status</th>
                        <th class="text-end pe-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($data as $kunjungan)
                        <tr>
                            <td>{{ $kunjungan->no_kunjungan }}</td>
                            <td>{{ $kunjungan->pasien?->nama_lengkap ?? '-' }}</td>
                            <td>{{ $kunjungan->pemeriksaan->first()?->poli?->nama ?? ($kunjungan->antrean->first()?->poli?->nama ?? '-') }}</td>
                            <td><span class="badge text-bg-secondary">{{ $kunjungan->status }}</span></td>
                            <td class="text-end pe-3">
                                @if ($kunjungan->waktu_mulai === null)
                                    @izin('erm.pemeriksaan', 'tambah')
                                        <form method="post" action="{{ route('pemeriksaan.mulai', $kunjungan) }}" class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-primary">Mulai</button>
                                        </form>
                                    @endizin
                                @elseif ($kunjungan->pemeriksaan->isNotEmpty())
                                    <a href="{{ route('pemeriksaan.detail', $kunjungan) }}" class="btn btn-sm btn-warning">Lanjut</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-3">
                                @if ($tanpaDokter)
                                    Akun Anda tidak tertaut ke data dokter. Hubungi administrator.
                                @else
                                    Tidak ada pemeriksaan pada tanggal ini.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $data->links() }}</div>
@endsection