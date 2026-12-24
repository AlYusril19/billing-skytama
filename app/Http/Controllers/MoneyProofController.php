<?php

namespace App\Http\Controllers;

use App\Services\Finance\FinanceFeed;
use App\Services\Finance\MoneyTrail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Bukti uang masuk / keluar untuk admin (disk privat). Id sama dengan API finance, mis. "bayar-12". */
class MoneyProofController extends Controller
{
    private const PERMISSIONS = [
        'bayar' => ['payments.view', 'billings.view'],
        'deposit' => ['deposits.view'],
        'refund' => ['deposits.view'],
        'refund-layanan' => ['deposits.view'],
        'revenue-share' => ['revenue-shares.view'],
    ];

    public function __invoke(Request $request, string $id, FinanceFeed $feed): StreamedResponse
    {
        abort_unless($request->user()->canAny(self::PERMISSIONS[preg_replace('/-\d+$/', '', $id)] ?? abort(404)), 403);

        $path = $feed->find([...FinanceFeed::INCOMING, ...FinanceFeed::OUTGOING], $id)['bukti'] ?? null;
        $disk = Storage::disk(MoneyTrail::PROOF_DISK);
        abort_if(blank($path) || ! $disk->exists($path), 404);

        return $disk->response($path);
    }
}
