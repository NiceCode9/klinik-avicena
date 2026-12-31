@extends('layouts.app')

@section('title', 'Parameter Lab')
@section('page-title', 'Parameter Lab')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Daftar Parameter Lab</span>
            @izin('master.parameter_lab', 'tambah')
                <a href="{{ route('parameter-lab.create') }}" class="btn btn-sm btn-primary ms-auto">
                    <i class="bi bi-plus-lg"></i> Tambah Parameter
                </a>
            @endizin
        </div>
        <div class="card-body">
            <form method="get" class="row g-2 mb-3">
                <div class="col-md-6">
                    <input type="search" name="q" value="{{ $q }}" class="form-control"
                        placeholder="Cari nama parameter, kode LOINC, atau bidang">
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
                            <th>Parameter</th>
                            <th style="width:150px">Bidang</th>
                            <th style="width:180px">LOINC</th>
                            <th style="width:150px">Satuan / UCUM</th>
                            <th style="width:110px">Jenis</th>
                            <th style="width:110px">Panel</th>
                            <th class="text-end" style="width:180px">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $parameter)
                            <tr>
                                <td class="text-center">{{ $data->firstItem() + $loop->index }}</td>
                                <td>{{ $parameter->nama_parameter }}</td>
                                <td>{{ $parameter->bidang ?? '-' }}</td>
                                <td>
                                    @if ($parameter->kode_loinc)
                                        <code>{{ $parameter->kode_loinc }}</code>
                                        <div class="small text-muted">{{ $parameter->nama_loinc }}</div>
                                    @else
                                        <span class="text-muted">Belum</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $parameter->satuan ?? '-' }}
                                    @if ($parameter->satuan_ucum)
                                        <div class="small text-muted">UCUM: {{ $parameter->satuan_ucum }}</div>
                                    @elseif ($parameter->jenis_nilai === 'numerik')
                                        <div class="small text-muted">UCUM belum</div>
                                    @endif
                                </td>
                                <td>{{ $parameter->jenis_nilai }}</td>
                                <td>{{ $parameter->pemeriksaan_lab_count }} panel</td>
                                <td class="text-end">
                                    @izin('master.parameter_lab', 'ubah')
                                        <a href="{{ route('parameter-lab.edit', $parameter) }}"
                                            class="btn btn-sm btn-warning">Ubah</a>
                                    @endizin
                                    @izin('master.parameter_lab', 'hapus')
                                        <form method="post" action="{{ route('parameter-lab.destroy', $parameter) }}"
                                            class="d-inline" onsubmit="return confirm('Hapus parameter ini?')">
                                            @csrf
                                            @method('delete')
                                            <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                                        </form>
                                    @endizin
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-3">Belum ada data parameter lab.</td>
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
