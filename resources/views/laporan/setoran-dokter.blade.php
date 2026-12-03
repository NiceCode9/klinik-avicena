@extends('layouts.app')

@section('title', 'Setoran Dokter')
@section('page-title', 'Setoran Dokter')

@section('content')
    @include('laporan._filter')

    <div class="card">
        <div class="card-header">Setoran Dokter per Shift</div>
        <div class="card-body p-0">
            @if ($data->isEmpty())
                <p class="text-muted p-3 mb-0">Belum ada data pada rentang ini.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Shift</th>
                                <th>Kasir</th>
                                <th>Dokter</th>
                                <th class="text-end">Jumlah</th>
                                <th class="text-end">Tunai</th>
                                <th class="text-end">Transfer</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($data as $item)
                                <tr>
                                    <td>{{ $item['dibuka'] }}</td>
                                    <td>{{ $item['kasir'] }}</td>
                                    <td>{{ $item['nama'] }}</td>
                                    <td class="text-end">{{ number_format((float) $item['jumlah'], 0, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format((float) $item['tunai'], 0, ',', '.') }}</td>
                                    <td class="text-end">{{ number_format((float) $item['transfer'], 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
