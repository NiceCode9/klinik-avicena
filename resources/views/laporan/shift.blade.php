@extends('layouts.app')

@section('title', 'Rekap Shift')
@section('page-title', 'Rekap Shift')

@section('content')
    @include('laporan._filter')

    <div class="card">
        <div class="card-header">Uang Masuk per Shift</div>
        <div class="card-body p-0">
            @if ($data->isEmpty())
                <p class="text-muted p-3 mb-0">Belum ada data pada rentang ini.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Buka</th>
                                <th>Tutup</th>
                                <th>Kasir</th>
                                <th>Metode</th>
                                <th class="text-end">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data as $item)
                                <tr>
                                    <td>{{ $item['dibuka'] }}</td>
                                    <td>{{ $item['ditutup'] ?? '-' }}</td>
                                    <td>{{ $item['kasir'] }}</td>
                                    <td>{{ $item['metode'] }}</td>
                                    <td class="text-end">{{ number_format((float) $item['jumlah'], 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot class="table-light fw-bold">
                            <tr>
                                <td colspan="4">Total</td>
                                <td class="text-end">{{ number_format((float) $data->sum('jumlah'), 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
