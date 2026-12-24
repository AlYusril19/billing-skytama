<?php

namespace App\Http\Controllers\Collection;

use App\Http\Controllers\Controller;
use App\Models\CashAccount;
use App\Models\CollectionReceipt;
use App\Services\Collection\FieldService;
use App\Services\Finance\MoneyTrail;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin / Finance: pengesahan setoran petugas menjadi pembayaran (PaymentService). */
class ReceiptController extends Controller
{
    public function __construct(private FieldService $field) {}

    public function index(Request $request): View
    {
        $status = array_key_exists((string) $request->query('status'), CollectionReceipt::STATUSES) ? $request->query('status') : CollectionReceipt::STATUS_PENDING;

        return view('collection.receipts.index', [
            'status' => $status,
            'cashAccounts' => CashAccount::options(),
            'receipts' => CollectionReceipt::with('collector:id,name', 'reviewer:id,name', 'billing:id,customer_id,invoice_number,customer_name,service_number,total_amount,status', 'billing.customer:id,name,alias', 'assignment:id,billing_period_id,village_name')
                ->where('status', $status)->orderByDesc('id')->paginate(30)->withQueryString(),
            'pendingTotal' => (float) CollectionReceipt::where('status', CollectionReceipt::STATUS_PENDING)->sum('amount'),
            'pendingCount' => CollectionReceipt::where('status', CollectionReceipt::STATUS_PENDING)->count(),
        ]);
    }

    public function approve(Request $request, CollectionReceipt $receipt): RedirectResponse
    {
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:500']] + Arr::only(MoneyTrail::incomingRules(), 'cash_account_id'), MoneyTrail::messages());

        try {
            $receipt = $this->field->approve($receipt, $request->user(), $data['review_note'] ?? null, isset($data['cash_account_id']) ? (int) $data['cash_account_id'] : null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Setoran #'.$receipt->id.' disahkan menjadi pembayaran Rp'.number_format((float) $receipt->amount, 0, ',', '.').'.');
    }

    public function reject(Request $request, CollectionReceipt $receipt): RedirectResponse
    {
        $data = $request->validate(['review_note' => ['required', 'string', 'max:500']], ['review_note.required' => 'Alasan penolakan wajib diisi.']);

        try {
            $this->field->reject($receipt, $request->user(), $data['review_note']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Setoran #'.$receipt->id.' ditolak.');
    }

    /** Bukti setoran (disk privat): admin/finance atau petugas pemilik setoran. */
    public function proof(Request $request, CollectionReceipt $receipt): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user->canAny(['collection.view', 'collection.approve-payment']) || $receipt->collector_user_id === $user->id, 403);
        abort_if(blank($receipt->proof_path) || ! Storage::disk(FieldService::PROOF_DISK)->exists($receipt->proof_path), 404);

        return Storage::disk(FieldService::PROOF_DISK)->response($receipt->proof_path);
    }
}
