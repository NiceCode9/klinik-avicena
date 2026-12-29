@extends('layouts.app')

@section('title', 'Pendaftaran Radiologi Mandiri Baru')
@section('page-title', 'Pendaftaran Radiologi Mandiri Baru')

@section('content')
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $e)
                    <li>{{ $e }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-body">
            @if (! empty($nikError))
                <div class="alert alert-danger">{{ $nikError }}</div>
            @endif
            <form method="get" action="{{ route('radiologi-mandiri.create') }}" class="row g-2">
                <div class="col-md-6">
                    <label for="nik" class="form-label">Cari Pasien (NIK)</label>
                    <input type="text" id="nik" name="nik" maxlength="16" inputmode="numeric"
                        class="form-control" value="{{ $nik }}" placeholder="16 digit NIK">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button type="submit" class="btn btn-primary w-100">Cari</button>
                </div>
            </form>
        </div>
    </div>

    @if ($nik !== '')
        @if ($pasien)
            <div class="alert alert-success">
                Pasien ditemukan: <strong>{{ $pasien->nama_lengkap }}</strong>
                ({{ $pasien->no_rekam_medis }}).
            </div>
            <form method="post" action="{{ route('radiologi-mandiri.store') }}">
                @csrf
                <input type="hidden" name="pasien_id" value="{{ $pasien->id }}">
                @include('pendaftaran.radiologi-mandiri._form')
            </form>
        @elseif ($tidakDitemukan)
            <div class="alert alert-warning">
                Pasien dengan NIK tersebut belum terdaftar. Isi data pasien baru berikut.
            </div>
            <form method="post" action="{{ route('radiologi-mandiri.store') }}">
                @csrf
                <input type="hidden" name="nik" value="{{ $nik }}">
                <div class="card mb-3">
                    <div class="card-header">Data Pasien Baru</div>
                    <div class="card-body">
                        <div class="row g-2">
                            <div class="col-md-8">
                                <label class="form-label">Nama Lengkap *</label>
                                <input type="text" name="nama_lengkap" value="{{ old('nama_lengkap') }}" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Tanggal Lahir *</label>
                                <input type="date" name="tanggal_lahir" value="{{ old('tanggal_lahir') }}" class="form-control">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Jenis Kelamin *</label>
                                <select name="jenis_kelamin" class="form-select">
                                    <option value="L" @selected(old('jenis_kelamin') === 'L')>L</option>
                                    <option value="P" @selected(old('jenis_kelamin') === 'P')>P</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label">Gol. Darah</label>
                                <select name="golongan_darah" class="form-select">
                                    @foreach (['-', 'A', 'B', 'AB', 'O'] as $g)
                                        <option value="{{ $g }}" @selected(old('golongan_darah', '-') === $g)>{{ $g }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">No. Telepon</label>
                                <input type="text" name="no_telepon" value="{{ old('no_telepon') }}" class="form-control">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Tempat Lahir</label>
                                <input type="text" name="tempat_lahir" value="{{ old('tempat_lahir') }}" class="form-control">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label">Nama Wali</label>
                                <input type="text" name="nama_wali" value="{{ old('nama_wali') }}" class="form-control">
                            </div>
                            <div class="col-md-12">
                                <label class="form-label">Alamat</label>
                                <textarea name="alamat" class="form-control" rows="2">{{ old('alamat') }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>
                @include('pendaftaran.radiologi-mandiri._form')
            </form>
        @endif
    @endif
@endsection

@push('scripts')
<script>
    (function () {
        const sel = document.getElementById('dokter_id');
        if (!sel) return;

        fetch('{{ route('radiologi-mandiri.dokter') }}')
            .then(r => r.json())
            .then(list => {
                list.forEach(d => {
                    const opt = document.createElement('option');
                    opt.value = d.id;
                    opt.textContent = d.nama;
                    sel.appendChild(opt);
                });
            });
    })();
</script>
@endpush
