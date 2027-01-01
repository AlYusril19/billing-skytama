<?php

namespace App\Http\Controllers;

use App\Services\Finance\FinanceFeed;
use App\Services\Finance\NetRevenueService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Laporan → Pendapatan Bersih: uang yang benar-benar diterima per desa di bulan terpilih. */
class NetRevenueController extends Controller
{
    public function __invoke(Request $request, NetRevenueService $revenue): View
    {
        $data = $request->validate([
            'bulan' => ['nullable', 'date_format:Y-m'],
            'desa' => ['nullable', 'string', 'max:100'],
        ]);
        $month = $data['bulan'] ?? now(FinanceFeed::TIMEZONE)->format('Y-m');

        return view('reports.net-revenue', ['month' => $month, 'village' => $data['desa'] ?? null] + $revenue->report($month, $data['desa'] ?? null));
    }
}
