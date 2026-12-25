@extends('layouts.app')

@section('title', $judul)
@section('page-title', $judul)

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    @if ($errors->has('shift'))
        <div class="alert alert-danger">{{ $errors->first('shift') }}</div>
    @endif

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header">Shift Kasir</div>
                <div class="card-body">
                    @if ($shift)
                        <p class="mb-1">Status: <span class="badge bg-success">Terbuka</span></p>
                        <p class="text-muted small mb-3">Dibuka {{ $shift->dibuka_pada?->format('d-m-Y H:i') }}</p>
                        @izin($kodeMenu, 'ubah')
                            <form method="post" action="{{ route($prefix.'.tutup-shift') }}">
                                @csrf
                                <button type="submit" class="btn btn-outline-danger btn-sm"
                                    onclick="return confirm('Tutup shift sekarang?')">Tutup Shift</button>
                            </form>
                        @endizin
                    @else
                        <p class="text-muted">Belum ada shift terbuka. Buka shift untuk menerima pembayaran.</p>
                        @izin($kodeMenu, 'tambah')
                            <form method="post" action="{{ route($prefix.'.buka-shift') }}">
                                @csrf
                                <button type="submit" class="btn btn-primary btn-sm">Buka Shift</button>
                            </form>
                        @endizin
                    @endif
                </div>
            </div>

            @if ($tampilkanSetoran)
                <div class="card mt-3">
                    <div class="card-header">Ringkasan Setoran Dokter</div>
                    <div class="card-body p-0">
                        @if ($rekap->isEmpty())
                            <p class="text-muted p-3 mb-0">Belum ada konsultasi lunas pada shift ini.</p>
                        @else
                            <div class="table-responsive">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Dokter</th>
                                            <th class="text-end">Jumlah</th>
                                            <th class="text-end">Tunai</th>
                                            <th class="text-end">Transfer</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($rekap as $baris)
                                            <tr>
                                                <td>{{ $baris['nama'] }}</td>
                                                <td class="text-end">{{ number_format((float) $baris['jumlah'], 0, ',', '.') }}</td>
                                                <td class="text-end">{{ number_format((float) $baris['tunai'], 0, ',', '.') }}</td>
                                                <td class="text-end">{{ number_format((float) $baris['transfer'], 0, ',', '.') }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-8">
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <span>Tagihan Belum Dibayar</span>
                    @if (! empty($tampilkanPenjualanUmum))
                        @izin('apotek.penjualan', 'tambah')
                            <button type="button" class="btn btn-sm btn-primary ms-auto"
                                data-bs-toggle="modal" data-bs-target="#modal-penjualan">
                                <i class="bi bi-plus-lg"></i> Penjualan Umum
                            </button>
                        @endizin
                    @endif
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>No. Tagihan</th>
                                    <th>Tanggal</th>
                                    <th>Pasien / Pembeli</th>
                                    <th class="text-end">Total</th>
                                    <th style="width:160px"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($data as $tagihan)
                                    @php
                                        $nama = $tagihan->kunjungan?->pasien?->nama_lengkap
                                            ?? $tagihan->penjualanUmum?->pasien?->nama_lengkap
                                            ?? $tagihan->penjualanUmum?->nama_pembeli
                                            ?? '-';
                                    @endphp
                                    <tr>
                                        <td>{{ $tagihan->no_tagihan }}</td>
                                        <td>{{ $tagihan->created_at->format('d-m-Y H:i') }}</td>
                                        <td>{{ $nama }}</td>
                                        <td class="text-end">{{ number_format((float) $tagihan->total, 0, ',', '.') }}</td>
                                        <td class="text-end">
                                            @izin($kodeMenu, 'tambah')
                                                <a href="{{ route($prefix.'.bayar.form', $tagihan) }}"
                                                    class="btn btn-sm btn-primary">Bayar</a>
                                            @endizin
                                            @izin($kodeMenu, 'hapus')
                                                <a href="{{ route($prefix.'.batalkan.form', $tagihan) }}"
                                                    class="btn btn-sm btn-outline-danger">Batalkan</a>
                                            @endizin
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-3">Tidak ada tagihan menunggu pembayaran.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if ($data->hasPages())
                    <div class="card-footer">{{ $data->links() }}</div>
                @endif
            </div>
        </div>
    </div>

    @if (! empty($tampilkanPenjualanUmum))
        @include('kasir._modal-penjualan')
    @endif
@endsection
