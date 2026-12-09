<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CompanyBankAccount;
use App\Services\Payment\CompanyBankAccountService;
use App\Services\Payment\TransferReconciliationService;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Rekening perusahaan (rekening tujuan transfer) & data transfer untuk pencocokan
 * mutasi bank. Lihat docs/API.md bagian "Rekening Perusahaan & Pencocokan Mutasi".
 */
class BankAccountController extends Controller
{
    public function __construct(private CompanyBankAccountService $accounts) {}

    /** GET /bank-accounts — ?active=1 hanya rekening aktif (pilihan form). */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['active' => ['nullable', 'boolean']]);

        return response()->json(['data' => CompanyBankAccount::query()
            ->when($request->boolean('active'), fn ($q) => $q->active())
            ->ordered()->get()
            ->map(fn (CompanyBankAccount $a) => $a->toApiArray() + ['sort_order' => $a->sort_order])
            ->values()]);
    }

    /** POST /bank-accounts */
    public function store(Request $request): JsonResponse
    {
        $account = $this->accounts->create(
            $request->validate(CompanyBankAccountService::rules(), CompanyBankAccountService::messages()),
            $this->user($request),
        );

        return response()->json(['message' => 'Rekening ditambahkan.', 'data' => $account->toApiArray()], 201);
    }

    /** PUT /bank-accounts/{bankAccount} */
    public function update(Request $request, CompanyBankAccount $bankAccount): JsonResponse
    {
        $data = $request->validate(CompanyBankAccountService::rules($bankAccount), CompanyBankAccountService::messages());

        try {
            $account = $this->accounts->update($bankAccount, $data, $this->user($request));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Rekening diperbarui.', 'data' => $account->toApiArray()]);
    }

    /** DELETE /bank-accounts/{bankAccount} — hanya rekening yang belum pernah dipakai. */
    public function destroy(Request $request, CompanyBankAccount $bankAccount): JsonResponse
    {
        try {
            $this->accounts->delete($bankAccount, $this->user($request));
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Rekening dihapus.']);
    }

    /**
     * GET /payments/transfers — uang masuk via transfer (pembayaran + deposit) untuk
     * dicocokkan dengan mutasi rekening. Wajib start_date & end_date (maks. 92 hari).
     */
    public function transfers(Request $request, TransferReconciliationService $reconciliation): JsonResponse
    {
        $filters = $request->validate(TransferReconciliationService::rules());

        try {
            $result = $reconciliation->feed($filters);
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['end_date' => [$e->getMessage()]]], 422);
        }

        return response()->json(['data' => $result['rows'], 'meta' => $result['summary']]);
    }

    private function user(Request $request)
    {
        return $request->attributes->get('api_key_principal') ? null : $request->user();
    }
}
