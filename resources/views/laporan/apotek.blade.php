@extends('layouts.app')

@section('title', 'Lap. Apotek')
@section('page-title', 'Lap. Apotek')

@section('content')
    @include('laporan._filter')

    @if ($hasil['ada_data'])
        @php($sumber = $hasil['sumber'])

        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Ringkasan Penjualan</span>
                <span class="d-flex gap-2">
                    <a href="{{ route('laporan-apotek.ringkasan.excel', request()->only(['dari', 'sampai'])) }}" class="btn btn-sm btn-success">Export Excel</a>
                    <a href="{{ route('laporan-apotek.ringkasan.pdf', request()->only(['dari', 'sampai'])) }}" class="btn btn-sm btn-danger">Export PDF</a>
                </span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Sumber</th>
                                <th class="text-end">Pendapatan</th>
                                <th class="text-end">HPP</th>
                                <th class="text-end">Laba Kotor</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach (['poli' => 'Poli', 'umum' => 'Umum', 'jasa' => 'Jasa & embalase', 'retur' => 'Retur'] as $kunci => $label)
                                <tr>
                                    <td>{{ $label }}</td>
                                    <td class="text-end">{{ number_format((float) $sumber[$kunci]['pendapatan'], 0, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format((float) $sumber[$kunci]['hpp'], 0, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format((float) $sumber[$kunci]['laba'], 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td>Neto</td>
                                <td class="text-end">{{ number_format((float) $hasil['neto']['pendapatan'], 0, ',', '.') }}</td>
                                <td class="text-end">{{ number_format((float) $hasil['neto']['hpp'], 0, ',', '.') }}</td>
                                <td class="text-end">{{ number_format((float) $hasil['neto']['laba'], 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
            <div class="card-footer text-muted small">
                Tagihan dibatalkan: {{ number_format((float) $hasil['dibatalkan'], 0, ',', '.') }}
                &middot;
                Tagihan farmasi belum dibayar (termasuk konsultasi): {{ number_format((float) $hasil['belum_dibayar'], 0, ',', '.') }}
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header d-flex justify-content-between align-items-center">
                <span>Penjualan per Golongan Obat</span>
                <span class="d-flex gap-2">
                    <a href="{{ route('laporan-apotek.golongan.excel', request()->only(['dari', 'sampai'])) }}" class="btn btn-sm btn-success">Export Excel</a>
                    <a href="{{ route('laporan-apotek.golongan.pdf', request()->only(['dari', 'sampai'])) }}" class="btn btn-sm btn-danger">Export PDF</a>
                </span>
            </div>
            <div class="card-body p-0">
                @if ($hasil['golongan']->isEmpty())
                    <p class="text-muted p-3 mb-0">Belum ada penjualan obat pada rentang ini.</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Golongan</th>
                                    <th class="text-end">Pendapatan</th>
                                    <th class="text-end">HPP</th>
                                    <th class="text-end">Laba Kotor</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($hasil['golongan'] as $item)
                                    <tr>
                                        <td>{{ str_replace('_', ' ', $item['golongan']) }}</td>
                                        <td class="text-end">{{ number_format((float) $item['pendapatan'], 0, ',', '.') }}</td>
                                        <td class="text-end">{{ number_format((float) $item['hpp'], 0, ',', '.') }}</td>
                                        <td class="text-end">{{ number_format((float) $item['laba'], 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    @else
        <div class="alert alert-light border">Belum ada data pada rentang ini.</div>
    @endif

    <div class="card mt-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Pembelian per Supplier</span>
            <span class="d-flex gap-2">
                <a href="{{ route('laporan-apotek.pembelian.excel', request()->only(['dari', 'sampai'])) }}" class="btn btn-sm btn-success">Export Excel</a>
                <a href="{{ route('laporan-apotek.pembelian.pdf', request()->only(['dari', 'sampai'])) }}" class="btn btn-sm btn-danger">Export PDF</a>
            </span>
        </div>
        <div class="card-body p-0">
            @if ($pembelian['baris']->isEmpty())
                <p class="text-muted p-3 mb-0">Belum ada pembelian pada rentang ini.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Supplier</th>
                                <th class="text-end">Faktur</th>
                                <th class="text-end">Total Pembelian</th>
                                <th class="text-end">Terbayar</th>
                                <th class="text-end">Kredit Retur</th>
                                <th class="text-end">Sisa Hutang</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pembelian['baris'] as $item)
                                <tr>
                                    <td>{{ $item['supplier'] }}</td>
                                    <td class="text-end">{{ $item['jumlah_faktur'] }}</td>
                                    <td class="text-end">{{ number_format((float) $item['total'], 0, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format((float) $item['terbayar'], 0, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format((float) $item['kredit'], 0, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format((float) $item['sisa'], 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td>Total</td>
                                <td class="text-end">{{ $pembelian['total']['jumlah_faktur'] }}</td>
                                <td class="text-end">{{ number_format((float) $pembelian['total']['total'], 0, ',', '.') }}</td>
                                <td class="text-end">{{ number_format((float) $pembelian['total']['terbayar'], 0, ',', '.') }}</td>
                                <td class="text-end">{{ number_format((float) $pembelian['total']['kredit'], 0, ',', '.') }}</td>
                                <td class="text-end">{{ number_format((float) $pembelian['total']['sisa'], 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
