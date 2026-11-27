<?php

namespace App\Console\Commands;

use App\Services\Apotek\StokService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('apotek:peringatan-stok')]
#[Description('Siapkan ringkasan obat menipis dan batch mendekati kedaluwarsa')]
class PeringatanStok extends Command
{
    public function handle(StokService $stok): int
    {
        $ringkasan = $stok->ringkasanPeringatan();

        $this->info("Peringatan stok: {$ringkasan['menipis']} obat menipis, {$ringkasan['kedaluwarsa']} batch mendekati kedaluwarsa ({$ringkasan['batas_hari']} hari).");

        return self::SUCCESS;
    }
}
