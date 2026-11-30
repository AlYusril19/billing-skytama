<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerChangeRequest;
use App\Services\Portal\ChangeRequestService;
use App\Services\Portal\CustomerAccountService;
use DomainException;
use Illuminate\Http\Request;

/**
 * Admin: akun portal pelanggan (undangan, persetujuan aktivasi mandiri, nonaktif)
 * dan permintaan ubah data dari portal.
 */
class CustomerPortalController extends Controller
{
    public function __construct(
        private CustomerAccountService $accounts,
        private ChangeRequestService $changes,
    ) {}

    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:'.implode(',', array_keys(CustomerAccount::STATUSES))],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return view('portal-admin.index', [
            'requests' => CustomerAccount::query()->where('status', CustomerAccount::STATUS_REQUESTED)
                ->with('customer')->oldest('requested_at')->get(),
            'changes' => CustomerChangeRequest::query()->where('status', CustomerChangeRequest::STATUS_PENDING)
                ->with('customer')->oldest()->get(),
            'accounts' => CustomerAccount::query()
                ->where('status', '!=', CustomerAccount::STATUS_REQUESTED)
                ->when($filters['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
                ->when($filters['search'] ?? null, fn ($q, $s) => $q->whereHas('customer', fn ($c) => $c->search($s)))
                ->with('customer')
                ->latest('id')
                ->paginate(25)
                ->withQueryString(),
            'filters' => $filters,
            'statuses' => CustomerAccount::STATUSES,
            'fields' => CustomerChangeRequest::FIELDS,
        ]);
    }

    /** Undang (atau kirim ulang undangan / setujui permintaan aktivasi mandiri). */
    public function invite(Request $request, Customer $customer)
    {
        try {
            $result = $this->accounts->invite($customer, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()
            ->with('success', $result['sent']
                ? "Link aktivasi portal dikirim ke WhatsApp {$customer->name} (antrian notifikasi)."
                : 'Akun portal disiapkan, tetapi WhatsApp nonaktif / gagal diantrikan. Kirim link di bawah secara manual.')
            // Link sekali pakai, hanya ditampilkan sekali ke admin yang membuatnya.
            ->with('portal_link', $result['sent'] ? null : $result['url']);
    }

    public function reject(Request $request, CustomerAccount $account)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        try {
            $this->accounts->rejectRequest($account, $request->user(), $data['reason']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Permintaan aktivasi ditolak.');
    }

    public function disable(Request $request, CustomerAccount $account)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->accounts->disable($account, $request->user(), $data['reason']);

        return back()->with('success', 'Akun portal dinonaktifkan; sesi & token pelanggan diakhiri.');
    }

    public function enable(Request $request, CustomerAccount $account)
    {
        try {
            $this->accounts->enable($account, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Akun portal diaktifkan kembali.');
    }

    public function approveChange(Request $request, CustomerChangeRequest $changeRequest)
    {
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:255']]);

        try {
            $this->changes->approve($changeRequest, $request->user(), $data['review_note'] ?? null);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Perubahan data disetujui dan diterapkan.');
    }

    public function rejectChange(Request $request, CustomerChangeRequest $changeRequest)
    {
        $data = $request->validate(['review_note' => ['required', 'string', 'max:255']]);

        try {
            $this->changes->reject($changeRequest, $request->user(), $data['review_note']);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Permintaan perubahan data ditolak.');
    }
}
