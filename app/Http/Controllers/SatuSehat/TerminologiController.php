<?php

namespace App\Http\Controllers\SatuSehat;

use App\Http\Controllers\Controller;
use App\Models\Master\Terminologi;
use App\Services\SatuSehat\TerminologiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;

class TerminologiController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:satusehat.pemetaan,lihat', only: ['cari']),
        ];
    }

    public function cari(Request $request, TerminologiService $service): JsonResponse
    {
        $data = $request->validate([
            'sistem' => ['required', Rule::in(array_keys(Terminologi::SISTEM))],
            'q' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        return response()->json($service->cari($data['sistem'], $data['q']));
    }
}
