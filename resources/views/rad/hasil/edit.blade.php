@extends('layouts.app')

@section('title', 'Input Hasil Radiologi')
@section('page-title', 'Input Hasil Radiologi')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif
    @if (session('galat'))
        <div class="alert alert-danger">{{ session('galat') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <form method="post" action="{{ route('radiologi-hasil.update', $permintaan) }}">
        @csrf
        <div class="table-responsive">
            <table class="table table-bordered align-top">
                <thead class="table-light">
                    <tr>
                        <th style="width:20%">Pemeriksaan</th>
                        <th>Temuan</th>
                        <th>Kesimpulan</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($permintaan->permintaanDetail as $detail)
                        <tr>
                            <td>{{ $detail->radiologi?->nama }}</td>
                            <td>
                                <textarea name="hasil[{{ $detail->id }}][temuan]" rows="4" class="form-control"
                                    @disabled($permintaan->dikunci)>{{ old('hasil.'.$detail->id.'.temuan', $detail->hasil?->temuan) }}</textarea>
                            </td>
                            <td>
                                <textarea name="hasil[{{ $detail->id }}][kesimpulan]" rows="4" class="form-control"
                                    @disabled($permintaan->dikunci)>{{ old('hasil.'.$detail->id.'.kesimpulan', $detail->hasil?->kesimpulan) }}</textarea>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @izin('rad.hasil', 'tambah')
            <button type="submit" class="btn btn-primary mb-3" @disabled($permintaan->dikunci)>Simpan Hasil</button>
        @endizin
    </form>

    <div class="card mb-3">
        <div class="card-body">
            <h6 class="card-title">Lampiran per Pemeriksaan</h6>
            <p class="text-muted small">PDF, JPG, JPEG, PNG, atau DICOM — maks 10 MB per berkas. Lampiran tidak dapat diubah setelah hasil dikunci.</p>
            @foreach ($permintaan->permintaanDetail as $detail)
                <div class="border rounded p-2 mb-2">
                    <div class="fw-semibold mb-1">{{ $detail->radiologi?->nama }}</div>
                    @forelse ($detail->lampiran as $lampiran)
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <a href="{{ route('radiologi-hasil.lampiran.download', [$permintaan, $detail, $lampiran]) }}">{{ $lampiran->nama_asli }}</a>
                            @unless ($permintaan->dikunci)
                                @izin('rad.hasil', 'tambah')
                                    <form method="post" action="{{ route('radiologi-hasil.lampiran.destroy', [$permintaan, $detail, $lampiran]) }}" class="d-inline" onsubmit="return confirm('Hapus lampiran ini?')">
                                        @csrf
                                        @method('delete')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Hapus</button>
                                    </form>
                                @endizin
                            @endunless
                        </div>
                    @empty
                        <div class="small text-muted mb-1">Belum ada lampiran.</div>
                    @endforelse
                    @unless ($permintaan->dikunci)
                        @izin('rad.hasil', 'tambah')
                            <form method="post" enctype="multipart/form-data" action="{{ route('radiologi-hasil.lampiran.store', [$permintaan, $detail]) }}" class="d-flex gap-2 mt-1">
                                @csrf
                                <input type="file" name="berkas" required accept=".pdf,.jpg,.jpeg,.png,.dcm" class="form-control form-control-sm">
                                <button type="submit" class="btn btn-sm btn-outline-primary">Unggah</button>
                            </form>
                        @endizin
                    @endunless
                </div>
            @endforeach
        </div>
    </div>

    @if (! $permintaan->dikunci)
        <form method="post" action="{{ route('radiologi-hasil.kunci', $permintaan) }}" id="form-kunci">
            @csrf
            <div class="card">
                <div class="card-body">
                    <h6 class="card-title">Kunci Hasil</h6>
                    <div class="mb-3" style="max-width:360px">
                        <label class="form-label" for="dokter_id">Dokter Radiologi (wajib) *</label>
                        <select name="dokter_id" id="dokter_id" class="form-select" required>
                            <option value="">-- pilih dokter --</option>
                            @foreach ($dokterList as $d)
                                <option value="{{ $d->id }}" @selected($permintaan->dokter_id === $d->id)>{{ $d->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                    @izin('rad.hasil', 'ubah')
                        <button type="submit" class="btn btn-danger" id="btn-kunci" @disabled($permintaan->dokter_id === null)>Kunci Hasil</button>
                    @endizin
                </div>
            </div>
        </form>
    @else
        <div class="alert alert-secondary">Hasil sudah terkunci.</div>
    @endif
@endsection

@push('scripts')
<script>
    const sel = document.getElementById('dokter_id');
    const btn = document.getElementById('btn-kunci');
    if (sel && btn) {
        const update = () => { btn.disabled = !sel.value; };
        sel.addEventListener('change', update);
        update();
    }
</script>
@endpush
