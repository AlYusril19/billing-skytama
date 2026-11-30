<?php

namespace App\Http\Controllers;

use App\Models\OpeningBalanceBatch;
use App\Services\Billing\OpeningBalanceService;
use DomainException;
use Illuminate\Http\Request;

/** Saldo awal (cut-over): template → unggah & pratinjau → posting → riwayat batch / batalkan. */
class OpeningBalanceController extends Controller
{
    public function __construct(private OpeningBalanceService $openings) {}

    public function index(Request $request)
    {
        $preview = $request->filled('token')
            ? $this->openings->find((string) $request->query('token'), $request->user())
            : null;

        if ($request->filled('token') && ! $preview) {
            return redirect()->route('opening-balances.index')
                ->with('error', 'Pratinjau saldo awal sudah kedaluwarsa. Unggah ulang file.');
        }

        return view('opening-balances.index', [
            'preview' => $preview,
            'columns' => OpeningBalanceService::COLUMNS,
            'batches' => OpeningBalanceBatch::with(['poster', 'reverter'])->latest('id')->paginate(15),
            'defaultCutover' => now()->addMonthNoOverflow()->startOfMonth()->toDateString(),
        ]);
    }

    public function template()
    {
        return response()->download($this->openings->template(), 'template-saldo-awal.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function preview(Request $request)
    {
        $meta = $request->validate(OpeningBalanceService::metaRules() + [
            'file' => ['required', 'file', 'mimes:xlsx', 'max:'.OpeningBalanceService::MAX_FILE_KB],
        ], [
            'file.required' => 'Pilih file Excel (.xlsx) terlebih dahulu.',
            'file.mimes' => 'File harus berformat .xlsx. Gunakan template saldo awal.',
            'file.max' => 'Ukuran file maksimal 5 MB.',
        ], [
            'cutover_date' => 'tanggal cut-over',
            'control_receivable' => 'total kontrol piutang',
            'control_deposit' => 'total kontrol saldo',
        ]);

        try {
            $preview = $this->openings->preview($request->file('file'), $meta, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('opening-balances.index', ['token' => $preview['token']]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['token' => ['required', 'string', 'size:40']]);

        try {
            $batch = $this->openings->post($data['token'], $request->user());
        } catch (DomainException $e) {
            return redirect()->route('opening-balances.index', ['token' => $data['token']])->with('error', $e->getMessage());
        }

        return redirect()->route('opening-balances.show', $batch)->with('success', sprintf(
            'Batch %s diposting: %d tagihan saldo awal (Rp%s) dan %d saldo (Rp%s).',
            $batch->code, $batch->billing_count, number_format((float) $batch->billing_amount, 0, ',', '.'),
            $batch->deposit_count, number_format((float) $batch->deposit_amount, 0, ',', '.'),
        ));
    }

    public function show(OpeningBalanceBatch $openingBalance)
    {
        return view('opening-balances.show', [
            'batch' => $openingBalance->load(['poster', 'reverter']),
            'billings' => $openingBalance->billings()->with('billingPeriod')->withSum('payments', 'amount')
                ->orderBy('customer_name')->orderBy('period_start')->paginate(50),
            'deposits' => $openingBalance->deposits()->with('customer')->get(),
            'blockers' => $this->openings->revertBlockers($openingBalance),
        ]);
    }

    public function revert(Request $request, OpeningBalanceBatch $openingBalance)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], [], ['reason' => 'alasan']);

        try {
            $this->openings->revert($openingBalance, $data['reason'], $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('opening-balances.show', $openingBalance)->with('success', "Batch {$openingBalance->code} dibatalkan.");
    }
}
