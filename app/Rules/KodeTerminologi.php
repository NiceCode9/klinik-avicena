<?php

namespace App\Rules;

use App\Models\Master\LoincLab;
use App\Models\Master\Snomed;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class KodeTerminologi implements ValidationRule
{
    public function __construct(private string $sistem) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (blank($value)) {
            return;
        }

        $ada = match ($this->sistem) {
            'loinc' => LoincLab::query()
                ->loinc()
                ->where('code', (string) $value)
                ->exists(),
            'snomed' => Snomed::query()
                ->where('concept_id', (string) $value)
                ->exists(),
            'specimen' => Snomed::query()
                ->where('concept_id', (string) $value)
                ->where('term', 'like', '%specimen%')
                ->exists(),
            default => false,
        };

        if (! $ada) {
            $label = match ($this->sistem) {
                'loinc' => 'LOINC',
                'snomed' => 'SNOMED CT',
                'specimen' => 'SNOMED specimen',
                default => $this->sistem,
            };
            $fail($this->sistem === 'specimen'
                ? "Kode {$value} bukan konsep specimen SNOMED. Pilih lewat tombol Cari pada field spesimen atau kosongkan."
                : "Kode {$value} tidak ditemukan di referensi {$label}. Jalankan impor terminologi dulu.");
        }
    }
}
