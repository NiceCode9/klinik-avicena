@extends('layouts.app')

@section('title', 'Kartu Stok')
@section('page-title', 'Kartu Stok')

@section('content')
    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>{{ $obat->nama }}</span>
            <a href="{{ route('stok.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <div class="text-muted small">Kode</div>
                    <div><code>{{ $obat->kode }}</code></div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Satuan</div>
                    <div>{{ $obat->satuan?->nama ?? '-' }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Stok Tersedia</div>
                    <div class="fs-5">{{ rtrim(rtrim($stokTersedia, '0'), '.') }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Stok Minimum</div>
                    <div>{{ rtrim(rtrim($obat->stok_minimum, '0'), '.') }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header">Batch Stok</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>No. Bets</th>
                            <th>Kedaluwarsa</th>
                            <th class="text-end">Harga Beli</th>
                            <th class="text-end">Masuk</th>
                            <th class="text-end">Sisa</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($batch as $b)
                            @php
                                $sisa = (float) $b->jumlah_sisa;
                                $kedaluwarsa = $b->tanggal_kedaluwarsa->lt(today());
                                $dekat = ! $kedaluwarsa && $sisa > 0 && $b->tanggal_kedaluwarsa->lte(today()->addDays($batasHari));
                            @endphp
                            <tr>
                                <td>{{ $b->nomor_bets }}</td>
                                <td>{{ $b->tanggal_kedaluwarsa->format('d-m-Y') }}</td>
                                <td class="text-end">{{ number_format((float) $b->harga_beli, 0, ',', '.') }}</td>
                                <td class="text-end">{{ rtrim(rtrim($b->jumlah_masuk, '0'), '.') }}</td>
                                <td class="text-end">{{ rtrim(rtrim($b->jumlah_sisa, '0'), '.') }}</td>
                                <td>
                                    @if ($kedaluwarsa)
                                        <span class="badge text-bg-danger">Kedaluwarsa</span>
                                    @elseif ($sisa <= 0)
                                        <span class="badge text-bg-secondary">Habis</span>
                                    @elseif ($dekat)
                                        <span class="badge text-bg-warning">Mendekati kedaluwarsa</span>
                                    @else
                                        <span class="badge text-bg-success">Tersedia</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-3">Belum ada batch untuk obat ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>Kartu Stok</span>
            <form method="get" action="{{ route('stok.show', $obat) }}" class="d-flex gap-2">
                <select name="batch" class="form-select form-select-sm" style="width:auto">
                    <option value="">Semua batch</option>
                    @foreach ($batch as $b)
                        <option value="{{ $b->id }}" @selected($batchTerpilih === $b->id)>
                            {{ $b->nomor_bets }} ({{ $b->tanggal_kedaluwarsa->format('d-m-Y') }})
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-sm btn-outline-secondary">Filter</button>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Tanggal</th>
                            <th>Jenis</th>
                            <th class="text-end">Jumlah</th>
                            <th class="text-end">Saldo Setelah</th>
                            <th>Batch</th>
                            <th>Oleh</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($mutasi as $m)
                            <tr>
                                <td>{{ $m->created_at->format('d-m-Y H:i') }}</td>
                                <td>{{ ucfirst(str_replace('_', ' ', $m->jenis_mutasi)) }}</td>
                                <td class="text-end {{ (float) $m->jumlah < 0 ? 'text-danger' : 'text-success' }}">
                                    {{ rtrim(rtrim($m->jumlah, '0'), '.') }}
                                </td>
                                <td class="text-end">{{ rtrim(rtrim($m->saldo_setelah, '0'), '.') }}</td>
                                <td>
                                    @if ($m->stokBatch)
                                        {{ $m->stokBatch->nomor_bets }}
                                        <div class="small text-muted">{{ $m->stokBatch->tanggal_kedaluwarsa->format('d-m-Y') }}</div>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td>{{ $m->pembuat?->nama ?? '-' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-muted py-3">Belum ada mutasi stok.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($mutasi->hasPages())
            <div class="card-footer">{{ $mutasi->links() }}</div>
        @endif
    </div>
@endsection
