@extends('layouts.app')

@section('title', 'Pendapatan Lab')
@section('page-title', 'Pendapatan Lab')

@section('content')
    @include('laporan._filter')

    <div class="card">
        <div class="card-header">Pendapatan per Kategori</div>
        <div class="card-body p-0">
            @if ($data->isEmpty())
                <p class="text-muted p-3 mb-0">Belum ada data pada rentang ini.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Kategori</th>
                                <th class="text-end">Jumlah Pemeriksaan</th>
                                <th class="text-end">Pendapatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data as $item)
                                <tr>
                                    <td>{{ ucfirst($item['kategori']) }}</td>
                                    <td class="text-end">{{ $item['baris'] }}</td>
                                    <td class="text-end">{{ number_format((float) $item['jumlah'], 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="2">Total</td>
                                <td class="text-end">{{ number_format((float) $total, 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header">Pendapatan Radiologi per Bidang</div>
        <div class="card-body p-0">
            @if ($dataRadiologi->isEmpty())
                <p class="text-muted p-3 mb-0">Belum ada data radiologi pada rentang ini.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Bidang</th>
                                <th class="text-end">Jumlah Pemeriksaan</th>
                                <th class="text-end">Pendapatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($dataRadiologi as $item)
                                <tr>
                                    <td>{{ $item['kategori'] }}</td>
                                    <td class="text-end">{{ $item['baris'] }}</td>
                                    <td class="text-end">{{ number_format((float) $item['jumlah'], 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="2">Total</td>
                                <td class="text-end">{{ number_format((float) $totalRadiologi, 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
