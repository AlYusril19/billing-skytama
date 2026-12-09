<?php

namespace App\Services\Payment;

use App\Models\CompanyBankAccount;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Banks;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Master rekening perusahaan (rekening tujuan transfer). Dipakai web & API.
 * Bank & nomor rekening terkunci setelah dirujuk transaksi agar riwayat pencocokan
 * mutasi tidak berubah; rekening lama cukup dinonaktifkan.
 */
class CompanyBankAccountService
{
    private const FIELDS = ['bank_code', 'bank_name', 'account_number', 'account_name', 'label', 'is_active', 'sort_order'];

    public function __construct(private AuditLogger $audit) {}

    public static function rules(?CompanyBankAccount $account = null): array
    {
        return [
            'bank_code' => ['required', 'string', Rule::in(Banks::codes())],
            'bank_name' => ['nullable', 'required_if:bank_code,'.Banks::OTHER, 'string', 'max:100'],
            'account_number' => ['required', 'string', 'max:50', 'regex:/^[0-9]+$/',
                Rule::unique('company_bank_accounts', 'account_number')
                    ->where(fn ($q) => $q->where('bank_code', request('bank_code')))
                    ->ignore($account?->id)],
            'account_name' => ['required', 'string', 'max:150'],
            'label' => ['nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    public static function messages(): array
    {
        return [
            'bank_code.required' => 'Pilih bank.',
            'bank_name.required_if' => 'Tulis nama bank.',
            'account_number.required' => 'Nomor rekening wajib diisi.',
            'account_number.regex' => 'Nomor rekening hanya angka, tanpa spasi atau tanda baca.',
            'account_number.unique' => 'Rekening dengan bank & nomor ini sudah terdaftar.',
            'account_name.required' => 'Nama pemilik rekening (atas nama) wajib diisi.',
        ];
    }

    public function create(array $data, ?User $actor): CompanyBankAccount
    {
        return DB::transaction(function () use ($data, $actor) {
            $account = CompanyBankAccount::create($this->normalize($data) + ['created_by' => $actor?->id, 'updated_by' => $actor?->id]);
            $this->audit->record('bank_account.created', 'payments', $account, null, $account->only(self::FIELDS), $account->displayName(), [], $actor);

            return $account;
        });
    }

    public function update(CompanyBankAccount $account, array $data, ?User $actor): CompanyBankAccount
    {
        return DB::transaction(function () use ($account, $data, $actor) {
            $locked = CompanyBankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $new = $this->normalize($data + ['is_active' => $locked->is_active]);

            $identityChanged = $new['bank_code'] !== $locked->bank_code
                || $new['account_number'] !== $locked->account_number
                || ($new['bank_name'] ?? null) !== $locked->bank_name;
            if ($identityChanged && $locked->isUsed()) {
                throw new DomainException('Bank & nomor rekening tidak bisa diubah karena rekening ini sudah dipakai di pembayaran. Nonaktifkan lalu tambah rekening baru.');
            }

            $old = $locked->only(self::FIELDS);
            $locked->fill($new + ['updated_by' => $actor?->id])->save();
            $changed = array_diff_assoc(array_map('strval', $locked->only(self::FIELDS)), array_map('strval', $old));
            if ($changed) {
                $this->audit->record('bank_account.updated', 'payments', $locked, array_intersect_key($old, $changed), array_intersect_key($locked->only(self::FIELDS), $changed), $locked->displayName(), [], $actor);
            }

            return $locked;
        });
    }

    /** Hapus hanya bila belum pernah dipakai; selain itu nonaktifkan. */
    public function delete(CompanyBankAccount $account, ?User $actor): void
    {
        DB::transaction(function () use ($account, $actor) {
            $locked = CompanyBankAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            if ($locked->isUsed()) {
                throw new DomainException('Rekening sudah dipakai di pembayaran sehingga tidak bisa dihapus. Nonaktifkan saja.');
            }
            $this->audit->record('bank_account.deleted', 'payments', $locked, $locked->only(self::FIELDS), null, $locked->displayName(), [], $actor);
            $locked->delete();
        });
    }

    private function normalize(array $data): array
    {
        $code = (string) $data['bank_code'];

        return [
            'bank_code' => $code,
            'bank_name' => $code === Banks::OTHER ? (trim((string) ($data['bank_name'] ?? '')) ?: null) : null,
            'account_number' => preg_replace('/[^0-9]/', '', (string) $data['account_number']),
            'account_name' => trim((string) $data['account_name']),
            'label' => filled($data['label'] ?? null) ? trim($data['label']) : null,
            'is_active' => (bool) ($data['is_active'] ?? true),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
    }
}
