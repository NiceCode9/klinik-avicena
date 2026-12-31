@extends('layouts.soap')

@section('title', 'Pemeriksaan ERM')
@section('page-title', 'Pemeriksaan ERM')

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

    @if (session('sukses'))
        <div class="alert alert-success">{{ session('sukses') }}</div>
    @endif

    @php
        $umurKunjungan = '-';
        if ($pasien?->tanggal_lahir && $kunjungan?->tanggal_kunjungan) {
            $selisih = $pasien->tanggal_lahir->diff($kunjungan->tanggal_kunjungan);
            $umurKunjungan = $selisih->y >= 1
                ? $selisih->y.' tahun'
                : ($selisih->y * 12 + $selisih->m).' bulan';
        }
    @endphp

    <div class="card mb-3">
        <div class="card-body p-0">
            <table class="table table-bordered mb-0">
                <tr>
                    <td class="align-middle" style="width: 55%">
                        <div class="d-flex align-items-center gap-3">
                            <div data-logo-placeholder class="border d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width: 96px; height: 96px">
                                <span class="text-muted small">Logo</span>
                            </div>
                            <span class="fs-4 fw-bold">{{ config('app.name', 'SIM Klinik Avicena') }}</span>
                        </div>
                    </td>
                    <td class="align-middle">
                        <div>No Rekam Medis&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $pasien?->no_rekam_medis ?? '-' }}</div>
                        <div>Nama&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $pasien?->nama_lengkap ?? '-' }}</div>
                        <div>Tgl Lahir / Umur&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $pasien?->tanggal_lahir?->format('d-m-Y') ?? '-' }} / {{ $umurKunjungan }}</div>
                    </td>
                </tr>
                <tr>
                    <td colspan="2" class="text-center fs-5 fw-bold">{{ strtoupper($pemeriksaan->poli?->nama ?? '-') }}</td>
                </tr>
            </table>
        </div>
    </div>

    <div class="d-flex gap-2 mb-3">
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-riwayat-lab">Riwayat Lab</button>
        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-riwayat-radiologi">Riwayat Radiologi</button>
    </div>

    <form method="post" action="{{ route('pemeriksaan.update', $pemeriksaan) }}">
        @csrf
        @method('put')
        <input type="hidden" name="aksi" id="aksi" value="draf">

        <div class="table-responsive">
            <table class="table table-bordered align-top mb-3">
                <colgroup>
                    <col style="width: 12%">
                    <col style="width: 27%">
                    <col style="width: 20%">
                    <col style="width: 29%">
                    <col style="width: 12%">
                </colgroup>
                <thead class="table-light text-center">
                    <tr>
                        <th>TGL / JAM</th>
                        <th>SUBYEKTIF DAN OBYEKTIF</th>
                        <th>ASESMEN</th>
                        <th>PLANNING</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>{{ $kunjungan?->waktu_mulai?->format('d-m-Y H:i') ?? $pemeriksaan->created_at?->format('d-m-Y H:i') }}</td>
                        <td>
                            <div class="mb-3">
                                <label class="form-label">Subjektif</label>
                                <textarea name="subjektif" class="form-control" rows="3" {{ $bolehUbah ? '' : 'readonly' }}>{{ old('subjektif', $pemeriksaan->subjektif) }}</textarea>
                            </div>

                            @php
                                $ttv = $kunjungan?->ttv;
                                $ttvBaris = [
                                    'frekuensi_napas' => ['RR', '1', 'x/menit'],
                                    'nadi' => ['Nadi', '1', 'x/menit'],
                                    'suhu' => ['Suhu', '0.1', '°C'],
                                    'gula_darah' => ['Gula Darah', '0.1', 'mg/dL'],
                                    'saturasi_oksigen' => ['SpO2', '1', '%'],
                                ];
                            @endphp
                            <div class="row align-items-center mb-2">
                                <label class="col-4 col-form-label">BB</label>
                                <div class="col-8">
                                    <div class="input-group input-group-sm">
                                        <input type="number" step="0.1" name="ttv[berat_badan]" class="form-control"
                                            value="{{ old('ttv.berat_badan', $ttv?->berat_badan) }}" {{ $bolehUbah ? '' : 'readonly' }}>
                                        <span class="input-group-text">kg</span>
                                    </div>
                                </div>
                            </div>
                            <div class="row align-items-center mb-2">
                                <label class="col-4 col-form-label">TB</label>
                                <div class="col-8">
                                    <div class="input-group input-group-sm">
                                        <input type="number" step="0.1" name="ttv[tinggi_badan]" class="form-control"
                                            value="{{ old('ttv.tinggi_badan', $ttv?->tinggi_badan) }}" {{ $bolehUbah ? '' : 'readonly' }}>
                                        <span class="input-group-text">cm</span>
                                    </div>
                                </div>
                            </div>
                            <div class="row align-items-center mb-2">
                                <label class="col-4 col-form-label">TD</label>
                                <div class="col-8">
                                    <div class="input-group input-group-sm">
                                        <input type="number" step="1" name="ttv[tekanan_darah_sistolik]" class="form-control"
                                            value="{{ old('ttv.tekanan_darah_sistolik', $ttv?->tekanan_darah_sistolik) }}" {{ $bolehUbah ? '' : 'readonly' }}>
                                        <span class="input-group-text">/</span>
                                        <input type="number" step="1" name="ttv[tekanan_darah_diastolik]" class="form-control"
                                            value="{{ old('ttv.tekanan_darah_diastolik', $ttv?->tekanan_darah_diastolik) }}" {{ $bolehUbah ? '' : 'readonly' }}>
                                        <span class="input-group-text">mmHg</span>
                                    </div>
                                </div>
                            </div>
                            @foreach ($ttvBaris as $nama => [$label, $langkah, $satuan])
                                <div class="row align-items-center mb-2">
                                    <label class="col-4 col-form-label">{{ $label }}</label>
                                    <div class="col-8">
                                        <div class="input-group input-group-sm">
                                            <input type="number" step="{{ $langkah }}" name="ttv[{{ $nama }}]" class="form-control"
                                                value="{{ old("ttv.$nama", $ttv?->{$nama}) }}" {{ $bolehUbah ? '' : 'readonly' }}>
                                            <span class="input-group-text">{{ $satuan }}</span>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                            <div class="row align-items-center mb-3">
                                <label class="col-4 col-form-label">Skala Nyeri</label>
                                <div class="col-8">
                                    <input type="number" step="1" min="0" max="10" name="ttv[skala_nyeri]" class="form-control form-control-sm"
                                        value="{{ old('ttv.skala_nyeri', $ttv?->skala_nyeri) }}" {{ $bolehUbah ? '' : 'readonly' }}>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Riwayat Kesehatan</label>
                                <textarea name="riwayat_kesehatan" class="form-control" rows="3" {{ $bolehUbah ? '' : 'readonly' }}>{{ old('riwayat_kesehatan', $pemeriksaan->riwayat_kesehatan) }}</textarea>
                            </div>

                            <div class="mb-0">
                                <label class="form-label">Pemeriksaan Fisik</label>
                                <textarea name="objektif" class="form-control" rows="3" {{ $bolehUbah ? '' : 'readonly' }}>{{ old('objektif', $pemeriksaan->objektif) }}</textarea>
                            </div>
                        </td>
                        <td>
                            <label class="form-label">Diagnosa Utama</label>
                            <input type="text" id="icd10-search" class="form-control" placeholder="Cari kode/nama ICD-10" {{ $bolehUbah ? '' : 'readonly' }}>
                            <div id="icd10-hasil" class="list-group mt-1"></div>
                            <div id="diagnosis-list" class="mt-2 d-flex flex-column gap-2"></div>
                            <div class="form-text">Pilih satu diagnosis primer lewat tombol radio; diagnosis sekunder tidak dibatasi.</div>
                        </td>
                        <td>
                            <div class="mb-3">
                                <label class="form-label">Rencana / Planning</label>
                                <textarea name="rencana" class="form-control" rows="4" {{ $bolehUbah ? '' : 'readonly' }}>{{ old('rencana', $pemeriksaan->rencana) }}</textarea>
                            </div>
                            @if ($bolehUbah)
                                @izin('erm.rujukan_lab', 'tambah')
                                    <div class="d-flex flex-column gap-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" class="btn btn-sm btn-dark" data-bs-toggle="modal" data-bs-target="#modal-rujukan-lab">+ Laboratorium</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary {{ $adaRujukanLab ? '' : 'd-none' }}" data-preview="lab" data-url="{{ route('rujukan-lab.pratinjau', $pemeriksaan) }}?kategori=lab">Preview</button>
                                        </div>
                                    </div>
                                @endizin
                                @izin('erm.rujukan_radiologi', 'tambah')
                                    <div class="d-flex flex-column gap-2 mt-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <button type="button" class="btn btn-sm btn-dark" data-bs-toggle="modal" data-bs-target="#modal-rujukan-radiologi">+ Radiologi</button>
                                            <button type="button" class="btn btn-sm btn-outline-secondary {{ $adaRujukanRadiologi ? '' : 'd-none' }}" data-preview="radiologi" data-url="{{ route('rujukan-radiologi.pratinjau', $pemeriksaan) }}">Preview</button>
                                        </div>
                                    </div>
                                @endizin
                                @izin('erm.resep', 'tambah')
                                    <div class="d-flex align-items-center gap-2 mt-2">
                                        @unless($resepSudahDivalidasi)
                                            <button type="button" class="btn btn-sm btn-dark" data-bs-toggle="modal" data-bs-target="#modal-resep">+ No. Resep Elektronik</button>
                                        @endunless
                                        <button type="button" class="btn btn-sm btn-outline-secondary {{ $adaResep ? '' : 'd-none' }}" data-preview="resep" data-url="{{ route('resep.pratinjau', ['pemeriksaan_id' => $pemeriksaan->id]) }}">Preview</button>
                                    </div>
                                @endizin
                            @endif
                        </td>
                        <td>
                            @if ($bolehUbah)
                                <button type="submit" class="btn btn-success w-100 mb-2" onclick="document.getElementById('aksi').value='final'">Simpan Final</button>
                                <button type="submit" class="btn btn-primary w-100 mb-3" onclick="document.getElementById('aksi').value='draf'">Simpan Draf</button>
                            @else
                                <div class="alert alert-warning">Pemeriksaan ini tidak dapat diubah (terkunci atau bukan pembuat).</div>
                            @endif

                            <label class="form-label">Cara Pulang</label>
                            <select name="kode_cara_keluar" class="form-select" {{ $bolehUbah ? '' : 'disabled' }}>
                                <option value="">- Pilih -</option>
                                @foreach (['pulang' => 'Dipulangkan', 'dirujuk' => 'Dirujuk', 'kontrol_lagi' => 'Kontrol Lagi'] as $kode => $nama)
                                    <option value="{{ $kode }}" @selected(old('kode_cara_keluar', $kunjungan?->kode_cara_keluar) === $kode)>{{ $nama }}</option>
                                @endforeach
                            </select>

                            <label class="form-label mt-3">Tarif Konsultasi</label>
                            <input type="number" step="0.01" min="0" name="tarif_konsultasi" class="form-control"
                                value="{{ old('tarif_konsultasi', $pemeriksaan->tarif_konsultasi ?: $pemeriksaan->dokter?->tarif_konsultasi) }}" {{ $bolehUbah ? '' : 'readonly' }}>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </form>

    <div class="text-center mt-2 mb-3">
        <p class="mb-1">Dokter Penanggung Jawab Pelayanan,</p>
        @if (! empty($kunjungan?->kode_cara_keluar))
            @php
                $kodeBarcode = 'PRM-'.$pemeriksaan->id;
                $batang = [];
                $x = 0;
                foreach (str_split(md5($kodeBarcode)) as $digit) {
                    $lebar = (hexdec($digit) % 3) + 1;
                    $batang[] = [$x, $lebar];
                    $x += $lebar + 1;
                }
            @endphp
            <svg data-barcode width="180" height="40" viewBox="0 0 {{ $x }} 36" role="img" aria-label="Barcode {{ $kodeBarcode }}" class="mb-1">
                @foreach ($batang as [$bx, $bw])<rect x="{{ $bx }}" y="0" width="{{ $bw }}" height="36" fill="#000" />@endforeach
            </svg>
            <div class="small">{{ $kodeBarcode }}</div>
            <div class="fw-bold">({{ $pemeriksaan->dokter?->nama ?? '-' }})</div>
        @else
            <p class="mb-1">(........................)</p>
        @endif
        <p class="small mb-0">Tanda tangan &amp; nama terang</p>
    </div>

    <div class="modal fade" id="modal-riwayat-lab" tabindex="-1" aria-labelledby="modal-riwayat-lab-judul" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-riwayat-lab-judul">Riwayat Lab</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div data-panel-riwayat>
                        @if ($riwayatLab->isEmpty())
                            <p class="text-muted mb-0">Belum ada riwayat lab.</p>
                        @else
                            <table class="table table-bordered table-hover align-middle mb-0">
                                <thead class="table-light text-center">
                                    <tr>
                                        <th>Tgl. Pemeriksaan</th>
                                        <th>No. Lab</th>
                                        <th>No. RM</th>
                                        <th>Nama Pasien</th>
                                        <th>Nama Dokter</th>
                                        <th>Pemeriksaan</th>
                                        <th>Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($riwayatLab as $permintaan)
                                        @php
                                            $detailsLab = $permintaan->permintaanDetail
                                                ->filter(fn ($detail) => $detail->pemeriksaanLab?->kategori === 'lab');
                                            $pengirim = $permintaan->rujukanLab?->dokter
                                                ?? $permintaan->rujukanLab?->pemeriksaan?->dokter;
                                        @endphp
                                        <tr>
                                            <td class="text-center">{{ $permintaan->created_at?->format('d-m-Y') ?? '-' }}</td>
                                            <td class="text-center">{{ $permintaan->no_permintaan }}</td>
                                            <td class="text-center">{{ $permintaan->kunjungan?->pasien?->no_rekam_medis ?? '-' }}</td>
                                            <td class="text-center">{{ $permintaan->kunjungan?->pasien?->nama_lengkap ?? '-' }}</td>
                                            <td class="text-center">{{ $pengirim?->nama ?? '-' }}</td>
                                            <td>{{ $detailsLab->map(fn ($detail) => $detail->pemeriksaanLab->nama)->implode(', ') }}</td>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-sm btn-info text-white" data-hasil-target="panel-hasil-lab-{{ $permintaan->id }}">Hasil</button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>

                    @foreach ($riwayatLab as $permintaan)
                        <div id="panel-hasil-lab-{{ $permintaan->id }}" class="d-none">
                            <div class="d-flex align-items-center gap-2 mb-2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-panel-kembali>&larr; Kembali</button>
                                <strong>Hasil Laboratorium — {{ $permintaan->no_permintaan }}</strong>
                            </div>
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light text-center">
                                    <tr>
                                        <th>Jenis Pemeriksaan</th>
                                        <th>Hasil</th>
                                        <th>Nilai Rujukan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($permintaan->permintaanDetail->filter(fn ($detail) => $detail->pemeriksaanLab?->kategori === 'lab') as $detail)
                                        @foreach ($detail->pemeriksaanLab->parameterLab->groupBy(fn ($param) => $param->bidang ?: $detail->pemeriksaanLab->nama) as $bidang => $params)
                                            <tr class="table-secondary text-center fw-bold">
                                                <td colspan="3">{{ strtoupper($bidang) }}</td>
                                            </tr>
                                            @foreach ($params as $param)
                                                @php
                                                    $hasil = $detail->hasil->firstWhere('parameter_lab_id', $param->id);
                                                    $abnormal = $hasil !== null && in_array($hasil->penanda, ['rendah', 'tinggi'], true);
                                                    $formatRujukan = function ($nilai) {
                                                        $teks = rtrim(rtrim((string) $nilai, '0'), '.');
                                                        return $teks === '' || $teks === '-' ? '0' : $teks;
                                                    };
                                                    $nilaiRujukan = $hasil?->nilai_rujukan
                                                        ?? (($param->nilai_rujukan_min !== null && $param->nilai_rujukan_max !== null)
                                                            ? $formatRujukan($param->nilai_rujukan_min).' - '.$formatRujukan($param->nilai_rujukan_max).' '.($param->satuan ?? '')
                                                            : '-');
                                                    $selHasil = $hasil !== null && trim((string) ($hasil->nilai ?? '')) !== ''
                                                        ? trim(($hasil->nilai ?? '').' '.($hasil->satuan ?? $param->satuan ?? ''))
                                                        : '-';
                                                @endphp
                                                <tr>
                                                    <td>{{ $param->nama_parameter }}</td>
                                                    <td class="text-center @if ($abnormal) text-danger fw-bold @endif">{{ $selHasil }}</td>
                                                    <td class="text-center">{{ $nilaiRujukan !== '' ? $nilaiRujukan : '-' }}</td>
                                                </tr>
                                            @endforeach
                                        @endforeach
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="modal-riwayat-radiologi" tabindex="-1" aria-labelledby="modal-riwayat-radiologi-judul" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modal-riwayat-radiologi-judul">Riwayat Radiologi</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    @forelse ($riwayatRadiologi as $permintaan)
                        <div class="mb-3">
                            <strong>{{ $permintaan->no_permintaan }}</strong>
                            <span class="text-muted">{{ $permintaan->created_at?->format('d-m-Y H:i') }}</span>
                            <ul class="mb-0">
                                @foreach ($permintaan->permintaanDetail as $detail)
                                    <li>
                                        {{ $detail->radiologi?->nama }}
                                        @if ($detail->hasil?->kesimpulan)
                                            <span class="badge text-bg-light">{{ \Illuminate\Support\Str::limit($detail->hasil->kesimpulan, 80) }}</span>
                                        @endif
                                        @if ($detail->lampiran->isNotEmpty())
                                            <span class="badge text-bg-light">{{ $detail->lampiran->count() }} lampiran</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @empty
                        <p class="text-muted mb-0">Belum ada riwayat radiologi.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @if ($bolehUbah)
        @izin('erm.rujukan_lab', 'tambah')
            @include('master.rujukan_lab._modal', [
                'idModal' => 'modal-rujukan-lab',
                'judul' => 'Rujuk Laboratorium',
                'label' => 'Laboratorium',
                'daftar' => $labList->get('lab', collect()),
                'pemeriksaan' => $pemeriksaan,
            ])
        @endizin
        @izin('erm.rujukan_radiologi', 'tambah')
            @include('master.rujukan_lab._modal', [
                'idModal' => 'modal-rujukan-radiologi',
                'judul' => 'Rujuk Radiologi',
                'label' => 'Radiologi',
                'daftar' => $radiologiList,
                'pemeriksaan' => $pemeriksaan,
                'aksiForm' => route('rujukan-radiologi.store'),
                'inputName' => 'radiologi_ids[]',
                'inputPath' => 'radiologi_ids',
            ])
        @endizin
        @izin('erm.resep', 'tambah')
            @include('master.resep._modal', ['pemeriksaan' => $pemeriksaan])
        @endizin

        <div id="toast-simpan-wrap" class="toast-container position-fixed bottom-0 end-0 p-3">
            <div id="toast-simpan" class="toast align-items-center border-0" role="status" aria-live="polite">
                <div class="d-flex">
                    <div class="toast-body" data-toast-pesan></div>
                    <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Tutup"></button>
                </div>
            </div>
        </div>

        <div class="modal fade" id="modal-preview-kunjungan" tabindex="-1" aria-labelledby="modal-preview-kunjungan-judul" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="modal-preview-kunjungan-judul" data-preview-judul>Pratinjau</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body" data-preview-body></div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Tutup</button>
                    </div>
                </div>
            </div>
        </div>

        <script>
            (function () {
                function tampilkanToast(pesan, berhasil) {
                    const el = document.getElementById('toast-simpan');
                    if (!el || !window.bootstrap) return;
                    el.classList.remove('text-bg-success', 'text-bg-danger');
                    el.classList.add(berhasil ? 'text-bg-success' : 'text-bg-danger');
                    el.querySelector('[data-toast-pesan]').textContent = pesan;
                    bootstrap.Toast.getOrCreateInstance(el).show();
                }

                function pesanGalat(data) {
                    if (data && data.message) return data.message;
                    if (data && data.errors) {
                        const pesan = Object.values(data.errors)
                            .map(function (nilai) { return Array.isArray(nilai) ? nilai[0] : nilai; })
                            .filter(Boolean)
                            .join(' ');
                        if (pesan) return pesan;
                    }
                    return 'Penyimpanan gagal. Periksa kembali isian Anda.';
                }

                const daftarForm = [
                    document.querySelector('#modal-rujukan-lab form'),
                    document.querySelector('#modal-rujukan-radiologi form'),
                    document.getElementById('form-resep-modal'),
                ].filter(Boolean);

                const kategoriDariForm = function (form) {
                    if (form.id === 'form-resep-modal') return 'resep';
                    const modal = form.closest('.modal');
                    if (modal && modal.id === 'modal-rujukan-radiologi') return 'radiologi';
                    return 'lab';
                };

                daftarForm.forEach(function (form) {
                    form.addEventListener('submit', async function (e) {
                        e.preventDefault();
                        const tombol = form.querySelector('[type="submit"]');
                        const modalEl = form.closest('.modal');
                        if (tombol) tombol.disabled = true;
                        try {
                            const res = await fetch(form.action, {
                                method: 'POST',
                                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                                body: new FormData(form),
                            });
                            const data = await res.json().catch(function () { return {}; });
                            if (res.ok) {
                                tampilkanToast(data.pesan || 'Berhasil disimpan.', true);
                                if (modalEl && window.bootstrap) {
                                    const instance = bootstrap.Modal.getInstance(modalEl);
                                    if (instance) instance.hide();
                                }
                                form.reset();
                                const tombolPreview = document.querySelector('[data-preview="' + kategoriDariForm(form) + '"]');
                                if (tombolPreview) tombolPreview.classList.remove('d-none');
                            } else {
                                tampilkanToast(pesanGalat(data), false);
                            }
                        } catch (err) {
                            tampilkanToast('Penyimpanan gagal. Periksa kembali isian Anda.', false);
                        } finally {
                            if (tombol) tombol.disabled = false;
                        }
                    });
                });

                const judulPreview = {
                    lab: 'Pratinjau Laboratorium',
                    radiologi: 'Pratinjau Radiologi',
                    resep: 'Pratinjau E-Resep',
                };
                const modalPreviewEl = document.getElementById('modal-preview-kunjungan');

                function buatEl(tag, teks) {
                    const el = document.createElement(tag);
                    if (teks !== undefined && teks !== null && teks !== '') el.textContent = teks;
                    return el;
                }

                function renderPreview(kategori, data) {
                    const body = modalPreviewEl.querySelector('[data-preview-body]');
                    body.innerHTML = '';
                    if (kategori === 'resep') {
                        if (!data || !data.no_resep) {
                            body.appendChild(buatEl('p', 'Belum ada resep pada kunjungan ini.'));
                            return;
                        }
                        const kepala = buatEl('p', data.no_resep + ' (' + (data.status || '-') + ')');
                        kepala.className = 'fw-bold mb-2';
                        body.appendChild(kepala);
                        const daftar = buatEl('ul');
                        daftar.className = 'mb-0';
                        (data.items || []).forEach(function (item) {
                            const nama = item.jenis === 'racikan' ? (item.nama_racikan || 'Racikan') : (item.nama_obat || '-');
                            daftar.appendChild(buatEl('li', nama + ' — ' + (item.jumlah ?? '-') + ' ' + (item.satuan || '')));
                        });
                        body.appendChild(daftar);
                        return;
                    }
                    const daftarRujukan = (data && data.data) || [];
                    if (daftarRujukan.length === 0) {
                        body.appendChild(buatEl('p', 'Belum ada data pada kunjungan ini.'));
                        return;
                    }
                    daftarRujukan.forEach(function (rujukan) {
                        const blok = document.createElement('div');
                        blok.className = 'mb-3';
                        blok.appendChild(buatEl('div', rujukan.tanggal || ''));
                        if (rujukan.catatan) {
                            const catatan = buatEl('div', 'Catatan: ' + rujukan.catatan);
                            catatan.className = 'small text-muted';
                            blok.appendChild(catatan);
                        }
                        const daftar = buatEl('ul');
                        daftar.className = 'mb-0';
                        (rujukan.items || []).forEach(function (item) {
                            daftar.appendChild(buatEl('li', item.kode + ' - ' + item.nama));
                        });
                        blok.appendChild(daftar);
                        if (rujukan.bisa_dibatalkan) {
                            const tombolBatal = buatEl('button', 'Batalkan Rujukan');
                            tombolBatal.type = 'button';
                            tombolBatal.className = 'btn btn-sm btn-outline-danger mt-2';
                            tombolBatal.dataset.batalPratinjau = rujukan.id;
                            tombolBatal.dataset.batalUrl = (kategori === 'radiologi' ? '{{ url('pendaftaran/rujukan-radiologi') }}' : '{{ url('pendaftaran/rujukan-lab') }}') + '/' + rujukan.id + '/batal';
                            blok.appendChild(tombolBatal);
                        }
                        body.appendChild(blok);
                    });

                    body.querySelectorAll('[data-batal-pratinjau]').forEach(function (tombolBatal) {
                        tombolBatal.addEventListener('click', async function () {
                            const alasan = window.prompt('Alasan pembatalan:');
                            if (!alasan || !alasan.trim()) return;
                            const tokenInput = document.querySelector('#modal-rujukan-lab input[name="_token"], #modal-resep input[name="_token"], #form-resep-modal input[name="_token"]');
                            const formData = new FormData();
                            formData.append('_token', tokenInput ? tokenInput.value : '');
                            formData.append('alasan', alasan.trim());
                            const tombolAsli = tombolBatal.textContent;
                            tombolBatal.disabled = true;
                            try {
                                const res = await fetch(tombolBatal.dataset.batalUrl, {
                                    method: 'POST',
                                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                                    body: formData,
                                });
                                const data = await res.json().catch(function () { return {}; });
                                if (res.ok) {
                                    tampilkanToast(data.pesan || 'Rujukan dibatalkan.', true);
                                    if (window.bootstrap) {
                                        const instance = bootstrap.Modal.getInstance(modalPreviewEl);
                                        if (instance) instance.hide();
                                    }
                                } else {
                                    tampilkanToast(data.message || 'Pembatalan gagal.', false);
                                    tombolBatal.disabled = false;
                                    tombolBatal.textContent = tombolAsli;
                                }
                            } catch (err) {
                                tampilkanToast('Pembatalan gagal.', false);
                                tombolBatal.disabled = false;
                                tombolBatal.textContent = tombolAsli;
                            }
                        });
                    });
                }

                const modalRiwayat = document.getElementById('modal-riwayat-lab');
                if (modalRiwayat) {
                    const panelDaftar = modalRiwayat.querySelector('[data-panel-riwayat]');
                    const semuaPanelHasil = modalRiwayat.querySelectorAll('[id^="panel-hasil-lab-"]');
                    modalRiwayat.querySelectorAll('[data-hasil-target]').forEach(function (tombol) {
                        tombol.addEventListener('click', function () {
                            const panel = document.getElementById(tombol.dataset.hasilTarget);
                            if (!panel) return;
                            semuaPanelHasil.forEach(function (p) { p.classList.add('d-none'); });
                            panel.classList.remove('d-none');
                            if (panelDaftar) panelDaftar.classList.add('d-none');
                        });
                    });
                    modalRiwayat.querySelectorAll('[data-panel-kembali]').forEach(function (tombol) {
                        tombol.addEventListener('click', function () {
                            semuaPanelHasil.forEach(function (p) { p.classList.add('d-none'); });
                            if (panelDaftar) panelDaftar.classList.remove('d-none');
                        });
                    });
                    modalRiwayat.addEventListener('hidden.bs.modal', function () {
                        semuaPanelHasil.forEach(function (p) { p.classList.add('d-none'); });
                        if (panelDaftar) panelDaftar.classList.remove('d-none');
                    });
                }

                document.querySelectorAll('[data-preview]').forEach(function (tombol) {
                    tombol.addEventListener('click', async function () {
                        const kategori = tombol.dataset.preview;
                        modalPreviewEl.querySelector('[data-preview-judul]').textContent = judulPreview[kategori] || 'Pratinjau';
                        try {
                            const res = await fetch(tombol.dataset.url, {
                                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                            });
                            const data = await res.json().catch(function () { return {}; });
                            if (!res.ok) {
                                tampilkanToast(data.message || 'Pratinjau gagal dimuat.', false);
                                return;
                            }
                            renderPreview(kategori, data);
                            if (window.bootstrap) {
                                bootstrap.Modal.getOrCreateInstance(modalPreviewEl).show();
                            }
                        } catch (err) {
                            tampilkanToast('Pratinjau gagal dimuat.', false);
                        }
                    });
                });
            })();
        </script>
    @endif

    @if ($errors->any() && old('modal'))
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                var el = document.getElementById(@json(old('modal')));
                if (el && window.bootstrap) {
                    new bootstrap.Modal(el).show();
                }
            });
        </script>
    @endif

    @php
        $diagnosisAwal = $pemeriksaan->diagnosis->map(fn ($d) => [
            'id' => $d->icd10_id,
            'kode' => $d->icd10?->kode,
            'nama' => $d->icd10?->nama_diagnosis,
        ])->values();
        $primerIndexAwal = $pemeriksaan->diagnosis->search(fn ($d) => $d->jenis === 'primer');
        $primerIndexAwal = $primerIndexAwal === false ? -1 : $primerIndexAwal;
    @endphp

    <script>
        (function () {
            const bolehUbah = @json($bolehUbah);
            const input = document.getElementById('icd10-search');
            const hasil = document.getElementById('icd10-hasil');
            const daftar = document.getElementById('diagnosis-list');
            if (!input || !daftar) return;

            let dipilih = @json($diagnosisAwal);
            let primerIndex = @json($primerIndexAwal);

            function render() {
                daftar.innerHTML = '';
                dipilih.forEach(function (item, index) {
                    const baris = document.createElement('div');
                    baris.className = 'd-flex align-items-center gap-2 border rounded px-2 py-1';

                    const radio = document.createElement('input');
                    radio.type = 'radio';
                    radio.name = 'diagnosis_primer';
                    radio.value = index;
                    radio.className = 'form-check-input mt-0';
                    radio.checked = index === primerIndex;
                    radio.disabled = !bolehUbah;
                    radio.addEventListener('change', function () {
                        primerIndex = index;
                        render();
                    });

                    const tersembunyi = document.createElement('input');
                    tersembunyi.type = 'hidden';
                    tersembunyi.name = 'diagnosis_icd10[]';
                    tersembunyi.value = item.id;

                    const label = document.createElement('span');
                    label.className = 'flex-grow-1';
                    label.textContent = item.kode + ' - ' + item.nama;

                    const penanda = document.createElement('span');
                    penanda.className = 'badge text-bg-primary';
                    penanda.textContent = 'Primer';
                    penanda.hidden = index !== primerIndex;

                    const hapus = document.createElement('button');
                    hapus.type = 'button';
                    hapus.className = 'btn btn-sm btn-outline-danger';
                    hapus.textContent = 'Hapus';
                    hapus.disabled = !bolehUbah;
                    hapus.addEventListener('click', function () {
                        dipilih.splice(index, 1);
                        if (primerIndex === index) {
                            primerIndex = dipilih.length > 0 ? 0 : -1;
                        } else if (primerIndex > index) {
                            primerIndex--;
                        }
                        render();
                    });

                    baris.append(radio, tersembunyi, label, penanda, hapus);
                    daftar.appendChild(baris);
                });
            }

            let timer = null;
            input.addEventListener('input', function () {
                clearTimeout(timer);
                const q = input.value.trim();
                if (q.length < 2) { hasil.innerHTML = ''; return; }
                timer = setTimeout(async function () {
                    const res = await fetch(@json(route('pemeriksaan.icd10')) + '?q=' + encodeURIComponent(q));
                    if (!res.ok) return;
                    const data = await res.json();
                    hasil.innerHTML = '';
                    (data || []).slice(0, 20).forEach(function (item) {
                        if (dipilih.some(function (d) { return d.id === item.id; })) return;
                        const tombol = document.createElement('button');
                        tombol.type = 'button';
                        tombol.className = 'list-group-item list-group-item-action';
                        tombol.textContent = item.kode + ' - ' + item.nama_diagnosis;
                        tombol.addEventListener('click', function () {
                            dipilih.push({ id: item.id, kode: item.kode, nama: item.nama_diagnosis });
                            if (primerIndex === -1) primerIndex = dipilih.length - 1;
                            hasil.innerHTML = '';
                            input.value = '';
                            render();
                        });
                        hasil.appendChild(tombol);
                    });
                }, 300);
            });

            render();
        })();
    </script>
@endsection
