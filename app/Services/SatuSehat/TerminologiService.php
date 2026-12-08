<?php

namespace App\Services\SatuSehat;

use App\Models\Master\Terminologi;
use Illuminate\Support\Collection;

class TerminologiService
{
    /**
     * @return Collection<int, Terminologi>
     */
    public function cari(string $sistem, string $q, int $limit = 20): Collection
    {
        $q = trim($q);

        if (mb_strlen($q) < 2) {
            return collect();
        }

        $escaped = addcslashes($q, '%_\\');

        return Terminologi::query()
            ->where('sistem', $sistem)
            ->where('aktif', true)
            ->where(function ($query) use ($escaped) {
                $query->where('kode', 'like', "%{$escaped}%")
                    ->orWhere('display', 'like', "%{$escaped}%");
            })
            ->orderByRaw(
                'CASE WHEN kode = ? THEN 0 WHEN kode LIKE ? THEN 1 ELSE 2 END',
                [$q, "{$escaped}%"],
            )
            ->orderBy('display')
            ->limit($limit)
            ->get(['kode', 'display', 'metadata']);
    }
}
