<?php

namespace Database\Seeders;

use App\Models\Master\Dokter;
use App\Models\Master\Nakes;
use App\Models\Master\Poli;
use App\Models\Sys\Peran;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Akun production untuk dokter dan staf bernama asli dari klinik.
 * Jalankan manual setelah DataAwalSeeder:
 * php artisan db:seed --class=PenggunaProduksiSeeder
 *
 * Kata sandi awal default "password" untuk semua akun; pengguna wajib
 * menggantinya setelah login pertama. Boleh ditimpa lewat .env:
 * PENGGUNA_PRODUKSI_PASSWORD (bersama) atau PENGGUNA_<NAMA>_PASSWORD
 * (per akun, mis. PENGGUNA_AYU_PASSWORD, PENGGUNA_DOKTER_GHOFIR_PASSWORD).
 */
class PenggunaProduksiSeeder extends Seeder
{
    public function run(): void
    {
        $akun = [
            'dokter.ghofir' => ['peran' => 'dokter', 'nama' => 'dr. Abdul Ghofir, Sp. PD., M. MR', 'nakes' => null],
        ];

        foreach ([
            'perawat' => ['neni', 'eva', 'dian', 'lilip'],
            'petugas_lab' => ['ayu', 'dwi', 'mia', 'laila'],
            'apoteker' => ['yuyun', 'ira', 'eka', 'titus', 'anis'],
        ] as $peranStaf => $daftarNama) {
            foreach ($daftarNama as $namaStaf) {
                $akun[$namaStaf] = ['peran' => $peranStaf, 'nama' => ucfirst($namaStaf), 'nakes' => $peranStaf];
            }
        }

        DB::transaction(function () use ($akun) {
            $peran = [];

            foreach ([
                'admin' => 'Administrator sistem',
                'resepsionis' => 'Pendaftaran pasien',
                'perawat' => 'Perawat',
                'dokter' => 'Dokter',
                'petugas_lab' => 'Petugas laboratorium',
                'apoteker' => 'Apoteker / petugas farmasi',
                'kasir' => 'Kasir',
            ] as $nama => $keterangan) {
                $peran[$nama] = Peran::firstOrCreate(
                    ['nama' => $nama],
                    ['keterangan' => $keterangan],
                );
            }

            $this->call(HakAksesAwalSeeder::class);

            $poli = Poli::firstOrCreate(
                ['kode' => 'INT'],
                ['nama' => 'Poli Penyakit Dalam', 'aktif' => true],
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

            $baris = [];

            foreach ($akun as $username => $data) {
                $user = User::updateOrCreate(
                    ['username' => $username],
                    [
                        'nama' => $data['nama'],
                        'email' => $username.'@klinik.local',
                        'password' => $this->kataSandi($username),
                        'peran_id' => $peran[$data['peran']]->id,
                        'dokter_id' => $username === 'dokter.ghofir' ? $dokter->id : null,
                        'aktif' => true,
                    ],
                );

                if ($data['nakes'] !== null) {
                    $this->tautkanNakes($user, $data['nakes']);
                }

                $baris[] = [$username, $data['peran']];
            }

            $this->command?->info('Akun production siap. Kata sandi awal "password" (atau dari .env bila diisi) — wajib diganti pengguna setelah login pertama.');
            $this->command?->table(['Username', 'Peran'], $baris);
        });
    }

    private function kataSandi(string $username): string
    {
        $kunci = 'PENGGUNA_'.strtoupper(str_replace('.', '_', $username)).'_PASSWORD';
        $sandi = trim((string) env($kunci, env('PENGGUNA_PRODUKSI_PASSWORD', 'password')));

        return $sandi !== '' ? $sandi : 'password';
    }

    private function tautkanNakes(User $user, string $jenis): void
    {
        $nakes = Nakes::where('pengguna_id', $user->id)->first() ?? new Nakes;

        $nakes->fill([
            'nama' => $nakes->nama ?: $user->nama,
            'jenis' => $jenis,
            'pengguna_id' => $user->id,
            'aktif' => true,
        ]);
        $nakes->save();
    }
}
