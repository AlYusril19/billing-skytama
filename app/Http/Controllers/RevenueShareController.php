<?php

namespace App\Http\Controllers;

use App\Models\Configuration;
use App\Models\RevenueShare;
use App\Services\Finance\MoneyTrail;
use App\Services\RevenueShare\RevenueShareService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Revenue share / cashback pelanggan mitra (dokumen terpisah dari invoice tagihan).
 * Route: lihat = revenue-shares.view, ubah / cairkan / batalkan = revenue-shares.manage.
 */
class RevenueShareController extends Controller
{
    public function __construct(private RevenueShareService $shares) {}

    public function index(Request $request)
    {
        $filters = $request->validate(RevenueShareService::filterRules());
        $filters['status'] ??= 'pending';

        return view('revenue-shares.index', [
            'filters' => $filters,
            'shares' => $this->shares->filter($filters),
            'summary' => $this->shares->summary($filters),
        ]);
    }

    public function show(RevenueShare $revenueShare)
    {
        $revenueShare->load(['billing', 'service', 'customer', 'payer']);

        return view('revenue-shares.show', ['share' => $revenueShare]);
    }

    /** Dokumen revenue share siap cetak (bukan invoice tagihan pelanggan). */
    public function document(RevenueShare $revenueShare)
    {
        $revenueShare->load(['billing', 'customer', 'payer']);

        return view('revenue-shares.document', [
            'share' => $revenueShare,
            'company' => Configuration::query()->whereIn('key', ['company_name', 'company_address', 'company_phone', 'company_email', 'company_logo'])->pluck('value', 'key'),
        ]);
    }

    public function update(Request $request, RevenueShare $revenueShare)
    {
        $this->shares->update($revenueShare, $request->validate(self::updateRules()));

        return redirect()->route('revenue-shares.show', $revenueShare)->with('success', "Revenue share {$revenueShare->number} diperbarui.");
    }

    public function pay(Request $request, RevenueShare $revenueShare)
    {
        $share = MoneyTrail::withProof(
            $request->validate(self::payRules(strict: true), MoneyTrail::messages()),
            fn (array $data) => $this->shares->pay($revenueShare, $data),
        );

        return redirect()->route('revenue-shares.show', $share)
            ->with('success', "Revenue share {$share->number} dicairkan Rp ".number_format((float) $share->amount, 0, ',', '.').'.');
    }

    public function cancel(Request $request, RevenueShare $revenueShare)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $this->shares->cancel($revenueShare, $data['reason'] ?? null);

        return redirect()->route('revenue-shares.show', $revenueShare)->with('success', "Revenue share {$revenueShare->number} dibatalkan.");
    }

    /** @return array<string, mixed> */
    public static function updateRules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'payout_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, mixed> */
    public static function payRules(bool $strict = false): array
    {
        return [
            'paid_at' => ['nullable', 'date', 'before_or_equal:now'],
            'payout_method' => ['required', Rule::in(array_keys(RevenueShare::PAYOUT_METHODS))],
            'payout_reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ] + MoneyTrail::outgoingRules($strict, 'payout_method');
    }
}
