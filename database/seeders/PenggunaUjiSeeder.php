<?php

namespace Database\Seeders;

use App\Models\Master\Dokter;
use App\Models\Master\Nakes;
use App\Models\Master\Poli;
use App\Models\Sys\HakAkses;
use App\Models\Sys\Menu;
use App\Models\Sys\Peran;
use App\Models\User;
use App\Services\IzinService;
use Illuminate\Database\Seeder;

/**
 * Akun uji untuk setiap peran. Jalankan manual:
 * php artisan db:seed --class=PenggunaUjiSeeder
 *
 * Hanya untuk lokal/testing; diblokir di production.
 * Akun: <peran>.uji / password, kecuali dokter: dokter.ghofir (dr. Ghofir asli).
 */
class PenggunaUjiSeeder extends Seeder
{
    public const KATA_SANDI = 'password';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('PenggunaUjiSeeder tidak boleh dijalankan di production.');

            return;
        }

        $daftarPeran = [
            'admin' => 'Administrator Uji',
            'resepsionis' => 'Resepsionis Uji',
            'perawat' => 'Perawat Uji',
            'dokter' => 'Dokter Uji',
            'petugas_lab' => 'Petugas Lab Uji',
            'apoteker' => 'Apoteker Uji',
            'kasir' => 'Kasir Uji',
        ];

        /** @var array<string, Peran> $peran */
        $peran = [];

        foreach ($daftarPeran as $nama => $keterangan) {
            $peran[$nama] = Peran::firstOrCreate(
                ['nama' => $nama],
                ['keterangan' => $keterangan],
            );
        }

        // Hak akses standar untuk peran yang sudah ada di proyek.
        $this->call(HakAksesAwalSeeder::class);

        // Peran kasir sengaja tidak dipakai di produksi (D37), tetapi
        // dibuka untuk testing pembayaran.
        $this->beriHakKasir($peran['kasir']);

        $poli = Poli::firstOrCreate(
            ['kode' => 'INT'],
            ['nama' => 'Poli Umum', 'aktif' => true],
        );

        $dokter = Dokter::firstOrCreate(
            ['ihs_practitioner_id' => '10018679438'],
            [
                'nama' => 'dr. Abdul Ghofir, Sp. PD., M. MR',
                'spesialisasi' => 'Penyakit Dalam',
                'poli_id' => $poli->id,
                'tarif_konsultasi' => 0,
                'aktif' => true,
            ],
        );

        $akun = [
            'admin.uji' => ['peran' => 'admin', 'nama' => 'Administrator Uji', 'dokter' => null, 'nakes' => null],
            'resepsionis.uji' => ['peran' => 'resepsionis', 'nama' => 'Resepsionis Uji', 'dokter' => null, 'nakes' => null],
            'perawat.uji' => ['peran' => 'perawat', 'nama' => 'Perawat Uji', 'dokter' => null, 'nakes' => 'perawat'],
            'dokter.ghofir' => ['peran' => 'dokter', 'nama' => $dokter->nama, 'dokter' => $dokter->id, 'nakes' => null],
            'petugas_lab.uji' => ['peran' => 'petugas_lab', 'nama' => 'Petugas Lab Uji', 'dokter' => null, 'nakes' => 'petugas_lab'],
            'apoteker.uji' => ['peran' => 'apoteker', 'nama' => 'Apoteker Uji', 'dokter' => null, 'nakes' => 'apoteker'],
            'kasir.uji' => ['peran' => 'kasir', 'nama' => 'Kasir Uji', 'dokter' => null, 'nakes' => null],
        ];

        $baris = [];

        foreach ($akun as $username => $data) {
            $user = User::updateOrCreate(
                ['username' => $username],
                [
                    'nama' => $data['nama'],
                    'email' => $username.'@uji.local',
                    'password' => self::KATA_SANDI,
                    'peran_id' => $peran[$data['peran']]->id,
                    'dokter_id' => $data['dokter'],
                    'aktif' => true,
                ],
            );

            if ($data['nakes'] !== null) {
                $this->tautkanNakes($user, $data['nakes']);
            }

            $baris[] = [$username, $data['peran'], self::KATA_SANDI];
        }

        $this->command?->info('Akun uji siap. Hanya untuk lokal/testing.');
        $this->command?->table(['Username', 'Peran', 'Kata sandi'], $baris);
    }

    private function tautkanNakes(User $user, string $jenis): void
    {
        $nakes = Nakes::where('pengguna_id', $user->id)->first()
            ?? Nakes::where('jenis', $jenis)
                ->whereNull('pengguna_id')
                ->whereNotNull('ihs_practitioner_id')
                ->first()
            ?? new Nakes;

        $nakes->fill([
            'nama' => $nakes->nama ?: $user->nama,
            'jenis' => $jenis,
            'pengguna_id' => $user->id,
            'aktif' => true,
        ]);
        $nakes->save();
    }

    private function beriHakKasir(Peran $peran): void
    {
        $hak = [
            'dasbor' => 'L',
            'apotek.kasir' => 'LTU',
            'lab.kasir' => 'LTU',
            'apotek.shift' => 'L',
            'lab.shift' => 'L',
        ];

        foreach ($hak as $kode => $huruf) {
            $menu = Menu::where('kode', $kode)->first();

            if (! $menu) {
                continue;
            }

            HakAkses::updateOrCreate(
                ['peran_id' => $peran->id, 'menu_id' => $menu->id],
                [
                    'bisa_lihat' => str_contains($huruf, 'L'),
                    'bisa_tambah' => str_contains($huruf, 'T'),
                    'bisa_ubah' => str_contains($huruf, 'U'),
                    'bisa_hapus' => str_contains($huruf, 'H'),
                ],
            );
        }

        IzinService::lupakan($peran->id);
    }
}
