<?php

namespace App\Http\Controllers\SatuSehat;

use App\Http\Controllers\Controller;
use App\Services\SatuSehat\TerminologiService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Yajra\DataTables\Facades\DataTables;

class TerminologiController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:satusehat.pemetaan,lihat', only: ['cari']),
        ];
    }

    public function cari(Request $request, TerminologiService $service)
    {
        $data = $request->validate([
            'sistem' => ['required', Rule::in(TerminologiService::SISTEM)],
        ]);

        return DataTables::of($service->query($data['sistem']))->make(true);
    }
}
