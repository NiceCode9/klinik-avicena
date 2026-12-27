@extends('layouts.app')

@section('title', 'Kartu Stock')
@section('page-title', 'Kartu Stock')

@section('content')
    <style>
        @media print {
            .app-header, .app-sidebar, .app-footer, .app-content-header, .no-print {
                display: none !important;
            }

            .card {
                border: 0 !important;
            }

            .table-responsive {
                overflow: visible !important;
            }
        }
    </style>

    @php
        $fmt = fn ($nilai) => rtrim(rtrim(number_format((float) $nilai, 3, ',', '.'), '0'), ',') ?: '0';
        $labelMutasi = [
            'penerimaan' => 'Obat Masuk',
            'resep' => 'Pengeluaran Resep',
            'racikan' => 'Pengeluaran Racikan',
            'penjualan_umum' => 'Penjualan Umum',
            'retur_supplier' => 'Retur Supplier',
            'retur_pasien' => 'Retur Pasien',
            'opname_plus' => 'Opname Tambah',
            'opname_minus' => 'Opname Kurang',
            'batal_penerimaan' => 'Pembatalan Penerimaan',
        ];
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

    <div class="card mb-3 no-print">
        <div class="card-header">Pilih Obat dan Periode</div>
        <div class="card-body">
            <form method="get" action="{{ route('kartu-stok.index') }}">
                <div class="row g-2 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label" for="obat_id">Obat</label>
                        <select id="obat_id" name="obat_id" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">Pilih obat</option>
                            @foreach ($daftarObat as $item)
                                <option value="{{ $item->id }}" @selected($obat?->id === $item->id)>{{ $item->nama }}@if ($item->satuan) ({{ $item->satuan->nama }}) @endif</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="dari">Dari</label>
                        <input type="date" id="dari" name="dari" class="form-control form-control-sm" value="{{ $dari }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="sampai">Sampai</label>
                        <input type="date" id="sampai" name="sampai" class="form-control form-control-sm" value="{{ $sampai }}">
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-sm btn-primary">Tampilkan</button>
                        @if ($obat)
                            <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()">Print</button>
                        @endif
                    </div>
                </div>
            </form>
        </div>
    </div>

    @if ($obat === null)
        <div class="alert alert-info">Pilih obat untuk melihat kartu stoknya.</div>
    @else
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Kartu Stock {{ $obat->nama }}@if ($obat->satuan) ({{ $obat->satuan->nama }}) @endif</span>
                <span class="text-muted small">Periode {{ \Illuminate\Support\Carbon::parse($dari)->format('d-m-Y') }} s/d {{ \Illuminate\Support\Carbon::parse($sampai)->format('d-m-Y') }}</span>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <span class="text-muted small">Saldo Awal Periode</span>
                    <div class="fs-5">{{ $fmt($kartu['saldo_awal']) }}</div>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Tanggal</th>
                                <th>Batch</th>
                                <th>Mutasi</th>
                                <th>Keterangan</th>
                                <th>Petugas</th>
                                <th class="text-end">Masuk</th>
                                <th class="text-end">Keluar</th>
                                <th class="text-end">Saldo</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($kartu['mutasi'] as $mutasi)
                                <tr>
                                    <td>{{ $mutasi->created_at->format('d-m-Y H:i') }}</td>
                                    <td>
                                        {{ $mutasi->stokBatch?->nomor_bets ?? '-' }}
                                        @if ($mutasi->stokBatch?->tanggal_kedaluwarsa)
                                            <div class="text-muted small">ED {{ $mutasi->stokBatch->tanggal_kedaluwarsa->format('d-m-Y') }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $labelMutasi[$mutasi->jenis_mutasi] ?? $mutasi->jenis_mutasi }}</td>
                                    <td>{{ $mutasi->keterangan }}</td>
                                    <td>{{ $mutasi->pembuat?->nama ?? '-' }}</td>
                                    <td class="text-end">{{ bccomp((string) $mutasi->jumlah, '0', 3) > 0 ? $fmt($mutasi->jumlah) : '' }}</td>
                                    <td class="text-end">{{ bccomp((string) $mutasi->jumlah, '0', 3) < 0 ? $fmt(bcsub('0', (string) $mutasi->jumlah, 3)) : '' }}</td>
                                    <td class="text-end fw-semibold">{{ $fmt($mutasi->saldo_berjalan) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-3">Tidak ada mutasi pada periode ini.</td>
                                </tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr class="fw-semibold">
                                <td colspan="4" class="text-end">Total periode</td>
                                <td class="text-end">{{ $fmt($kartu['total_masuk']) }}</td>
                                <td class="text-end">{{ $fmt($kartu['total_keluar']) }}</td>
                                <td class="text-end">{{ $fmt($kartu['saldo_akhir']) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    @endif
@endsection
