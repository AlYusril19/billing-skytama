<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerChangeRequest;
use App\Models\User;
use App\Services\Portal\ChangeRequestService;
use App\Services\Portal\CustomerAccountService;
use DomainException;
use Illuminate\Http\Request;

/** API admin untuk akun portal pelanggan & permintaan ubah data (perm portal.*). */
class PortalAdminController extends Controller
{
    public function __construct(
        private CustomerAccountService $accounts,
        private ChangeRequestService $changes,
    ) {}

    private function admin(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403, 'Aksi ini butuh login user (bukan API key).');

        return $user;
    }

    public function index(Request $request)
    {
        $data = $request->validate(['status' => ['nullable', 'in:'.implode(',', array_keys(CustomerAccount::STATUSES))]]);

        $accounts = CustomerAccount::query()
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->with('customer:id,customer_code,name,phone')
            ->latest('id')
            ->paginate(50);

        return response()->json([
            'data' => collect($accounts->items())->map(fn (CustomerAccount $a) => [
                'id' => $a->id,
                'customer_id' => $a->customer_id,
                'customer_code' => $a->customer?->customer_code,
                'customer_name' => $a->customer?->name,
                'status' => $a->status,
                'requested_at' => $a->requested_at?->toIso8601String(),
                'invited_at' => $a->invited_at?->toIso8601String(),
                'activated_at' => $a->activated_at?->toIso8601String(),
                'last_login_at' => $a->last_login_at?->toIso8601String(),
                'disabled_reason' => $a->disabled_reason,
            ])->values(),
            'meta' => ['current_page' => $accounts->currentPage(), 'last_page' => $accounts->lastPage(), 'total' => $accounts->total()],
        ]);
    }

    public function changeRequests()
    {
        return response()->json(['data' => CustomerChangeRequest::query()
            ->where('status', CustomerChangeRequest::STATUS_PENDING)
            ->with('customer:id,customer_code,name')
            ->oldest()
            ->get()
            ->map(fn (CustomerChangeRequest $r) => [
                'id' => $r->id,
                'customer_id' => $r->customer_id,
                'customer_code' => $r->customer?->customer_code,
                'customer_name' => $r->customer?->name,
                'old_values' => $r->old_values,
                'new_values' => $r->new_values,
                'reason' => $r->reason,
                'created_at' => $r->created_at?->toIso8601String(),
            ])]);
    }

    public function invite(Request $request, Customer $customer)
    {
        try {
            $result = $this->accounts->invite($customer, $this->admin($request));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['data' => [
            'account_id' => $result['account']->id,
            'status' => $result['account']->status,
            'sent_whatsapp' => $result['sent'],
            // Link sekali pakai hanya dikembalikan bila WhatsApp tidak terkirim (kirim manual).
            'activation_url' => $result['sent'] ? null : $result['url'],
        ]]);
    }

    public function reject(Request $request, CustomerAccount $account)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        try {
            $this->accounts->rejectRequest($account, $this->admin($request), $data['reason']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Permintaan aktivasi ditolak.']);
    }

    public function disable(Request $request, CustomerAccount $account)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $this->accounts->disable($account, $this->admin($request), $data['reason']);

        return response()->json(['message' => 'Akun portal dinonaktifkan.']);
    }

    public function enable(Request $request, CustomerAccount $account)
    {
        try {
            $this->accounts->enable($account, $this->admin($request));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Akun portal diaktifkan kembali.']);
    }

    public function approveChange(Request $request, CustomerChangeRequest $changeRequest)
    {
        $data = $request->validate(['review_note' => ['nullable', 'string', 'max:255']]);

        try {
            $this->changes->approve($changeRequest, $this->admin($request), $data['review_note'] ?? null);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Perubahan data disetujui.']);
    }

    public function rejectChange(Request $request, CustomerChangeRequest $changeRequest)
    {
        $data = $request->validate(['review_note' => ['required', 'string', 'max:255']]);

        try {
            $this->changes->reject($changeRequest, $this->admin($request), $data['review_note']);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Permintaan perubahan data ditolak.']);
    }
}
