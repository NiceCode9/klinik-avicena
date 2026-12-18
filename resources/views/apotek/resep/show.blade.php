@extends('layouts.app')

@section('title', 'Detail Resep')
@section('page-title', 'Detail Resep')

@section('content')
    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach ($errors->all() as $pesan)
                    <li>{{ $pesan }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @php
        $adaRacikan = $resep->resepItem->contains('jenis', 'racikan');
        $badge = [
            'diterbitkan' => ['warning', 'Menunggu validasi'],
            'divalidasi' => $adaRacikan ? ['info', 'Siap diracik'] : ['info', 'Siap diserahkan'],
            'diracik' => ['info', 'Diracik'],
            'diserahkan' => ['success', 'Diserahkan'],
            'batal' => ['secondary', 'Batal'],
        ][$resep->status] ?? ['secondary', $resep->status];
    @endphp

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>
                Resep <code>{{ $resep->no_resep }}</code>
                <span class="badge text-bg-{{ $badge[0] }}">{{ $badge[1] }}</span>
            </span>
            <a href="{{ route('apotek-resep.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="text-muted small">Pasien</div>
                    <div>{{ $resep->pemeriksaan?->kunjungan?->pasien?->nama_lengkap ?? '-' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Dokter</div>
                    <div>{{ $resep->dokter?->nama ?? '-' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Apoteker</div>
                    <div>{{ $resep->apoteker?->nama ?? '-' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Diterbitkan</div>
                    <div>{{ $resep->created_at->format('d-m-Y H:i') }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Divalidasi</div>
                    <div>{{ $resep->divalidasi_pada?->format('d-m-Y H:i') ?? '-' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Diserahkan</div>
                    <div>{{ $resep->diserahkan_pada?->format('d-m-Y H:i') ?? '-' }}</div>
                </div>
                @if ($resep->status === 'batal' && $resep->catatan)
                    <div class="col-md-12">
                        <div class="text-muted small">Alasan Pembatalan</div>
                        <div>{{ $resep->catatan }}</div>
                    </div>
                @endif
            </div>
        </div>
        @if (in_array($resep->status, ['diterbitkan', 'divalidasi', 'diracik'], true))
            @izin('apotek.resep', 'ubah')
                <div class="card-footer d-flex gap-2">
                    @if ($resep->status === 'diterbitkan')
                        <form method="post" action="{{ route('apotek-resep.validasi', $resep) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary">Validasi Resep</button>
                        </form>
                    @elseif ($resep->status === 'divalidasi' && $adaRacikan)
                        <form method="post" action="{{ route('apotek-resep.diracik', $resep) }}">
                            @csrf
                            <button type="submit" class="btn btn-primary">Selesai Diracik</button>
                        </form>
                    @elseif (! $adaRacikan || $resep->status === 'diracik')
                        <form method="post" action="{{ route('apotek-resep.serahkan', $resep) }}">
                            @csrf
                            <button type="submit" class="btn btn-success">Serahkan Obat</button>
                        </form>
                    @endif
                </div>
            @endizin
        @endif
        @if (in_array($resep->status, ['diterbitkan', 'divalidasi'], true))
            @izin('apotek.resep', 'ubah')
                <div class="card-footer d-flex flex-wrap gap-2 align-items-center">
                    @if ($resep->status === 'divalidasi' && ! $resep->pemeriksaan?->dikunci)
                        <form method="post" action="{{ route('apotek-resep.batalkan-validasi', $resep) }}"
                            onsubmit="return confirm('Batalkan validasi resep ini? Dokter dapat mengubahnya kembali.');">
                            @csrf
                            <button type="submit" class="btn btn-outline-warning">Batalkan Validasi</button>
                        </form>
                    @endif
                    <form method="post" action="{{ route('apotek-resep.batalkan', $resep) }}"
                        class="d-flex gap-2 align-items-center"
                        onsubmit="return confirm('Batalkan resep ini?');">
                        @csrf
                        <input type="text" name="alasan" class="form-control" style="min-width: 220px"
                            placeholder="Alasan pembatalan" maxlength="255" required>
                        <button type="submit" class="btn btn-outline-danger">Batalkan Resep</button>
                    </form>
                </div>
            @endizin
        @endif
    </div>

    <div class="card">
        <div class="card-header">Item Resep</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width:100px">Jenis</th>
                            <th>Obat / Racikan</th>
                            <th class="text-end" style="width:90px">Jumlah</th>
                            <th>Aturan Pakai</th>
                            <th class="text-end" style="width:160px">Stok</th>
                            <th class="text-end pe-3" style="width:150px">Harga Satuan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($resep->resepItem as $item)
                            @php
                                $reguler = $item->jenis === 'reguler';
                                $nama = $reguler
                                    ? ($item->obat?->nama ?? '-')
                                    : ($item->nama_racikan ?? $item->racikan?->nama ?? 'Racikan');
                                $kode = $reguler ? $item->obat?->kode : null;
                            @endphp
                            <tr>
                                <td>{{ $reguler ? 'Reguler' : 'Racikan' }}</td>
                                <td>
                                    {{ $nama }}
                                    @if ($kode)
                                        <div class="small text-muted"><code>{{ $kode }}</code></div>
                                    @endif
                                </td>
                                <td class="text-end">{{ rtrim(rtrim($item->jumlah, '0'), '.') }}</td>
                                <td>{{ $item->aturan_pakai ?: '-' }}</td>
                                <td class="text-end">
                                    @if ($reguler && in_array($resep->status, ['diterbitkan', 'divalidasi'], true))
                                        @php
                                            $tersedia = $ketersediaan[$item->obat_id] ?? '0.00';
                                            $cukup = bccomp($tersedia, $kebutuhan[$item->obat_id] ?? (string) $item->jumlah, 2) >= 0;
                                        @endphp
                                        {{ rtrim(rtrim($tersedia, '0'), '.') }}
                                        <span class="badge text-bg-{{ $cukup ? 'success' : 'danger' }}">
                                            {{ $cukup ? 'Cukup' : 'Kurang' }}
                                        </span>
                                    @else
                                        <span class="text-muted">-</span>
                                    @endif
                                </td>
                                <td class="text-end pe-3">
                                    {{ (float) $item->harga_satuan > 0 ? 'Rp '.number_format($item->harga_satuan, 0, ',', '.') : '-' }}
                                </td>
                            </tr>
                            @if (! $reguler)
                                <tr class="table-light">
                                    <td colspan="6" class="small">
                                        <div class="text-muted">Bahan racikan:</div>
                                        <ul class="mb-0 ps-3">
                                            @foreach ($item->resepRacikanBahan as $bahan)
                                                @php
                                                    $tersediaBahan = $ketersediaan[$bahan->obat_id] ?? '0.00';
                                                    $cukupBahan = bccomp($tersediaBahan, $kebutuhan[$bahan->obat_id] ?? '0.00', 2) >= 0;
                                                @endphp
                                                <li>
                                                    {{ $bahan->obat?->nama ?? '-' }} &middot;
                                                    {{ rtrim(rtrim($bahan->jumlah_bahan, '0'), '.') }} {{ $bahan->satuan?->nama ?? '' }}
                                                    <span class="badge text-bg-{{ $cukupBahan ? 'success' : 'danger' }}">
                                                        {{ $cukupBahan ? 'Cukup' : 'Kurang' }}
                                                    </span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </td>
                                </tr>
                            @endif
                            @if ($item->pengeluaranResep->isNotEmpty())
                                <tr class="table-light">
                                    <td colspan="6" class="small">
                                        <div class="text-muted">Batch terpakai:</div>
                                        <ul class="mb-0 ps-3">
                                            @foreach ($item->pengeluaranResep as $keluar)
                                                <li>
                                                    {{ $keluar->stokBatch?->nomor_bets ?? '-' }} &middot;
                                                    kedaluwarsa {{ $keluar->stokBatch?->tanggal_kedaluwarsa?->format('d-m-Y') ?? '-' }} &middot;
                                                    {{ rtrim(rtrim($keluar->jumlah, '0'), '.') }} &middot;
                                                    Rp {{ number_format($keluar->harga_jual_satuan, 0, ',', '.') }}
                                                </li>
                                            @endforeach
                                        </ul>
                                    </td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
