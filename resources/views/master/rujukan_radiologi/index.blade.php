@extends('layouts.app')

@section('title', 'Rujukan Radiologi')
@section('page-title', 'Rujukan Radiologi')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Daftar Rujukan Radiologi</span>
        </div>
        <div class="card-body p-0">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Pasien</th>
                        <th>Pemeriksaan Radiologi</th>
                        <th>Status Permintaan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($data as $r)
                        <tr>
                            <td>{{ $r->pemeriksaan?->kunjungan?->pasien?->nama_lengkap ?? '-' }}</td>
                            <td>
                                @foreach ($r->rujukanRadiologiDetail as $d)
                                    <span class="badge text-bg-light">{{ $d->radiologi?->nama }}</span>
                                @endforeach
                            </td>
                            <td>{{ $r->permintaan->first()?->status ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="text-center text-muted py-3">Belum ada rujukan.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <div class="mt-3">{{ $data->links() }}</div>
@endsection
