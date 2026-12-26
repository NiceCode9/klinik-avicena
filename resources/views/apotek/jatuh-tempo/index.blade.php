@extends('layouts.app')

@section('title', 'Jatuh Tempo')
@section('page-title', 'Jatuh Tempo')

@section('content')
    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($ringkasan !== null)
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted small">Lewat Tempo</div>
                        <div class="fs-5">{{ $ringkasan['lewat']['jumlah'] }} faktur</div>
                        <div>Rp {{ number_format((float) $ringkasan['lewat']['total'], 2, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted small">Hari Ini</div>
                        <div class="fs-5">{{ $ringkasan['hari_ini']['jumlah'] }} faktur</div>
                        <div>Rp {{ number_format((float) $ringkasan['hari_ini']['total'], 2, ',', '.') }}</div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card h-100">
                    <div class="card-body">
                        <div class="text-muted small">7 Hari ke Depan</div>
                        <div class="fs-5">{{ $ringkasan['tujuh_hari']['jumlah'] }} faktur</div>
                        <div>Rp {{ number_format((float) $ringkasan['tujuh_hari']['total'], 2, ',', '.') }}</div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Monitoring Tagihan Supplier</span>
            <form method="get" action="{{ route('jatuh-tempo.index') }}" class="d-flex gap-2 align-items-center">
                <label class="form-label mb-0" for="tampilan">Tampilan</label>
                <select id="tampilan" name="tampilan" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="belum" @selected($tampilan === 'belum')>Belum Lunas</option>
                    <option value="lunas" @selected($tampilan === 'lunas')>Sudah Dilunasi</option>
                </select>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Jatuh Tempo</th>
                            <th>No. Faktur</th>
                            <th>Supplier</th>
                            <th class="text-end">Sisa</th>
                            <th>Status Bayar</th>
                            <th>Pemberitahuan</th>
                            <th style="width:80px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($data as $penerimaan)
                            <tr>
                                <td>{{ $penerimaan->tanggal_jatuh_tempo?->format('d-m-Y') }}</td>
                                <td>{{ $penerimaan->no_faktur }}</td>
                                <td>{{ $penerimaan->supplier?->nama }}</td>
                                <td class="text-end">{{ number_format((float) $penerimaan->sisa_bayar, 2, ',', '.') }}</td>
                                <td>
                                    @switch($penerimaan->status_bayar)
                                        @case('sebagian')
                                            <span class="badge text-bg-warning">Sebagian</span>
                                            @break
                                        @case('lunas')
                                            <span class="badge text-bg-success">Lunas</span>
                                            @break
                                        @default
                                            <span class="badge text-bg-secondary">Belum Bayar</span>
                                    @endswitch
                                    @if ($penerimaan->lewat_jatuh_tempo)
                                        <span class="badge text-bg-danger">Lewat Jatuh Tempo</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge text-bg-{{ $penerimaan->kelas_pemberitahuan }}">{{ $penerimaan->pemberitahuan }}</span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('penerimaan.show', $penerimaan) }}" class="btn btn-sm btn-outline-secondary">Lihat</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-3">Tidak ada faktur pada tampilan ini.</td>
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
