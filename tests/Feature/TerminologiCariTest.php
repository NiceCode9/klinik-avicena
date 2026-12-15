<?php

use App\Models\Master\LoincLab;
use App\Models\Master\Snomed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('satusehat.pemetaan', 'satusehat-pemetaan.index', 'Pemetaan Terminologi');
});

function buatLoincLabTerminologi(array $data): LoincLab
{
    return LoincLab::create(array_merge([
        'kategori' => 'Kimia klinik',
        'nama_pemeriksaan' => 'Hemoglobin',
        'permintaan_hasil' => 'Permintaan & Hasil',
        'code' => '718-7',
        'display' => 'Hemoglobin [Mass/volume] in Blood',
        'timing' => 'Pt',
        'code_of_system' => 'http://loinc.org',
        'version_first_released' => '1.0',
        'version_last_released' => '1.0',
    ], $data));
}

function muatTabelTerminologi($test, string $sistem, string $search = ''): TestResponse
{
    $kolom = $sistem === 'loinc'
        ? ['id', 'kategori', 'nama_pemeriksaan', 'permintaan_hasil', 'spesimen', 'tipe_hasil', 'satuan', 'metode_analisis', 'code', 'display', 'component', 'property', 'timing', 'system', 'scale', 'method', 'unit_of_measure', 'code_of_system', 'version_first_released', 'version_last_released']
        : ['id', 'concept_id', 'term', 'prop'];

    $params = [
        'sistem' => $sistem,
        'draw' => 1,
        'start' => 0,
        'length' => 10,
        'search' => ['value' => $search, 'regex' => 'false'],
        'columns' => array_merge(
            [['data' => 'id', 'name' => 'id', 'searchable' => 'false', 'orderable' => 'false']],
            array_map(fn ($nama) => ['data' => $nama, 'name' => $nama, 'searchable' => 'true', 'orderable' => 'true'], $kolom),
        ),
    ];

    return $test->getJson(route('satusehat-terminologi.cari').'?'.http_build_query($params));
}

test('tabel loinc server-side hanya berisi baris LOINC dan terfilter pencarian', function () {
    buatLoincLabTerminologi([]);
    buatLoincLabTerminologi(['code' => '718-8', 'display' => 'Hemoglobin A', 'nama_pemeriksaan' => 'Hemoglobin A']);
    buatLoincLabTerminologi([
        'code' => 'X099080',
        'display' => 'Titer [Titer] in Serum',
        'nama_pemeriksaan' => 'Hemoglobin examination',
        'code_of_system' => 'http://terminology.kemkes.go.id/CodeSystem/examination',
    ]);

    $user = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    muatTabelTerminologi($this->actingAs($user), 'loinc')
        ->assertOk()
        ->assertJsonPath('recordsTotal', 2)
        ->assertJsonPath('recordsFiltered', 2)
        ->assertJsonFragment(['code' => '718-7', 'nama_pemeriksaan' => 'Hemoglobin'])
        ->assertJsonMissing(['code' => 'X099080']);

    muatTabelTerminologi($this->actingAs($user), 'loinc', '718-8')
        ->assertOk()
        ->assertJsonPath('recordsFiltered', 1)
        ->assertJsonFragment(['code' => '718-8']);
});

test('tabel snomed server-side mencari semua sinonim per konsep', function () {
    Snomed::create(['concept_id' => '119297000', 'term' => 'Blood specimen']);
    Snomed::create(['concept_id' => '119297000', 'term' => 'Blood specimen NOS']);
    Snomed::create(['concept_id' => '122575003', 'term' => 'Urine specimen']);

    $user = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    muatTabelTerminologi($this->actingAs($user), 'snomed', 'blood')
        ->assertOk()
        ->assertJsonPath('recordsTotal', 3)
        ->assertJsonPath('recordsFiltered', 2)
        ->assertJsonFragment(['concept_id' => '119297000', 'term' => 'Blood specimen NOS']);
});

test('sistem specimen hanya mengembalikan konsep specimen', function () {
    Snomed::create(['concept_id' => '119297000', 'term' => 'Blood specimen']);
    Snomed::create(['concept_id' => '162550003', 'term' => 'Regularly eats 3 meals/day (finding)']);

    $user = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    muatTabelTerminologi($this->actingAs($user), 'specimen')
        ->assertOk()
        ->assertJsonPath('recordsTotal', 1)
        ->assertJsonFragment(['concept_id' => '119297000', 'term' => 'Blood specimen'])
        ->assertJsonMissing(['concept_id' => '162550003']);
});

test('sistem harus dikenal', function () {
    $user = penggunaDenganIzin(['dasbor', 'satusehat.pemetaan']);

    muatTabelTerminologi($this->actingAs($user), 'xxx')
        ->assertUnprocessable();
});

test('pengguna tanpa izin pemetaan ditolak', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->getJson(route('satusehat-terminologi.cari', ['sistem' => 'loinc', 'draw' => 1, 'start' => 0, 'length' => 10]))
        ->assertForbidden();
});
