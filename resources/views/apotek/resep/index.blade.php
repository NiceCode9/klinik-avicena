@extends('layouts.app')

@section('title', 'Validasi & Racik Resep')
@section('page-title', 'Validasi & Racik Resep')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="card">
        <div class="card-header">
            <form method="get" action="{{ route('apotek-resep.index') }}" class="d-flex flex-wrap align-items-end gap-2">
                <div>
                    <label for="cari" class="form-label mb-1">Cari</label>
                    <input type="text" id="cari" name="cari" value="{{ $cari }}" class="form-control form-control-sm"
                        placeholder="No. resep atau nama pasien" style="width:240px">
                </div>
                <div>
                    <label for="status" class="form-label mb-1">Status</label>
                    <select id="status" name="status" class="form-select form-select-sm" style="width:180px">
                        @foreach ([
                            'menunggu' => 'Menunggu',
                            'diterbitkan' => 'Diterbitkan',
                            'divalidasi' => 'Divalidasi',
                            'diracik' => 'Diracik',
                            'diserahkan' => 'Diserahkan',
                            'batal' => 'Batal',
                            'semua' => 'Semua',
                        ] as $nilai => $label)
                            <option value="{{ $nilai }}" @selected($status === $nilai)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <button type="submit" class="btn btn-sm btn-outline-secondary">Terapkan</button>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width:60px">No</th>
                            <th>No. Resep</th>
                            <th style="width:140px">Tanggal</th>
                            <th>Pasien</th>
                            <th>Dokter</th>
                            <th class="text-center" style="width:70px">Item</th>
                            <th style="width:160px">Status</th>
                            <th class="text-end pe-3" style="width:90px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $resep)
                            @php
                                $badge = [
                                    'diterbitkan' => ['warning', 'Menunggu validasi'],
                                    'divalidasi' => ['info', 'Siap diserahkan'],
                                    'diracik' => ['info', 'Diracik'],
                                    'diserahkan' => ['success', 'Diserahkan'],
                                    'batal' => ['secondary', 'Batal'],
                                ][$resep->status] ?? ['secondary', $resep->status];
                            @endphp
                            <tr>
                                <td class="text-center">{{ $data->firstItem() + $loop->index }}</td>
                                <td><code>{{ $resep->no_resep }}</code></td>
                                <td>{{ $resep->created_at->format('d-m-Y H:i') }}</td>
                                <td>{{ $resep->pemeriksaan?->kunjungan?->pasien?->nama_lengkap ?? '-' }}</td>
                                <td>{{ $resep->dokter?->nama ?? '-' }}</td>
                                <td class="text-center">{{ $resep->resepItem->count() }}</td>
                                <td><span class="badge text-bg-{{ $badge[0] }}">{{ $badge[1] }}</span></td>
                                <td class="text-end pe-3">
                                    <a href="{{ route('apotek-resep.show', $resep) }}" class="btn btn-sm btn-outline-secondary">Detail</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-3">
                                    {{ $status === 'menunggu' ? 'Tidak ada resep yang menunggu diproses.' : 'Tidak ada resep dengan filter ini.' }}
                                </td>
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
