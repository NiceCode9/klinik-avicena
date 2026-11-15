@extends('layouts.app')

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

    <div class="card mb-3">
        <div class="card-body d-flex flex-wrap justify-content-between gap-3">
            <div>
                <p class="mb-1">
                    Pasien: <strong>{{ $pasien?->nama_lengkap ?? '-' }}</strong>
                    ({{ $pasien?->no_rekam_medis ?? '-' }})
                </p>
                <p class="mb-1">
                    TTL: {{ $pasien?->tanggal_lahir?->format('d-m-Y') ?? '-' }}
                    @if ($pasien?->tanggal_lahir)
                        ({{ $pasien->tanggal_lahir->age }} tahun)
                    @endif
                    &middot; No. Kunjungan: {{ $kunjungan?->no_kunjungan ?? '-' }}
                </p>
                <p class="mb-0 text-muted">
                    {{ $pemeriksaan->poli?->nama ?? '-' }} &middot; {{ $pemeriksaan->dokter?->nama ?? '-' }}
                    &middot; {{ $kunjungan?->waktu_mulai?->format('d-m-Y H:i') ?? '-' }}
                </p>
            </div>
            <div class="d-flex gap-2 align-items-start">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-riwayat-lab">Riwayat Lab</button>
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modal-riwayat-radiologi">Riwayat Radiologi</button>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-md-8">
            <div class="card">
                <div class="card-body">
                    <form method="post" action="{{ route('pemeriksaan.update', $pemeriksaan) }}">
                        @csrf
                        @method('put')
                        <input type="hidden" name="aksi" id="aksi" value="draf">

                        <div class="mb-3">
                            <label class="form-label">Subjektif</label>
                            <textarea name="subjektif" class="form-control" rows="3" {{ $bolehUbah ? '' : 'readonly' }}>{{ old('subjektif', $pemeriksaan->subjektif) }}</textarea>
                        </div>

                        @php
                            $ttv = $kunjungan?->ttv;
                            $ttvFields = [
                                'tekanan_darah_sistolik' => ['TD Sistolik', '1'],
                                'tekanan_darah_diastolik' => ['TD Diastolik', '1'],
                                'nadi' => ['Nadi', '1'],
                                'frekuensi_napas' => ['Frekuensi Napas', '1'],
                                'suhu' => ['Suhu', '0.1'],
                                'berat_badan' => ['Berat Badan (kg)', '0.1'],
                                'tinggi_badan' => ['Tinggi Badan (cm)', '0.1'],
                                'saturasi_oksigen' => ['Saturasi Oksigen (%)', '1'],
                                'gula_darah' => ['Gula Darah (mg/dL)', '0.1'],
                                'skala_nyeri' => ['Skala Nyeri (0-10)', '1'],
                            ];
                        @endphp
                        <div class="row">
                            @foreach ($ttvFields as $nama => [$label, $langkah])
                                <div class="col-md-4 mb-3">
                                    <label class="form-label">{{ $label }}</label>
                                    <input type="number" step="{{ $langkah }}" name="ttv[{{ $nama }}]" class="form-control"
                                        value="{{ old("ttv.$nama", $ttv?->{$nama}) }}" {{ $bolehUbah ? '' : 'readonly' }}>
                                </div>
                            @endforeach
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Riwayat Kesehatan</label>
                            <textarea name="riwayat_kesehatan" class="form-control" rows="3" {{ $bolehUbah ? '' : 'readonly' }}>{{ old('riwayat_kesehatan', $pemeriksaan->riwayat_kesehatan) }}</textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Objektif (Pemeriksaan Fisik)</label>
                            <textarea name="objektif" class="form-control" rows="3" {{ $bolehUbah ? '' : 'readonly' }}>{{ old('objektif', $pemeriksaan->objektif) }}</textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Diagnosis ICD-10</label>
                            <input type="text" id="icd10-search" class="form-control" placeholder="Cari kode/nama ICD-10" {{ $bolehUbah ? '' : 'readonly' }}>
                            <div id="icd10-hasil" class="list-group mt-1"></div>
                            <div id="diagnosis-list" class="mt-2 d-flex flex-column gap-2"></div>
                            <div class="form-text">Pilih satu diagnosis primer lewat tombol radio; diagnosis sekunder tidak dibatasi.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Rencana / Planning</label>
                            <textarea name="rencana" class="form-control" rows="3" {{ $bolehUbah ? '' : 'readonly' }}>{{ old('rencana', $pemeriksaan->rencana) }}</textarea>
                            @if ($bolehUbah)
                                <div class="d-flex flex-wrap gap-2 mt-2">
                                    @izin('erm.rujukan_lab', 'tambah')
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-rujukan-lab">Rujuk Lab</button>
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-rujukan-radiologi">Rujuk Radiologi</button>
                                    @endizin
                                    <a href="{{ route('resep.create', ['pemeriksaan_id' => $pemeriksaan->id]) }}" class="btn btn-sm btn-outline-primary">E-Resep</a>
                                </div>
                            @endif
                        </div>

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Cara Pulang</label>
                                <select name="kode_cara_keluar" class="form-select" {{ $bolehUbah ? '' : 'disabled' }}>
                                    <option value="">- Pilih -</option>
                                    @foreach (['pulang' => 'Pulang', 'dirujuk' => 'Dirujuk', 'kontrol_lagi' => 'Kontrol Lagi'] as $kode => $nama)
                                        <option value="{{ $kode }}" @selected(old('kode_cara_keluar', $kunjungan?->kode_cara_keluar) === $kode)>{{ $nama }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Tarif Konsultasi</label>
                                <input type="number" step="0.01" min="0" name="tarif_konsultasi" class="form-control"
                                    value="{{ old('tarif_konsultasi', $pemeriksaan->tarif_konsultasi ?: $pemeriksaan->dokter?->tarif_konsultasi) }}" {{ $bolehUbah ? '' : 'readonly' }}>
                            </div>
                        </div>

                        @if ($bolehUbah)
                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary" onclick="document.getElementById('aksi').value='draf'">Simpan Draf</button>
                                <button type="submit" class="btn btn-success" onclick="document.getElementById('aksi').value='final'">Simpan Final</button>
                            </div>
                        @else
                            <div class="alert alert-warning mb-0">Pemeriksaan ini tidak dapat diubah (terkunci atau bukan pembuat).</div>
                        @endif
                    </form>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card">
                <div class="card-header">Riwayat Kunjungan Pasien</div>
                <div class="card-body">
                    @forelse ($riwayat as $k)
                        <div class="mb-2">
                            <strong>{{ $k->tanggal_kunjungan?->format('d-m-Y') }}</strong>
                            ({{ $k->status }})
                            @foreach ($k->pemeriksaan as $pm)
                                @foreach ($pm->diagnosis as $dg)
                                    <span class="badge text-bg-light">{{ $dg->icd10?->kode }}</span>
                                @endforeach
                            @endforeach
                        </div>
                    @empty
                        <p class="text-muted mb-0">Belum ada riwayat.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @foreach ([
        'lab' => ['modal-riwayat-lab', 'Riwayat Lab', $riwayatLab],
        'radiologi' => ['modal-riwayat-radiologi', 'Riwayat Radiologi', $riwayatRadiologi],
    ] as $kategori => [$idModal, $judul, $daftar])
        <div class="modal fade" id="{{ $idModal }}" tabindex="-1" aria-labelledby="{{ $idModal }}-judul" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="{{ $idModal }}-judul">{{ $judul }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        @forelse ($daftar as $permintaan)
                            <div class="mb-3">
                                <strong>{{ $permintaan->no_permintaan }}</strong>
                                <span class="text-muted">{{ $permintaan->created_at?->format('d-m-Y H:i') }}</span>
                                <ul class="mb-0">
                                    @foreach ($permintaan->permintaanDetail as $detail)
                                        @if ($detail->pemeriksaanLab?->kategori === $kategori)
                                            <li>
                                                {{ $detail->pemeriksaanLab->nama }}
                                                @foreach ($detail->hasil as $hasil)
                                                    <span class="badge text-bg-light">{{ $hasil->parameterLab?->nama_parameter }}: {{ $hasil->nilai }} {{ $hasil->satuan }}</span>
                                                @endforeach
                                            </li>
                                        @endif
                                    @endforeach
                                </ul>
                            </div>
                        @empty
                            <p class="text-muted mb-0">Belum ada riwayat {{ strtolower($judul) }}.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    @endforeach

    @if ($bolehUbah)
        @izin('erm.rujukan_lab', 'tambah')
            @include('master.rujukan_lab._modal', [
                'idModal' => 'modal-rujukan-lab',
                'judul' => 'Rujuk Laboratorium',
                'label' => 'Laboratorium',
                'daftar' => $labList->get('lab', collect()),
                'pemeriksaan' => $pemeriksaan,
            ])
            @include('master.rujukan_lab._modal', [
                'idModal' => 'modal-rujukan-radiologi',
                'judul' => 'Rujuk Radiologi',
                'label' => 'Radiologi',
                'daftar' => $labList->get('radiologi', collect()),
                'pemeriksaan' => $pemeriksaan,
            ])
        @endizin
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
