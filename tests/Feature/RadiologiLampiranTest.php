<?php

use App\Models\Master\Radiologi as MasterRadiologi;
use App\Models\Rad\Lampiran;
use App\Models\Rad\Permintaan;
use App\Models\Rad\PermintaanDetail;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Rad\RadiologiService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('rad.hasil', 'radiologi-hasil.index', 'Hasil Radiologi');
    Storage::fake('radiologi');
});

/**
 * @return array{Permintaan, PermintaanDetail}
 */
function buatDetailRadiologiLampiran(bool $dikunci = false): array
{
    $permintaan = Permintaan::factory()->create(['dikunci' => $dikunci, 'status' => $dikunci ? 'selesai' : 'diproses']);
    $rad = MasterRadiologi::firstOrCreate(['kode' => 'RAD01'], ['nama' => 'Thorax PA', 'harga_umum' => 85000, 'aktif' => true]);
    $detail = PermintaanDetail::create([
        'permintaan_id' => $permintaan->id,
        'radiologi_id' => $rad->id,
        'tarif' => 85000,
    ]);

    return [$permintaan, $detail];
}

test('unggah pdf tersimpan privat dan dapat diunduh berizin', function () {
    [$permintaan, $detail] = buatDetailRadiologiLampiran();
    $user = penggunaDenganIzin(['rad.hasil']);

    $lampiran = app(RadiologiService::class)->tambahLampiran(
        $detail,
        UploadedFile::fake()->create('hasil thorax.pdf', 120, 'application/pdf'),
        $user,
    );

    expect($lampiran)->toBeInstanceOf(Lampiran::class)
        ->and($lampiran->nama_asli)->toBe('hasil thorax.pdf')
        ->and($lampiran->mime)->toBe('application/pdf');
    Storage::disk('radiologi')->assertExists($lampiran->path);

    $this->actingAs($user)
        ->get(route('radiologi-hasil.lampiran.download', [$permintaan, $detail, $lampiran]))
        ->assertOk();

    $this->assertDatabaseHas('sys_log_aktivitas', [
        'pengguna_id' => $user->id,
        'aksi' => 'unduh_lampiran_radiologi',
        'nama_tabel' => 'rad_lampiran',
        'data_id' => $lampiran->id,
    ]);
});

test('unggah format exe dan berkas lebih dari 10MB ditolak', function () {
    [$permintaan, $detail] = buatDetailRadiologiLampiran();
    $user = penggunaDenganIzin(['rad.hasil']);

    $this->actingAs($user)
        ->post(route('radiologi-hasil.lampiran.store', [$permintaan, $detail]), [
            'berkas' => UploadedFile::fake()->create('jahat.exe', 10, 'application/octet-stream'),
        ])
        ->assertSessionHasErrors('berkas');

    $this->actingAs($user)
        ->post(route('radiologi-hasil.lampiran.store', [$permintaan, $detail]), [
            'berkas' => UploadedFile::fake()->create('besar.pdf', 11 * 1024, 'application/pdf'),
        ])
        ->assertSessionHasErrors('berkas');

    expect(Lampiran::count())->toBe(0);
});

test('lampiran tidak dapat ditambah atau dihapus setelah kunci', function () {
    [, $detailTerkunci] = buatDetailRadiologiLampiran(dikunci: true);
    $user = penggunaDenganIzin(['rad.hasil']);

    expect(fn () => app(RadiologiService::class)->tambahLampiran(
        $detailTerkunci,
        UploadedFile::fake()->create('hasil.pdf', 10, 'application/pdf'),
        $user,
    ))->toThrow(DataTerkunciException::class);

    [, $detail] = buatDetailRadiologiLampiran();
    $lampiran = app(RadiologiService::class)->tambahLampiran(
        $detail,
        UploadedFile::fake()->create('hasil.pdf', 10, 'application/pdf'),
        $user,
    );
    $detail->permintaan->update(['dikunci' => true]);

    expect(fn () => app(RadiologiService::class)->hapusLampiran($lampiran, $user))
        ->toThrow(DataTerkunciException::class);

    $this->assertDatabaseHas('rad_lampiran', ['id' => $lampiran->id]);
});

test('hapus lampiran sebelum kunci menghapus baris dan berkas', function () {
    [, $detail] = buatDetailRadiologiLampiran();
    $user = penggunaDenganIzin(['rad.hasil']);

    $lampiran = app(RadiologiService::class)->tambahLampiran(
        $detail,
        UploadedFile::fake()->create('hasil.pdf', 10, 'application/pdf'),
        $user,
    );
    $path = $lampiran->path;

    app(RadiologiService::class)->hapusLampiran($lampiran, $user);

    $this->assertDatabaseMissing('rad_lampiran', ['id' => $lampiran->id]);
    Storage::disk('radiologi')->assertMissing($path);
});

test('unduh tanpa izin lihat ditolak', function () {
    [$permintaan, $detail] = buatDetailRadiologiLampiran();
    $pemilik = penggunaDenganIzin(['rad.hasil']);
    $lampiran = app(RadiologiService::class)->tambahLampiran(
        $detail,
        UploadedFile::fake()->create('hasil.pdf', 10, 'application/pdf'),
        $pemilik,
    );
    $orangLain = penggunaDenganIzin(['dasbor']);

    $this->actingAs($orangLain)
        ->get(route('radiologi-hasil.lampiran.download', [$permintaan, $detail, $lampiran]))
        ->assertForbidden();
});
