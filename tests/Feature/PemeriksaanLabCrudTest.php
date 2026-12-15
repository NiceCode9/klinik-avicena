<?php

use App\Models\Master\LoincLab;
use App\Models\Master\ParameterLab;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Snomed;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('master.pemeriksaan_lab', 'pemeriksaan-lab.index', 'Pemeriksaan Lab');
});

function dataPemeriksaan(array $ganti = []): array
{
    return $ganti + [
        'kode' => 'LAB-001',
        'nama' => 'Darah Lengkap',
        'tarif' => '75000',
        'aktif' => '1',
        'parameter' => [
            ['nama_parameter' => 'Hemoglobin', 'satuan' => 'g/dL', 'nilai_rujukan_min' => '12', 'nilai_rujukan_max' => '16'],
            ['nama_parameter' => 'Leukosit', 'satuan' => '10^3/uL', 'nilai_rujukan_min' => '4', 'nilai_rujukan_max' => '10'],
        ],
    ];
}

function buatPemeriksaan(array $ganti = []): PemeriksaanLab
{
    return PemeriksaanLab::create(['kode' => 'LAB-001', 'nama' => 'Darah Lengkap', 'tarif' => 75000] + $ganti);
}

function lampirkanParameter(PemeriksaanLab $pemeriksaan, array $atribut, int $urutan = 1): ParameterLab
{
    $parameter = ParameterLab::create($atribut);
    $pemeriksaan->parameterLab()->attach($parameter->id, ['urutan' => $urutan]);

    return $parameter;
}

test('pengguna dengan hak dapat membuka daftar pemeriksaan lab', function () {
    buatPemeriksaan();

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->get(route('pemeriksaan-lab.index'))
        ->assertOk()
        ->assertSee('Darah Lengkap');
});

test('pengguna tanpa hak ditolak membuka daftar pemeriksaan lab', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->get(route('pemeriksaan-lab.index'))
        ->assertForbidden();
});

test('form tambah dan ubah menampilkan baris parameter', function () {
    $pemeriksaan = buatPemeriksaan();
    lampirkanParameter($pemeriksaan, ['nama_parameter' => 'Hemoglobin', 'satuan' => 'g/dL']);

    $pengguna = penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']);

    $this->actingAs($pengguna)
        ->get(route('pemeriksaan-lab.create'))
        ->assertOk()
        ->assertSee('Tambah Baris');

    $this->actingAs($pengguna)
        ->get(route('pemeriksaan-lab.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('Hemoglobin')
        ->assertSee('nama_parameter', false);
});

test('pengguna dengan hak dapat menambah pemeriksaan beserta parameternya', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->post(route('pemeriksaan-lab.store'), dataPemeriksaan())
        ->assertRedirect(route('pemeriksaan-lab.index'));

    $pemeriksaan = PemeriksaanLab::firstWhere('kode', 'LAB-001');
    expect($pemeriksaan)->not->toBeNull();

    $this->assertDatabaseHas('mtr_parameter_lab', [
        'nama_parameter' => 'Hemoglobin',
        'satuan' => 'g/dL',
    ]);
    $hemoglobin = ParameterLab::firstWhere('nama_parameter', 'Hemoglobin');
    $this->assertDatabaseHas('mtr_pemeriksaan_lab_parameter', [
        'pemeriksaan_lab_id' => $pemeriksaan->id,
        'parameter_lab_id' => $hemoglobin->id,
        'urutan' => 1,
    ]);

    $leukosit = ParameterLab::firstWhere('nama_parameter', 'Leukosit');
    $this->assertDatabaseHas('mtr_pemeriksaan_lab_parameter', [
        'pemeriksaan_lab_id' => $pemeriksaan->id,
        'parameter_lab_id' => $leukosit->id,
        'urutan' => 2,
    ]);
});

test('baris parameter tanpa nama diabaikan', function () {
    $data = dataPemeriksaan();
    $data['parameter'][] = ['nama_parameter' => '', 'satuan' => ''];

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->post(route('pemeriksaan-lab.store'), $data)
        ->assertRedirect(route('pemeriksaan-lab.index'));

    $pemeriksaan = PemeriksaanLab::firstWhere('kode', 'LAB-001');
    expect($pemeriksaan->parameterLab()->count())->toBe(2);
});

test('update menyinkronkan parameter: ubah, tambah, dan lepas baris yang dibuang', function () {
    $pemeriksaan = buatPemeriksaan();
    $hemoglobin = lampirkanParameter($pemeriksaan, ['nama_parameter' => 'Hemoglobin', 'satuan' => 'g/dL'], 1);
    $leukosit = lampirkanParameter($pemeriksaan, ['nama_parameter' => 'Leukosit', 'satuan' => '10^3/uL'], 2);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->put(route('pemeriksaan-lab.update', $pemeriksaan), dataPemeriksaan([
            'parameter' => [
                ['id' => $hemoglobin->id, 'nama_parameter' => 'Hemoglobin (Hb)', 'satuan' => 'g/dL', 'urutan' => 9],
                ['nama_parameter' => 'Trombosit', 'satuan' => '10^3/uL'],
            ],
        ]))
        ->assertRedirect(route('pemeriksaan-lab.index'));

    $this->assertDatabaseHas('mtr_parameter_lab', [
        'id' => $hemoglobin->id,
        'nama_parameter' => 'Hemoglobin (Hb)',
    ]);
    $this->assertDatabaseHas('mtr_pemeriksaan_lab_parameter', [
        'pemeriksaan_lab_id' => $pemeriksaan->id,
        'parameter_lab_id' => $hemoglobin->id,
        'urutan' => 1,
    ]);

    $trombosit = ParameterLab::firstWhere('nama_parameter', 'Trombosit');
    $this->assertDatabaseHas('mtr_pemeriksaan_lab_parameter', [
        'pemeriksaan_lab_id' => $pemeriksaan->id,
        'parameter_lab_id' => $trombosit->id,
        'urutan' => 2,
    ]);

    // Parameter yang dilepas tetap ada di katalog, hanya pivot-nya yang hilang.
    $this->assertDatabaseHas('mtr_parameter_lab', ['id' => $leukosit->id, 'deleted_at' => null]);
    $this->assertDatabaseMissing('mtr_pemeriksaan_lab_parameter', [
        'pemeriksaan_lab_id' => $pemeriksaan->id,
        'parameter_lab_id' => $leukosit->id,
    ]);
});

test('parameter katalog dapat dipakai ulang lewat parameter_ids', function () {
    $sgot = ParameterLab::create(['nama_parameter' => 'SGOT', 'satuan' => 'U/L']);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->post(route('pemeriksaan-lab.store'), dataPemeriksaan([
            'kode' => 'SGOT',
            'nama' => 'SGOT',
            'tarif' => '25000',
            'parameter' => [],
            'parameter_ids' => [$sgot->id],
        ]))
        ->assertRedirect(route('pemeriksaan-lab.index'));

    $panel = PemeriksaanLab::firstWhere('kode', 'SGOT');

    expect($panel->parameterLab()->pluck('mtr_parameter_lab.id')->all())->toBe([$sgot->id])
        ->and(ParameterLab::where('nama_parameter', 'SGOT')->count())->toBe(1);
});

test('satu parameter dapat dipakai dua panel tanpa duplikasi', function () {
    $sgot = ParameterLab::create(['nama_parameter' => 'SGOT', 'satuan' => 'U/L']);
    $fungsiLiver = buatPemeriksaan(['kode' => 'FL', 'nama' => 'Fungsi liver']);
    $fungsiLiver->parameterLab()->attach($sgot->id, ['urutan' => 1]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->post(route('pemeriksaan-lab.store'), dataPemeriksaan([
            'kode' => 'SGOT',
            'nama' => 'SGOT',
            'tarif' => '25000',
            'parameter' => [],
            'parameter_ids' => [$sgot->id],
        ]))
        ->assertRedirect(route('pemeriksaan-lab.index'));

    $tunggal = PemeriksaanLab::firstWhere('kode', 'SGOT');

    expect($fungsiLiver->parameterLab()->pluck('mtr_parameter_lab.id')->all())->toBe([$sgot->id])
        ->and($tunggal->parameterLab()->pluck('mtr_parameter_lab.id')->all())->toBe([$sgot->id])
        ->and(ParameterLab::where('nama_parameter', 'SGOT')->count())->toBe(1);
});

test('kode pemeriksaan wajib, unik, dan tarif tidak boleh negatif', function () {
    buatPemeriksaan();
    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']));

    $this->post(route('pemeriksaan-lab.store'), dataPemeriksaan(['kode' => '', 'nama' => '']))
        ->assertSessionHasErrors(['kode', 'nama']);

    $this->post(route('pemeriksaan-lab.store'), dataPemeriksaan())
        ->assertSessionHasErrors('kode');

    $this->post(route('pemeriksaan-lab.store'), dataPemeriksaan(['kode' => 'LAB-002', 'tarif' => '-1']))
        ->assertSessionHasErrors('tarif');
});

test('pemeriksaan wajib punya minimal satu parameter bernama', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->post(route('pemeriksaan-lab.store'), dataPemeriksaan(['parameter' => []]))
        ->assertSessionHasErrors('parameter');
});

test('nama parameter tidak boleh kembar dalam satu pemeriksaan', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->post(route('pemeriksaan-lab.store'), dataPemeriksaan([
            'parameter' => [
                ['nama_parameter' => 'Hemoglobin'],
                ['nama_parameter' => 'Hemoglobin'],
            ],
        ]))
        ->assertSessionHasErrors('parameter');
});

test('nilai rujukan maksimum tidak boleh lebih kecil dari minimum', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->post(route('pemeriksaan-lab.store'), dataPemeriksaan([
            'parameter' => [
                ['nama_parameter' => 'Hemoglobin', 'nilai_rujukan_min' => '16', 'nilai_rujukan_max' => '12'],
            ],
        ]))
        ->assertSessionHasErrors('parameter.0.nilai_rujukan_max');
});

test('pengguna dengan hak dapat menghapus pemeriksaan (soft delete) tanpa menghapus parameter', function () {
    $pemeriksaan = buatPemeriksaan();
    $parameter = lampirkanParameter($pemeriksaan, ['nama_parameter' => 'Hemoglobin'], 1);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->delete(route('pemeriksaan-lab.destroy', $pemeriksaan))
        ->assertRedirect(route('pemeriksaan-lab.index'));

    $this->assertSoftDeleted('mtr_pemeriksaan_lab', ['id' => $pemeriksaan->id]);
    $this->assertDatabaseHas('mtr_parameter_lab', ['id' => $parameter->id, 'deleted_at' => null]);
    $this->assertDatabaseMissing('mtr_pemeriksaan_lab_parameter', [
        'pemeriksaan_lab_id' => $pemeriksaan->id,
        'parameter_lab_id' => $parameter->id,
    ]);
});

test('kolom LOINC, spesimen, UCUM, dan jenis nilai tersimpan', function () {
    $loincLab = fn (string $code, string $display, string $nama) => LoincLab::create([
        'kategori' => 'Hematologi',
        'nama_pemeriksaan' => $nama,
        'permintaan_hasil' => 'Permintaan & Hasil',
        'code' => $code,
        'display' => $display,
        'timing' => 'Pt',
        'code_of_system' => 'http://loinc.org',
        'version_first_released' => '1.0',
        'version_last_released' => '1.0',
    ]);
    $loincLab('58410-2', 'CBC panel', 'Panel CBC');
    $loincLab('718-7', 'Hemoglobin', 'Hemoglobin');
    $loincLab('6690-2', 'Leukocytes', 'Leukosit');
    Snomed::create(['concept_id' => '119297000', 'term' => 'Blood specimen']);

    $data = dataPemeriksaan([
        'kode_loinc' => '58410-2',
        'nama_loinc' => 'CBC panel',
        'kode_spesimen' => '119297000',
        'nama_spesimen' => 'Blood specimen',
        'parameter' => [
            [
                'nama_parameter' => 'Hemoglobin',
                'kode_loinc' => '718-7',
                'nama_loinc' => 'Hemoglobin',
                'satuan' => 'g/dL',
                'satuan_ucum' => 'g/dL',
                'jenis_nilai' => 'numerik',
            ],
            [
                'nama_parameter' => 'Leukosit',
                'kode_loinc' => '6690-2',
                'nama_loinc' => 'Leukocytes',
                'satuan' => '10^3/uL',
                'satuan_ucum' => '10*3/uL',
                'jenis_nilai' => 'numerik',
            ],
        ],
    ]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->post(route('pemeriksaan-lab.store'), $data)
        ->assertRedirect(route('pemeriksaan-lab.index'));

    $pemeriksaan = PemeriksaanLab::firstWhere('kode', 'LAB-001');

    $this->assertDatabaseHas('mtr_pemeriksaan_lab', [
        'id' => $pemeriksaan->id,
        'kode_loinc' => '58410-2',
        'nama_loinc' => 'CBC panel',
        'kode_spesimen' => '119297000',
        'nama_spesimen' => 'Blood specimen',
    ]);

    $hemoglobin = ParameterLab::firstWhere('nama_parameter', 'Hemoglobin');
    $this->assertDatabaseHas('mtr_parameter_lab', [
        'id' => $hemoglobin->id,
        'kode_loinc' => '718-7',
        'satuan_ucum' => 'g/dL',
        'jenis_nilai' => 'numerik',
    ]);
    $this->assertDatabaseHas('mtr_pemeriksaan_lab_parameter', [
        'pemeriksaan_lab_id' => $pemeriksaan->id,
        'parameter_lab_id' => $hemoglobin->id,
    ]);
});

test('kode spesimen non-specimen ditolak meski konsepnya ada', function () {
    Snomed::create(['concept_id' => '162550003', 'term' => 'Regularly eats 3 meals/day (finding)']);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->post(route('pemeriksaan-lab.store'), dataPemeriksaan([
            'kode_spesimen' => '162550003',
            'nama_spesimen' => 'Regularly eats 3 meals/day (finding)',
        ]))
        ->assertSessionHasErrors('kode_spesimen');
});

test('panel lama dengan kode spesimen non-specimen boleh disimpan ulang tanpa mengubah kodenya', function () {
    Snomed::create(['concept_id' => '162550003', 'term' => 'Regularly eats 3 meals/day (finding)']);
    Snomed::create(['concept_id' => '999002', 'term' => 'Contoh konsep lain']);
    $panel = PemeriksaanLab::create([
        'kode' => 'LAB-001',
        'nama' => 'Darah Lengkap',
        'kode_spesimen' => '162550003',
        'nama_spesimen' => 'Regularly eats 3 meals/day (finding)',
        'tarif' => 75000,
    ]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->put(route('pemeriksaan-lab.update', $panel), dataPemeriksaan([
            'tarif' => '80000',
            'kode_spesimen' => '162550003',
            'nama_spesimen' => 'Regularly eats 3 meals/day (finding)',
        ]))
        ->assertRedirect(route('pemeriksaan-lab.index'));

    expect($panel->fresh()->tarif)->toBe('80000.00')
        ->and($panel->fresh()->kode_spesimen)->toBe('162550003');

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->put(route('pemeriksaan-lab.update', $panel), dataPemeriksaan([
            'kode_spesimen' => '999002',
            'nama_spesimen' => 'Contoh konsep lain',
        ]))
        ->assertSessionHasErrors('kode_spesimen');
});

test('urutan pivot mengikuti urutan kirim baris meski indeks tidak berurutan', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->post(route('pemeriksaan-lab.store'), dataPemeriksaan([
            'parameter' => [
                5 => ['nama_parameter' => 'Pertama Dikirim', 'satuan' => 'g/dL', 'nilai_rujukan_min' => '1', 'nilai_rujukan_max' => '2'],
                2 => ['nama_parameter' => 'Kedua Dikirim', 'satuan' => 'g/dL', 'nilai_rujukan_min' => '1', 'nilai_rujukan_max' => '2'],
            ],
        ]))
        ->assertRedirect(route('pemeriksaan-lab.index'));

    $panel = PemeriksaanLab::where('kode', 'LAB-001')->firstOrFail();
    $urutan = $panel->parameterLab()->pluck('urutan', 'nama_parameter');

    expect((int) $urutan['Pertama Dikirim'])->toBe(1)
        ->and((int) $urutan['Kedua Dikirim'])->toBe(2);
});

test('parameter baru mewarisi bidang panel bila tidak dikirim', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->post(route('pemeriksaan-lab.store'), dataPemeriksaan([
            'bidang' => 'HEMATOLOGI',
            'parameter' => [
                ['nama_parameter' => 'Hemoglobin', 'satuan' => 'g/dL', 'nilai_rujukan_min' => '12', 'nilai_rujukan_max' => '16'],
            ],
        ]))
        ->assertRedirect(route('pemeriksaan-lab.index'));

    $this->assertDatabaseHas('mtr_parameter_lab', [
        'nama_parameter' => 'Hemoglobin',
        'bidang' => 'HEMATOLOGI',
    ]);
});

test('kode LOINC dan SNOMED yang tidak ada di referensi ditolak', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab']))
        ->post(route('pemeriksaan-lab.store'), dataPemeriksaan([
            'kode_loinc' => '9999-9',
            'kode_spesimen' => '999999',
            'parameter' => [
                ['nama_parameter' => 'Hemoglobin', 'kode_loinc' => '888-8'],
            ],
        ]))
        ->assertSessionHasErrors(['kode_loinc', 'kode_spesimen', 'parameter.0.kode_loinc']);
});

test('field kode dan nama LOINC SNOMED nonaktif dengan pembawa hidden di halaman edit', function () {
    buatMenu('satusehat.pemetaan', 'satusehat-pemetaan.index', 'Pemetaan Terminologi');

    $pemeriksaan = buatPemeriksaan();
    lampirkanParameter($pemeriksaan, ['nama_parameter' => 'Hemoglobin']);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.pemeriksaan_lab', 'satusehat.pemetaan']))
        ->get(route('pemeriksaan-lab.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('id="kode_loinc" name="kode_loinc" maxlength="20" disabled', false)
        ->assertSee('id="nama_loinc" name="nama_loinc" maxlength="255" disabled', false)
        ->assertSee('id="kode_spesimen" name="kode_spesimen" maxlength="30" disabled', false)
        ->assertSee('id="nama_spesimen" name="nama_spesimen" maxlength="100" disabled', false)
        ->assertSee('<input type="hidden" name="kode_loinc"', false)
        ->assertSee('<input type="hidden" name="nama_loinc"', false)
        ->assertSee('<input type="hidden" name="kode_spesimen"', false)
        ->assertSee('<input type="hidden" name="nama_spesimen"', false)
        ->assertSee('name="parameter[0][kode_loinc]" maxlength="20" disabled', false)
        ->assertSee('<input type="hidden" name="parameter[0][kode_loinc]"', false)
        ->assertSee('id="terminologi-tabel"', false)
        ->assertSee('hapus-terminologi', false)
        ->assertSee('geser-naik', false)
        ->assertSee('geser-turun', false)
        ->assertSee('data-sistem="specimen"', false);
});
