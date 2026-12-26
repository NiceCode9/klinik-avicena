@extends('layouts.app')

@section('title', 'Penerimaan Obat')
@section('page-title', 'Penerimaan Obat')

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
        $sisaBayar = $penerimaan->sisaBayar();
        $terbayar = bcadd((string) $penerimaan->pembayaranSupplier->where('status', 'aktif')->sum('jumlah_bayar'), '0', 2);
        $labelBayar = ['belum_bayar' => 'Belum Bayar', 'sebagian' => 'Sebagian', 'lunas' => 'Lunas'][$penerimaan->statusBayar()] ?? '-';
    @endphp

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Faktur {{ $penerimaan->no_faktur }}</span>
            <a href="{{ route('penerimaan.index') }}" class="btn btn-sm btn-outline-secondary">Kembali</a>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <div class="text-muted small">Supplier / PBF</div>
                    <div>{{ $penerimaan->supplier?->nama }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-muted small">Tanggal Faktur</div>
                    <div>{{ $penerimaan->tanggal_faktur->format('d-m-Y') }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-muted small">Tanggal Terima</div>
                    <div>{{ $penerimaan->tanggal_terima->format('d-m-Y') }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-muted small">PPN</div>
                    <div>{{ $penerimaan->ppn_persen === null ? 'Termasuk HNA' : $penerimaan->ppn_persen.'%' }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-muted small">Penerima</div>
                    <div>{{ $penerimaan->penerima?->nama ?? '-' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Catatan</div>
                    <div>{{ $penerimaan->catatan ?: '-' }}</div>
                </div>
                <div class="col-md-4">
                    <div class="text-muted small">Total</div>
                    <div class="fs-5">Rp {{ number_format((float) $penerimaan->total, 2, ',', '.') }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Tagihan Supplier</span>
            <span>
                @if ($penerimaan->status === 'batal')
                    <span class="badge text-bg-danger">Batal</span>
                @else
                    <span class="badge text-bg-{{ $penerimaan->statusBayar() === 'lunas' ? 'success' : ($penerimaan->statusBayar() === 'sebagian' ? 'warning' : 'secondary') }}">{{ $labelBayar }}</span>
                    @if ($penerimaan->jatuhTempoLewat())
                        <span class="badge text-bg-danger">Lewat Jatuh Tempo</span>
                    @endif
                @endif
            </span>
        </div>
        <div class="card-body">
            @if ($penerimaan->status === 'batal')
                <div class="alert alert-warning mb-3">
                    Faktur dibatalkan{{ $penerimaan->dibatalkan_pada ? ' pada '.$penerimaan->dibatalkan_pada->format('d-m-Y H:i') : '' }}: {{ $penerimaan->alasan_batal }}
                </div>
            @endif

            <div class="row g-3">
                <div class="col-md-2">
                    <div class="text-muted small">Jatuh Tempo</div>
                    <div>{{ $penerimaan->tanggal_jatuh_tempo?->format('d-m-Y') ?? '-' }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-muted small">Total Tagihan</div>
                    <div>Rp {{ number_format((float) $penerimaan->total, 2, ',', '.') }}</div>
                </div>
                <div class="col-md-2">
                    <div class="text-muted small">Terbayar</div>
                    <div>Rp {{ number_format((float) $terbayar, 2, ',', '.') }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Kredit Retur Supplier</div>
                    <div>Rp {{ number_format((float) $penerimaan->kreditRetur(), 2, ',', '.') }}</div>
                </div>
                <div class="col-md-3">
                    <div class="text-muted small">Sisa Tagihan</div>
                    <div class="fs-5">Rp {{ number_format((float) ($penerimaan->status === 'batal' ? '0' : $sisaBayar), 2, ',', '.') }}</div>
                </div>
            </div>

            @if ($penerimaan->status === 'aktif')
                @if (bccomp($sisaBayar, '0', 2) > 0)
                @izin('apotek.penerimaan', 'tambah')
                    <form method="post" action="{{ route('penerimaan.bayar', $penerimaan) }}" class="border-top mt-3 pt-3">
                        @csrf
                        <div class="row g-2 align-items-end">
                            <div class="col-md-2">
                                <label class="form-label" for="tanggal_bayar">Tanggal Bayar</label>
                                <input type="date" id="tanggal_bayar" name="tanggal_bayar" class="form-control form-control-sm" value="{{ old('tanggal_bayar', today()->toDateString()) }}" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="jumlah_bayar">Jumlah Bayar (Rp)</label>
                                <input type="number" step="0.01" min="0.01" max="{{ $sisaBayar }}" id="jumlah_bayar" name="jumlah_bayar" class="form-control form-control-sm" value="{{ old('jumlah_bayar') }}" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="metode_bayar_id">Metode</label>
                                <select id="metode_bayar_id" name="metode_bayar_id" class="form-select form-select-sm" required>
                                    <option value="">Pilih metode</option>
                                    @foreach ($metodeBayar as $metode)
                                        <option value="{{ $metode->id }}" @selected((string) old('metode_bayar_id') === (string) $metode->id)>{{ $metode->nama }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="no_referensi">No. Referensi</label>
                                <input type="text" id="no_referensi" name="no_referensi" maxlength="100" class="form-control form-control-sm" value="{{ old('no_referensi') }}">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="catatan_pembayaran">Catatan</label>
                                <input type="text" id="catatan_pembayaran" name="catatan" maxlength="255" class="form-control form-control-sm" value="{{ old('catatan') }}">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-sm btn-primary w-100">Catat Pembayaran</button>
                            </div>
                        </div>
                    </form>
                @endizin
                @endif

                @if ($penerimaan->pembayaranSupplier->isNotEmpty())
                    <div class="table-responsive mt-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Tanggal</th>
                                    <th class="text-end">Jumlah</th>
                                    <th>Metode</th>
                                    <th>Referensi</th>
                                    <th>Dicatat Oleh</th>
                                    <th>Status</th>
                                    <th class="text-end" style="width:280px">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($penerimaan->pembayaranSupplier->sortByDesc('tanggal_bayar') as $pembayaran)
                                    <tr>
                                        <td>{{ $pembayaran->tanggal_bayar->format('d-m-Y') }}</td>
                                        <td class="text-end">{{ number_format((float) $pembayaran->jumlah_bayar, 2, ',', '.') }}</td>
                                        <td>{{ $pembayaran->metodeBayar?->nama }}</td>
                                        <td>{{ $pembayaran->no_referensi ?? '-' }}</td>
                                        <td>{{ $pembayaran->dibayarOleh?->nama }}</td>
                                        <td>
                                            @if ($pembayaran->status === 'batal')
                                                <span class="badge text-bg-danger">Batal</span> <span class="small">{{ $pembayaran->alasan_batal }}</span>
                                            @else
                                                <span class="badge text-bg-success">Aktif</span>
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            @if ($pembayaran->status === 'aktif')
                                                @izin('apotek.penerimaan', 'ubah')
                                                    <form method="post" action="{{ route('penerimaan.pembayaran.batal', [$penerimaan, $pembayaran]) }}" class="d-flex gap-1 justify-content-end">
                                                        @csrf
                                                        <input type="text" name="alasan" maxlength="255" required placeholder="Alasan batal" class="form-control form-control-sm" style="max-width:150px">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">Batalkan</button>
                                                    </form>
                                                @endizin
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @izin('apotek.penerimaan', 'ubah')
                    <form method="post" action="{{ route('penerimaan.batal', $penerimaan) }}" class="border-top mt-3 pt-3">
                        @csrf
                        <div class="row g-2 align-items-end">
                            <div class="col-md-6">
                                <label class="form-label" for="alasan_batal">Alasan Batalkan Penerimaan</label>
                                <input type="text" id="alasan_batal" name="alasan" maxlength="255" required class="form-control form-control-sm" placeholder="Wajib diisi; hanya untuk faktur yang batchnya belum terpakai">
                            </div>
                            <div class="col-md-3">
                                <button type="submit" class="btn btn-sm btn-danger">Batalkan Penerimaan</button>
                            </div>
                        </div>
                    </form>
                @endizin
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header">Rincian Obat</div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Obat</th>
                            <th>No. Bets</th>
                            <th>Kedaluwarsa</th>
                            <th class="text-end">Jumlah</th>
                            <th class="text-end">HNA</th>
                            <th class="text-end">Diskon</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($penerimaan->penerimaanDetail as $detail)
                            <tr>
                                <td>{{ $detail->obat?->nama }}</td>
                                <td>{{ $detail->nomor_bets }}</td>
                                <td>{{ $detail->tanggal_kedaluwarsa->format('d-m-Y') }}</td>
                                <td class="text-end">{{ rtrim(rtrim($detail->jumlah, '0'), '.') }}</td>
                                <td class="text-end">{{ number_format($detail->harga_beli, 0, ',', '.') }}</td>
                                <td class="text-end">{{ bccomp((string) $detail->diskon_rupiah, '0', 2) > 0 ? number_format((float) $detail->diskon_rupiah, 2, ',', '.') : '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
