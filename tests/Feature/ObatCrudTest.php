<?php

use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    buatMenu('dasbor', 'dashboard', 'Dasbor');
    buatMenu('master.obat', 'obat.index', 'Obat');
});

function dataObat(Satuan $satuan, array $ganti = []): array
{
    return $ganti + [
        'kode' => 'OBT-001',
        'nama' => 'Paracetamol 500 mg',
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'margin_persen' => '10',
        'stok_minimum' => '20',
        'aktif' => '1',
    ];
}

test('pengguna dengan hak dapat membuka daftar obat', function () {
    $satuan = Satuan::create(['nama' => 'Tablet']);
    Obat::create(['kode' => 'OBT-001', 'nama' => 'Paracetamol 500 mg', 'satuan_id' => $satuan->id]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.obat']))
        ->get(route('obat.index'))
        ->assertOk()
        ->assertSee('Paracetamol 500 mg');
});

test('pengguna tanpa hak ditolak membuka daftar obat', function () {
    $this->actingAs(penggunaDenganIzin(['dasbor']))
        ->get(route('obat.index'))
        ->assertForbidden();
});

test('pengguna dengan hak dapat menambah obat', function () {
    $satuan = Satuan::create(['nama' => 'Tablet']);
    $kategori = KategoriObat::create(['nama' => 'Analgesik']);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.obat']))
        ->post(route('obat.store'), dataObat($satuan, [
            'kategori_obat_id' => $kategori->id,
            'golongan' => 'keras',
            'kode_kfa' => '93000001',
        ]))
        ->assertRedirect(route('obat.index'));

    $this->assertDatabaseHas('mtr_obat', [
        'kode' => 'OBT-001',
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => 'keras',
        'kode_kfa' => '93000001',
    ]);
});

test('kode obat wajib dan unik', function () {
    $satuan = Satuan::create(['nama' => 'Tablet']);
    Obat::create(['kode' => 'OBT-001', 'nama' => 'Paracetamol 500 mg', 'satuan_id' => $satuan->id]);
    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.obat']));

    $this->post(route('obat.store'), dataObat($satuan, ['kode' => '']))
        ->assertSessionHasErrors('kode');

    $this->post(route('obat.store'), dataObat($satuan))
        ->assertSessionHasErrors('kode');
});

test('satuan wajib ada dan golongan harus salah satu pilihan', function () {
    $satuan = Satuan::create(['nama' => 'Tablet']);
    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.obat']));

    $this->post(route('obat.store'), dataObat($satuan, ['satuan_id' => 999999]))
        ->assertSessionHasErrors('satuan_id');

    $this->post(route('obat.store'), dataObat($satuan, ['golongan' => 'terlarang']))
        ->assertSessionHasErrors('golongan');

    $this->post(route('obat.store'), dataObat($satuan, ['kategori_obat_id' => 999999]))
        ->assertSessionHasErrors('kategori_obat_id');
});

test('pengguna dengan hak dapat mengubah obat', function () {
    $satuan = Satuan::create(['nama' => 'Tablet']);
    $obat = Obat::create(['kode' => 'OBT-001', 'nama' => 'Paracetamol 500 mg', 'satuan_id' => $satuan->id]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.obat']))
        ->put(route('obat.update', $obat), dataObat($satuan, [
            'nama' => 'Paracetamol 650 mg',
        ]))
        ->assertRedirect(route('obat.index'));

    $this->assertDatabaseHas('mtr_obat', [
        'id' => $obat->id,
        'nama' => 'Paracetamol 650 mg',
    ]);
});

test('pengguna dengan hak dapat menghapus obat (soft delete)', function () {
    $satuan = Satuan::create(['nama' => 'Tablet']);
    $obat = Obat::create(['kode' => 'OBT-001', 'nama' => 'Paracetamol 500 mg', 'satuan_id' => $satuan->id]);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.obat']))
        ->delete(route('obat.destroy', $obat))
        ->assertRedirect(route('obat.index'));

    $this->assertSoftDeleted('mtr_obat', ['id' => $obat->id]);
});

test('margin 0 dan 100 diterima', function () {
    $satuan = Satuan::create(['nama' => 'Tablet']);
    $pengguna = penggunaDenganIzin(['dasbor', 'master.obat']);

    $this->actingAs($pengguna)
        ->post(route('obat.store'), dataObat($satuan, ['kode' => 'OBT-000', 'margin_persen' => '0']))
        ->assertRedirect(route('obat.index'));

    $this->actingAs($pengguna)
        ->post(route('obat.store'), dataObat($satuan, ['kode' => 'OBT-100', 'margin_persen' => '100']))
        ->assertRedirect(route('obat.index'));

    expect(Obat::where('kode', 'OBT-000')->value('margin_persen'))->toBe('0.00')
        ->and(Obat::where('kode', 'OBT-100')->value('margin_persen'))->toBe('100.00');
});

test('margin wajib dan harus di antara 0 sampai 100', function () {
    $satuan = Satuan::create(['nama' => 'Tablet']);
    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.obat']));

    $this->post(route('obat.store'), dataObat($satuan, ['margin_persen' => '-0.01']))
        ->assertSessionHasErrors('margin_persen');
    $this->post(route('obat.store'), dataObat($satuan, ['margin_persen' => '100.01']))
        ->assertSessionHasErrors('margin_persen');
    $this->post(route('obat.store'), dataObat($satuan, ['margin_persen' => '']))
        ->assertSessionHasErrors('margin_persen');

    expect(Obat::count())->toBe(0);
});

test('obat lama tanpa margin tetap valid dan tampil di daftar', function () {
    $satuan = Satuan::create(['nama' => 'Tablet']);
    $obat = Obat::create(['kode' => 'OBT-LEGACY', 'nama' => 'Obat Lama', 'satuan_id' => $satuan->id]);

    expect($obat->fresh()->margin_persen)->toBeNull();

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.obat']))
        ->get(route('obat.index'))
        ->assertOk()
        ->assertSee('Obat Lama');
});

test('kolom pemetaan KFA tersimpan', function () {
    $satuan = Satuan::create(['nama' => 'Tablet']);

    $this->actingAs(penggunaDenganIzin(['dasbor', 'master.obat']))
        ->post(route('obat.store'), dataObat($satuan, [
            'kode_kfa' => '93000001',
            'kode_kfa_virtual' => '91000001',
            'nama_kfa' => 'Paracetamol 500 mg',
            'kode_bentuk_sediaan' => 'TAB',
            'nama_bentuk_sediaan' => 'Tablet',
        ]))
        ->assertRedirect(route('obat.index'));

    $this->assertDatabaseHas('mtr_obat', [
        'kode' => 'OBT-001',
        'kode_kfa' => '93000001',
        'kode_kfa_virtual' => '91000001',
        'nama_kfa' => 'Paracetamol 500 mg',
        'kode_bentuk_sediaan' => 'TAB',
        'nama_bentuk_sediaan' => 'Tablet',
    ]);
});
