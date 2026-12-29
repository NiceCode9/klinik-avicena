@extends('layouts.app')

@section('title', 'Radiologi')
@section('page-title', 'Radiologi')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Daftar Pemeriksaan Radiologi</span>
            @izin('master.radiologi', 'tambah')
                <a href="{{ route('radiologi.create') }}" class="btn btn-sm btn-primary ms-auto">
                    <i class="bi bi-plus-lg"></i> Tambah Radiologi
                </a>
            @endizin
        </div>
        <div class="card-body">
            <form method="get" class="row g-2 mb-3">
                <div class="col-md-6">
                    <input type="search" name="q" value="{{ $q }}" class="form-control"
                        placeholder="Cari nama, kode, atau bidang">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-outline-secondary">Cari</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width:60px">No</th>
                            <th style="width:120px">Kode</th>
                            <th>Pemeriksaan</th>
                            <th style="width:150px">Bidang</th>
                            <th style="width:150px">Harga Umum</th>
                            <th style="width:100px">Aktif</th>
                            <th class="text-end" style="width:180px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $item)
                            <tr>
                                <td class="text-center">{{ $data->firstItem() + $loop->index }}</td>
                                <td><code>{{ $item->kode }}</code></td>
                                <td>{{ $item->nama }}</td>
                                <td>{{ $item->bidang ?? '-' }}</td>
                                <td>Rp {{ number_format((float) $item->harga_umum, 0, ',', '.') }}</td>
                                <td>{{ $item->aktif ? 'Ya' : 'Tidak' }}</td>
                                <td class="text-end">
                                    @izin('master.radiologi', 'ubah')
                                        <a href="{{ route('radiologi.edit', $item) }}"
                                            class="btn btn-sm btn-warning">Ubah</a>
                                    @endizin
                                    @izin('master.radiologi', 'hapus')
                                        <form method="post" action="{{ route('radiologi.destroy', $item) }}"
                                            class="d-inline" onsubmit="return confirm('Hapus pemeriksaan radiologi ini?')">
                                            @csrf
                                            @method('delete')
                                            <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                        </form>
                                    @endizin
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-3">Belum ada data radiologi.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-3">
                {{ $data->links() }}
            </div>
        </div>
    </div>
@endsection
