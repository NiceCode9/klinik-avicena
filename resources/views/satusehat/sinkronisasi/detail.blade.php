@extends('layouts.app')

@section('title', 'Detail Sinkronisasi SATUSEHAT')
@section('page-title', 'Detail Sinkronisasi SATUSEHAT')

@section('content')
    @php
        $json = fn ($data) => $data === null
            ? null
            : json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    @endphp

    <div class="alert alert-warning">
        <i class="bi bi-shield-lock"></i>
        Payload dan respons dapat memuat data pribadi. Halaman ini hanya untuk diagnosis dan tidak boleh disalin ke log.
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3">
        <a href="{{ route('satusehat.index') }}" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> Kembali
        </a>

        @if ($baris->status !== 'berhasil')
            <form method="POST" action="{{ route('satusehat.resync', $baris) }}">
                @csrf
                <button type="submit" class="btn btn-primary">Re-sync</button>
            </form>
        @endif
    </div>

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="card">
        <div class="card-header">Ringkasan</div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <tbody>
                    <tr>
                        <th style="width:220px">ID</th>
                        <td>{{ $baris->id }}</td>
                    </tr>
                    <tr>
                        <th>Resource / aksi</th>
                        <td>{{ $baris->jenis_resource }} <span class="badge text-bg-secondary">{{ $baris->aksi }}</span></td>
                    </tr>
                    <tr>
                        <th>Referensi</th>
                        <td>
                            {{ $baris->referensi_tabel }}#{{ $baris->referensi_id }}
                            @if ($baris->sub_kunci !== '')
                                <span class="text-muted">/ {{ $baris->sub_kunci }}</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th>Status</th>
                        <td>
                            @if ($baris->status === 'gagal')
                                <span class="badge text-bg-danger">gagal</span>
                            @elseif ($baris->status === 'berhasil')
                                <span class="badge text-bg-success">berhasil</span>
                            @else
                                <span class="badge text-bg-warning">menunggu</span>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <th>IHS ID</th>
                        <td>{{ $baris->ihs_id ?: '-' }}</td>
                    </tr>
                    <tr>
                        <th>Percobaan</th>
                        <td>{{ $baris->jumlah_percobaan }}</td>
                    </tr>
                    <tr>
                        <th>Dibuat / terkirim</th>
                        <td>
                            {{ $baris->created_at?->format('d/m/Y H:i:s') }}
                            <span class="text-muted">/</span>
                            {{ $baris->terkirim_pada?->format('d/m/Y H:i:s') ?? '-' }}
                        </td>
                    </tr>
                    <tr>
                        <th>Pesan galat</th>
                        <td class="{{ $baris->pesan_galat ? 'text-danger' : 'text-muted' }}">
                            {{ $baris->pesan_galat ?: '-' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-header">Payload Terakhir</div>
        <div class="card-body">
            @if ($json($baris->payload))
                <pre class="small bg-body-tertiary border rounded p-3 mb-0" style="max-height: 480px; overflow: auto;">{{ $json($baris->payload) }}</pre>
            @else
                <p class="text-muted mb-0">Payload belum dibuat.</p>
            @endif
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-header">Respons SATUSEHAT</div>
        <div class="card-body">
            @if ($json($baris->respons))
                <pre class="small bg-body-tertiary border rounded p-3 mb-0" style="max-height: 480px; overflow: auto;">{{ $json($baris->respons) }}</pre>
            @else
                <p class="text-muted mb-0">Belum ada respons.</p>
            @endif
        </div>
    </div>
@endsection
