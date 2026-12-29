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
                        <th style="width:18%">Lampiran</th>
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
                            <td>
                                @forelse ($detail->lampiran as $lampiran)
                                    <div class="small">{{ $lampiran->nama_asli }}</div>
                                @empty
                                    <span class="text-muted small">Belum ada lampiran.</span>
                                @endforelse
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
                            @foreach (\App\Models\Master\Dokter::where('aktif', true)->orderBy('nama')->get() as $d)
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
