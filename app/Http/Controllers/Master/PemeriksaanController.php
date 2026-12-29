<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Erm\Pemeriksaan;
use App\Models\Lab\Permintaan;
use App\Models\Master\Icd10;
use App\Models\Master\Pasien;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Radiologi;
use App\Models\Rad\Permintaan as PermintaanRadiologi;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\ResepService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class PemeriksaanController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:erm.pemeriksaan,lihat', only: ['index', 'edit', 'icd10', 'detail']),
            new Middleware('izin:erm.pemeriksaan,tambah', only: ['mulai']),
            new Middleware('izin:erm.pemeriksaan,ubah', only: ['update']),
        ];
    }

    public function index(Request $request): View
    {
        $user = $request->user();
        $adalahAdmin = $user?->peran?->nama === 'admin';
        $peranDokter = $user?->peran?->nama === 'dokter';
        $tanpaDokter = $peranDokter && $user->dokter_id === null;

        $tanggalMentah = $request->query('tanggal', '');
        $tanggalMentah = is_string($tanggalMentah) ? trim($tanggalMentah) : '';
        $tanggalParsed = $tanggalMentah !== ''
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', $tanggalMentah)
            : false;
        $tanggalValid = $tanggalParsed !== false
            && $tanggalParsed->format('Y-m-d') === $tanggalMentah;
        $tanggal = $tanggalValid ? $tanggalMentah : today()->toDateString();

        $cariMentah = $request->query('cari', '');
        $cari = is_string($cariMentah) ? trim($cariMentah) : '';

        $query = Kunjungan::with(['pasien', 'antrean', 'antrean.poli', 'pemeriksaan.poli'])
            ->whereDate('tanggal_kunjungan', $tanggal);

        if ($cari !== '') {
            $pola = '%'.addcslashes($cari, '%_\\').'%';
            $query->where(function ($q) use ($pola) {
                $q->where('no_kunjungan', 'like', $pola)
                    ->orWhereHas('pasien', function ($p) use ($pola) {
                        $p->where('no_rekam_medis', 'like', $pola)
                            ->orWhere('nama_lengkap', 'like', $pola);
                    });
            });
        }

        if (! $adalahAdmin) {
            if ($tanpaDokter) {
                $query->whereRaw('1 = 0');
            } elseif ($peranDokter) {
                $query->whereHas('pemeriksaan', fn ($q) => $q->where('dokter_id', $user->dokter_id));
            }
            // peran lain (mis. perawat berizin lihat): tanpa filter dokter, seperti admin
        }

        $data = $query
            ->orderByDesc('tanggal_kunjungan')
            ->orderByDesc('waktu_datang')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        return view('master.pemeriksaan.index', [
            'data' => $data,
            'tanggal' => $tanggal,
            'cari' => $cari,
            'tanpaDokter' => $tanpaDokter,
        ]);
    }

    public function detail(Kunjungan $kunjungan): View
    {
        $kunjungan->load('pasien');
        $pasien = $kunjungan->pasien;

        $riwayat = $pasien
            ? $pasien->kunjungan()
                ->with('pemeriksaan.diagnosis.icd10')
                ->orderByDesc('tanggal_kunjungan')
                ->orderByDesc('id')
                ->get()
            : collect();

        [$saatIni, $lainnya] = $riwayat->partition(fn (Kunjungan $baris) => $baris->is($kunjungan));
        $riwayat = $saatIni->concat($lainnya)->values();

        $riwayat->each(function (Kunjungan $baris) {
            $primer = $baris->pemeriksaan
                ->flatMap(fn ($pemeriksaan) => $pemeriksaan->diagnosis)
                ->firstWhere('jenis', 'primer');
            $baris->setAttribute('diagnosa_utama', $primer?->icd10
                ? $primer->icd10->kode.' - '.$primer->icd10->nama_diagnosis
                : null);
        });

        $lahir = $pasien?->tanggal_lahir;
        if ($lahir === null || $kunjungan->tanggal_kunjungan === null) {
            $usia = '-';
        } else {
            $selisih = $lahir->diff($kunjungan->tanggal_kunjungan);
            $usia = $selisih->y >= 1
                ? $selisih->y.' tahun'
                : ($selisih->y * 12 + $selisih->m).' bulan';
        }

        return view('master.pemeriksaan.detail', [
            'kunjungan' => $kunjungan,
            'pasien' => $pasien,
            'riwayat' => $riwayat,
            'usia' => $usia,
        ]);
    }

    public function mulai(Kunjungan $kunjungan, PemeriksaanService $layanan, Request $request): RedirectResponse
    {
        $dokter = $request->user()->dokter;
        if (! $dokter) {
            abort(403, 'Akun ini tidak terhubung ke data dokter.');
        }

        try {
            $pemeriksaan = $layanan->mulai($kunjungan, $dokter, $request->user());
        } catch (\InvalidArgumentException $e) {
            abort(403, $e->getMessage());
        }

        return redirect()->route('pemeriksaan.detail', $kunjungan)
            ->with('sukses', 'Pemeriksaan dimulai.');
    }

    public function edit(Pemeriksaan $pemeriksaan, Request $request, ResepService $resepService): View
    {
        $pemeriksaan->load(['kunjungan.pasien', 'kunjungan.ttv', 'diagnosis.icd10', 'poli', 'dokter']);

        $kunjungan = $pemeriksaan->kunjungan;
        $pasien = $kunjungan?->pasien;

        $riwayat = $pasien
            ? $pasien->kunjungan()->with('pemeriksaan.diagnosis.icd10')->orderByDesc('tanggal_kunjungan')->limit(5)->get()
            : collect();

        $bolehUbah = $this->bolehUbah($pemeriksaan, $request->user());

        $resepAktif = $pemeriksaan->resep()
            ->where('status', '!=', 'batal')
            ->with(['resepItem.obat.satuan', 'resepItem.resepRacikanBahan'])
            ->latest('id')
            ->first();
        $resepSudahDivalidasi = $resepAktif !== null && $resepAktif->status !== 'diterbitkan';

        $adaRujukan = fn (string $kategori): bool => $pemeriksaan->rujukanLab()
            ->whereHas('rujukanLabDetail.pemeriksaanLab', fn ($q) => $q->where('kategori', $kategori))
            ->exists();

        $data = [
            'pemeriksaan' => $pemeriksaan,
            'kunjungan' => $kunjungan,
            'pasien' => $pasien,
            'riwayat' => $riwayat,
            'riwayatLab' => $this->riwayatPermintaan($pasien, 'lab'),
            'riwayatRadiologi' => $this->riwayatPermintaanRadiologi($pasien),
            'labList' => PemeriksaanLab::where('aktif', true)->orderBy('nama')->get()->groupBy('kategori'),
            'radiologiList' => Radiologi::where('aktif', true)->orderBy('nama')->get(),
            'bolehUbah' => $bolehUbah,
            'adaRujukanLab' => $adaRujukan('lab'),
            'adaRujukanRadiologi' => $pemeriksaan->rujukanRadiologi()->exists(),
            'adaResep' => $resepAktif !== null,
            'resepAktif' => $resepAktif,
            'resepSudahDivalidasi' => $resepSudahDivalidasi,
        ];

        if ($bolehUbah) {
            $data = [...$data, ...$resepService->dataReferensiForm()];
        }

        return view('master.pemeriksaan.edit', $data);
    }

    public function update(Pemeriksaan $pemeriksaan, Request $request, PemeriksaanService $layanan): RedirectResponse
    {
        if (! $this->bolehUbah($pemeriksaan, $request->user())) {
            abort(403);
        }

        $request->validate([
            'tarif_konsultasi' => ['nullable', 'numeric', 'min:0'],
            'riwayat_kesehatan' => ['nullable', 'string'],
            'kode_cara_keluar' => ['nullable', 'in:pulang,dirujuk,kontrol_lagi'],
            'diagnosis_icd10' => ['array'],
            'diagnosis_icd10.*' => ['exists:mtr_icd10,id'],
            'diagnosis_primer' => ['nullable', 'integer'],
        ]);

        $data = $request->only(['subjektif', 'objektif', 'asesmen', 'rencana', 'tarif_konsultasi', 'riwayat_kesehatan', 'kode_cara_keluar']);
        $data['diagnosis'] = $this->susunDiagnosis($request);
        $data['ttv'] = $request->input('ttv');

        $final = $request->input('aksi') === 'final';

        try {
            if ($final) {
                $layanan->simpanFinal($pemeriksaan, $data, $request->user());
            } else {
                $layanan->simpanDraf($pemeriksaan, $data, $request->user());
            }
        } catch (DataTerkunciException $e) {
            return back()->with('galat', $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['pemeriksaan' => $e->getMessage()])->withInput();
        }

        if ($final) {
            return redirect()->route('pemeriksaan.edit', $pemeriksaan)
                ->with('sukses', 'Pemeriksaan berhasil disimpan final.');
        }

        return redirect()->route('pemeriksaan.index')->with('sukses', 'Pemeriksaan disimpan.');
    }

    /**
     * @return array<int, array{icd10_id: mixed, primer: bool}>
     */
    private function susunDiagnosis(Request $request): array
    {
        $ids = array_values(array_filter(
            (array) $request->input('diagnosis_icd10', []),
            fn ($id) => $id !== null && $id !== '',
        ));
        $primer = (string) $request->input('diagnosis_primer', '');

        return array_map(
            fn ($id, $index) => ['icd10_id' => $id, 'primer' => $primer === (string) $index],
            $ids,
            array_keys($ids),
        );
    }

    /**
     * @return Collection<int, Permintaan>
     */
    private function riwayatPermintaan(?Pasien $pasien, string $kategori): Collection
    {
        if (! $pasien) {
            return collect();
        }

        return Permintaan::with([
            'kunjungan.pasien',
            'rujukanLab.dokter',
            'rujukanLab.pemeriksaan.dokter',
            'permintaanDetail.pemeriksaanLab.parameterLab',
            'permintaanDetail.hasil.parameterLab',
        ])
            ->whereIn('kunjungan_id', $pasien->kunjungan()->select('id'))
            ->whereHas('permintaanDetail.pemeriksaanLab', fn ($q) => $q->where('kategori', $kategori))
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
    }

    /**
     * @return Collection<int, PermintaanRadiologi>
     */
    private function riwayatPermintaanRadiologi(?Pasien $pasien): Collection
    {
        if (! $pasien) {
            return collect();
        }

        return PermintaanRadiologi::with([
            'kunjungan.pasien',
            'rujukanRadiologi.dokter',
            'rujukanRadiologi.pemeriksaan.dokter',
            'permintaanDetail.radiologi',
            'permintaanDetail.hasil',
            'permintaanDetail.lampiran',
        ])
            ->whereIn('kunjungan_id', $pasien->kunjungan()->select('id'))
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
    }

    public function icd10(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $query = Icd10::query();
        if ($q !== '') {
            $query->where(function ($b) use ($q) {
                $b->where('nama_diagnosis', 'like', '%'.$q.'%')
                    ->orWhere('kode', 'like', '%'.$q.'%');
            });
        }
        $hasil = $query->orderBy('kode')->limit(20)->get(['id', 'kode', 'nama_diagnosis']);

        return response()->json($hasil);
    }

    public function simpanDetailPd(Pemeriksaan $pemeriksaan, Request $request, PemeriksaanService $layanan): RedirectResponse
    {
        if (! $this->bolehUbah($pemeriksaan, $request->user())) {
            abort(403);
        }

        $data = $request->only(['riwayat_penyakit_kronis', 'status_metabolik', 'review_sistem_organ']);

        if (is_string($data['review_sistem_organ'] ?? null)) {
            $data['review_sistem_organ'] = json_decode($data['review_sistem_organ'], true);
        }

        try {
            $layanan->simpanDetailPenyakitDalam($pemeriksaan, $data, $request->user());
        } catch (DataTerkunciException $e) {
            return back()->with('galat', $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['detail' => $e->getMessage()])->withInput();
        }

        return back()->with('sukses', 'Detail penyakit dalam disimpan.');
    }

    public function simpanDetailSaraf(Pemeriksaan $pemeriksaan, Request $request, PemeriksaanService $layanan): RedirectResponse
    {
        if (! $this->bolehUbah($pemeriksaan, $request->user())) {
            abort(403);
        }

        $data = $request->only(['evaluasi_motorik', 'evaluasi_sensorik', 'saraf_kranial']);

        foreach (['evaluasi_motorik', 'evaluasi_sensorik', 'saraf_kranial'] as $k) {
            if (is_string($data[$k] ?? null)) {
                $data[$k] = json_decode($data[$k], true);
            }
        }

        try {
            $layanan->simpanDetailSaraf($pemeriksaan, $data, $request->user());
        } catch (DataTerkunciException $e) {
            return back()->with('galat', $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['detail' => $e->getMessage()])->withInput();
        }

        return back()->with('sukses', 'Detail saraf disimpan.');
    }

    public function simpanOdontogram(Pemeriksaan $pemeriksaan, Request $request, PemeriksaanService $layanan): RedirectResponse
    {
        if (! $this->bolehUbah($pemeriksaan, $request->user())) {
            abort(403);
        }

        $items = $request->input('items', []);
        if (is_string($items)) {
            $items = json_decode($items, true) ?: [];
        }

        try {
            $layanan->simpanOdontogram($pemeriksaan, ['items' => $items], $request->user());
        } catch (DataTerkunciException $e) {
            return back()->with('galat', $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['odontogram' => $e->getMessage()])->withInput();
        }

        return back()->with('sukses', 'Odontogram disimpan.');
    }

    public function simpanTindakan(Pemeriksaan $pemeriksaan, Request $request, PemeriksaanService $layanan): RedirectResponse
    {
        if (! $this->bolehUbah($pemeriksaan, $request->user())) {
            abort(403);
        }

        $items = $request->input('items', []);
        if (is_string($items)) {
            $items = json_decode($items, true) ?: [];
        }

        try {
            $layanan->simpanTindakan($pemeriksaan, $items, $request->user());
        } catch (DataTerkunciException $e) {
            return back()->with('galat', $e->getMessage());
        } catch (\InvalidArgumentException $e) {
            return back()->withErrors(['tindakan' => $e->getMessage()])->withInput();
        }

        return back()->with('sukses', 'Tindakan disimpan.');
    }

    private function bolehUbah(Pemeriksaan $pemeriksaan, ?User $user): bool
    {
        return $pemeriksaan->bolehDiubahOleh($user);
    }
}
