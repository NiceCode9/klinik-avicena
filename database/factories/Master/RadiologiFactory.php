<?php

namespace Database\Factories\Master;

use App\Models\Master\Radiologi;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Radiologi>
 */
class RadiologiFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kode' => fake()->unique()->numerify('RAD###'),
            'nama' => fake()->words(2, true),
            'bidang' => fake()->randomElement(['XRAY', 'USG', 'CT', 'MRI']),
            'harga_umum' => fake()->numberBetween(50000, 500000),
            'harga_bpjs' => null,
            'aktif' => true,
        ];
    }
}
