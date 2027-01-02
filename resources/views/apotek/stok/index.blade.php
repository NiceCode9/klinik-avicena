@extends('layouts.app')

@section('title', 'Stok Obat')
@section('page-title', 'Stok Obat')

@section('content')
    @if ($peringatan)
        <div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>
                Peringatan stok saat ini:
                <strong>{{ $peringatan['menipis'] }}</strong> obat menipis,
                <strong>{{ $peringatan['kedaluwarsa'] }}</strong> batch mendekati kedaluwarsa.
            </span>
            <span class="d-flex gap-2">
                <a href="{{ route('stok.index', ['filter' => 'menipis']) }}" class="btn btn-sm btn-outline-dark">Lihat menipis</a>
                <a href="{{ route('stok.index', ['filter' => 'kedaluwarsa']) }}" class="btn btn-sm btn-outline-dark">Lihat kedaluwarsa</a>
            </span>
        </div>
    @endif

    <div class="card">
        <div class="card-header">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>Daftar Stok Obat</span>
                @izin('apotek.stok', 'tambah')
                    <a href="{{ route('stok.impor') }}" class="btn btn-sm btn-primary">
                        <i class="bi bi-upload"></i> Impor Stok Awal
                    </a>
                @endizin
                <form method="get" action="{{ route('stok.index') }}" class="d-flex gap-2">
                    <input type="text" name="cari" value="{{ $cari }}" class="form-control form-control-sm"
                        placeholder="Cari nama obat" style="width:220px">
                    @if ($filter !== '')
                        <input type="hidden" name="filter" value="{{ $filter }}">
                    @endif
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Cari</button>
                </form>
            </div>
            <div class="d-flex flex-wrap gap-2 mt-2">
                <a href="{{ route('stok.index', array_filter(['cari' => $cari])) }}"
                    class="btn btn-sm {{ $filter === '' ? 'btn-primary' : 'btn-outline-secondary' }}">Semua</a>
                <a href="{{ route('stok.index', array_filter(['cari' => $cari, 'filter' => 'menipis'])) }}"
                    class="btn btn-sm {{ $filter === 'menipis' ? 'btn-primary' : 'btn-outline-secondary' }}">Stok Menipis</a>
                <a href="{{ route('stok.index', array_filter(['cari' => $cari, 'filter' => 'kedaluwarsa'])) }}"
                    class="btn btn-sm {{ $filter === 'kedaluwarsa' ? 'btn-primary' : 'btn-outline-secondary' }}">Mendekati
                    Kedaluwarsa (&le; {{ $batasHari }} hari)</a>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width:60px">No</th>
                            <th>Obat</th>
                            <th style="width:100px">Satuan</th>
                            <th class="text-end" style="width:120px">Stok Tersedia</th>
                            <th class="text-end" style="width:110px">Minimum</th>
                            <th style="width:150px">Kedaluwarsa Terdekat</th>
                            <th style="width:180px">Status</th>
                            <th class="text-end pe-3" style="width:90px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $obat)
                            @php
                                $stokTersedia = (float) $obat->stok_tersedia;
                                $menipis = $stokTersedia < (float) $obat->stok_minimum;
                                $kedaluwarsaDekat = $obat->kedaluwarsa_terdekat !== null
                                    && \Illuminate\Support\Carbon::parse($obat->kedaluwarsa_terdekat)->lte(today()->addDays($batasHari));
                            @endphp
                            <tr>
                                <td class="text-center">{{ $data->firstItem() + $loop->index }}</td>
                                <td>
                                    {{ $obat->nama }}
                                    <div class="small text-muted"><code>{{ $obat->kode }}</code></div>
                                </td>
                                <td>{{ $obat->satuan?->nama ?? '-' }}</td>
                                <td class="text-end">{{ rtrim(rtrim($obat->stok_tersedia, '0'), '.') }}</td>
                                <td class="text-end">{{ rtrim(rtrim($obat->stok_minimum, '0'), '.') }}</td>
                                <td>
                                    @if ($obat->kedaluwarsa_terdekat)
                                        {{ \Illuminate\Support\Carbon::parse($obat->kedaluwarsa_terdekat)->format('d-m-Y') }}
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($stokTersedia <= 0)
                                        <span class="badge text-bg-danger">Habis</span>
                                    @elseif ($menipis)
                                        <span class="badge text-bg-warning">Menipis</span>
                                    @endif
                                    @if ($kedaluwarsaDekat)
                                        <span class="badge text-bg-warning">Kedaluwarsa dekat</span>
                                    @endif
                                    @if ($stokTersedia > 0 && ! $menipis && ! $kedaluwarsaDekat)
                                        <span class="badge text-bg-success">Aman</span>
                                    @endif
                                </td>
                                <td class="text-end pe-3">
                                    <a href="{{ route('stok.show', $obat) }}" class="btn btn-sm btn-outline-secondary">Detail</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-3">Tidak ada obat yang cocok dengan filter.</td>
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
@endsection
