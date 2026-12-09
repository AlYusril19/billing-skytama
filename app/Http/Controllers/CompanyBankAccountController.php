<?php

namespace App\Http\Controllers;

use App\Models\CompanyBankAccount;
use App\Services\Payment\CompanyBankAccountService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Rekening perusahaan (rekening tujuan transfer) — permission bank-accounts.manage. */
class CompanyBankAccountController extends Controller
{
    public function __construct(private CompanyBankAccountService $accounts) {}

    public function index(): View
    {
        return view('bank-accounts.index', [
            'accounts' => CompanyBankAccount::query()->ordered()
                ->withCount(['payments', 'deposits'])
                ->withSum('payments', 'amount')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('bank-accounts.form', ['account' => new CompanyBankAccount(['is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $account = $this->accounts->create(
            $request->validate(CompanyBankAccountService::rules(), CompanyBankAccountService::messages()),
            $request->user(),
        );

        return redirect()->route('bank-accounts.index')->with('success', 'Rekening '.$account->displayName().' ditambahkan.');
    }

    public function edit(CompanyBankAccount $bankAccount): View
    {
        return view('bank-accounts.form', ['account' => $bankAccount, 'locked' => $bankAccount->isUsed()]);
    }

    public function update(Request $request, CompanyBankAccount $bankAccount): RedirectResponse
    {
        $data = $request->validate(CompanyBankAccountService::rules($bankAccount), CompanyBankAccountService::messages());

        try {
            $this->accounts->update($bankAccount, $data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('bank-accounts.index')->with('success', 'Rekening diperbarui.');
    }

    public function destroy(Request $request, CompanyBankAccount $bankAccount): RedirectResponse
    {
        try {
            $this->accounts->delete($bankAccount, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('bank-accounts.index')->with('success', 'Rekening dihapus.');
    }
}
