<?php

namespace App\Rules;

use App\Models\Master\Terminologi;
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

        $ada = Terminologi::query()
            ->where('sistem', $this->sistem)
            ->where('kode', (string) $value)
            ->where('aktif', true)
            ->exists();

        if (! $ada) {
            $label = Terminologi::SISTEM[$this->sistem] ?? $this->sistem;
            $fail("Kode {$value} tidak ditemukan di referensi {$label}. Jalankan impor terminologi dulu.");
        }
    }
}
