<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Finance\FinanceFeed;
use App\Services\Finance\MoneyTrail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** API baca-saja untuk web finance: setiap uang masuk / keluar tepat satu baris (docs/API-FINANCE-V1.md). */
class FinanceFeedController extends Controller
{
    public function __construct(private FinanceFeed $feed) {}

    /** GET /finance/uang-masuk?dari=&sampai=&diubah_sejak=&per_halaman=&kursor= */
    public function incoming(Request $request): JsonResponse
    {
        return response()->json($this->feed->page(FinanceFeed::INCOMING, $request->validate(FinanceFeed::listRules())));
    }

    /** GET /finance/uang-keluar (parameter sama dengan uang masuk) */
    public function outgoing(Request $request): JsonResponse
    {
        return response()->json($this->feed->page(FinanceFeed::OUTGOING, $request->validate(FinanceFeed::listRules())));
    }

    /** GET /finance/uang-masuk/{id} */
    public function showIncoming(string $id): JsonResponse
    {
        return $this->show(FinanceFeed::INCOMING, $id);
    }

    /** GET /finance/uang-keluar/{id} */
    public function showOutgoing(string $id): JsonResponse
    {
        return $this->show(FinanceFeed::OUTGOING, $id);
    }

    /** GET /finance/rekening */
    public function accounts(): JsonResponse
    {
        return response()->json(['data' => $this->feed->accounts()]);
    }

    /** GET /finance/ringkasan?dari=&sampai= */
    public function summary(Request $request): JsonResponse
    {
        $data = $request->validate([
            'dari' => ['required', 'date_format:Y-m-d'],
            'sampai' => ['required', 'date_format:Y-m-d', 'after_or_equal:dari'],
        ]);

        return response()->json(['data' => $this->feed->summary($data['dari'], $data['sampai'])]);
    }

    /** GET /finance/bukti/{id} (URL bertanda tangan dari endpoint detail) */
    public function proof(string $id): StreamedResponse
    {
        $row = $this->feed->find([...FinanceFeed::INCOMING, ...FinanceFeed::OUTGOING], $id);
        $disk = Storage::disk(MoneyTrail::PROOF_DISK);
        abort_if($row === null || blank($row['bukti']) || ! $disk->exists($row['bukti']), 404);

        return $disk->response($row['bukti'], 'bukti-'.$id.'.'.pathinfo($row['bukti'], PATHINFO_EXTENSION));
    }

    /** @param list<string> $sources */
    private function show(array $sources, string $id): JsonResponse
    {
        $row = $this->feed->find($sources, $id);
        if ($row === null) {
            return response()->json(['message' => 'Data tidak ditemukan.'], 404);
        }

        return response()->json(['data' => $row['data'] + [
            'url_bukti' => filled($row['bukti'])
                ? URL::temporarySignedRoute('api.v1.finance.proof', now()->addMinutes((int) config('services.finance_api.proof_url_minutes', 10)), ['id' => $id])
                : null,
        ]]);
    }
}
