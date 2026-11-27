<?php

namespace App\Events;

use App\Models\Apotek\PengeluaranResep;
use App\Models\Erm\Resep;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ResepDiserahkan implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /** @param array<int, PengeluaranResep> $pengeluaran */
    public function __construct(public Resep $resep, public array $pengeluaran) {}
}
