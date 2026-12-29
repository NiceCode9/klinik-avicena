<?php

namespace Database\Factories\Rad;

use App\Models\Rad\Permintaan;
use App\Models\Registrasi\Kunjungan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Permintaan>
 */
class PermintaanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'no_permintaan' => 'RD-'.fake()->unique()->numerify('######'),
            'kunjungan_id' => Kunjungan::factory(),
            'antrean_id' => null,
            'sumber' => 'rujukan',
            'rujukan_radiologi_id' => null,
            'dokter_id' => null,
            'petugas_id' => null,
            'status' => 'menunggu',
            'dikunci' => false,
        ];
    }
}
