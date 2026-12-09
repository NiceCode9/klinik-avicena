<?php

use App\Models\Master\Dokter;
use App\Services\NikHasher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('perintah hash ulang memperbarui nik_hash dokter', function () {
    $dokter = Dokter::create([
        'nama' => 'dr. Uji',
        'tarif_konsultasi' => 0,
        'nik' => '3273010101010001',
    ]);

    DB::table('mtr_dokter')->where('id', $dokter->id)->update([
        'nik_hash' => hash_hmac('sha256', '3273010101010001', 'kunci-lama'),
    ]);

    $this->artisan('dokter:hash-ulang-nik')->assertSuccessful();

    expect(Dokter::find($dokter->id)->nik_hash)
        ->toBe(NikHasher::hash('3273010101010001'));
});
