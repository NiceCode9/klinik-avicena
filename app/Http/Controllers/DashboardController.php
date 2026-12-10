<?php

namespace App\Http\Controllers;

use App\Services\IzinService;
use App\Services\SatuSehat\MonitorService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(MonitorService $monitor): View
    {
        $gagalSatusehat = IzinService::boleh(auth()->user(), 'satusehat.sinkronisasi')
            ? $monitor->jumlahGagal()
            : 0;

        return view('dashboard', compact('gagalSatusehat'));
    }
}
