<?php

namespace App\Http\Controllers;

use App\Models\ReceiptReprintRequest;
use App\Services\Receipts\ReceiptPrintGuard;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Permintaan cetak ulang kwitansi di luar batas (lebih dari 3x / lewat hari transaksi)
 * dan persetujuannya oleh admin.
 */
class ReceiptReprintController extends Controller
{
    public function __construct(private ReceiptPrintGuard $guard) {}

    /** Kasir / kolektif / petugas mengajukan permintaan. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ReceiptPrintGuard::TYPES))],
            'id' => ['required', 'integer'],
            'reason' => ['required', 'string', 'min:5', 'max:255'],
        ], [
            'reason.required' => 'Tuliskan alasan cetak ulang (mis. printer macet, HP restart).',
            'reason.min' => 'Alasan terlalu singkat.',
        ]);

        $printable = $this->guard->find($data['type'], (int) $data['id']);
        abort_unless($this->guard->canView($printable, $request->user()), 403);

        $this->guard->request($printable, $request->user(), $data['reason']);

        return back()->with('success', 'Permintaan cetak ulang dikirim ke admin. Setelah disetujui, buka lagi kwitansi ini untuk mencetak.');
    }

    /** Admin: daftar permintaan. */
    public function index(Request $request): View
    {
        $status = $request->query('status', ReceiptReprintRequest::STATUS_PENDING);
        if (! array_key_exists($status, ReceiptReprintRequest::STATUSES) && $status !== 'all') {
            $status = ReceiptReprintRequest::STATUS_PENDING;
        }

        return view('receipts.reprint-requests', [
            'requests' => ReceiptReprintRequest::query()
                ->with('requester:id,name', 'decider:id,name')
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(25)->withQueryString(),
            'status' => $status,
            'counts' => ReceiptReprintRequest::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function approve(Request $request, ReceiptReprintRequest $reprintRequest): RedirectResponse
    {
        return $this->decide($request, $reprintRequest, true);
    }

    public function reject(Request $request, ReceiptReprintRequest $reprintRequest): RedirectResponse
    {
        return $this->decide($request, $reprintRequest, false);
    }

    private function decide(Request $request, ReceiptReprintRequest $reprintRequest, bool $approve): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);

        try {
            $this->guard->decide($reprintRequest, $request->user(), $approve, $data['note'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', ($approve ? 'Disetujui' : 'Ditolak').': cetak ulang kwitansi '.$reprintRequest->receipt_number.'.');
    }
}
