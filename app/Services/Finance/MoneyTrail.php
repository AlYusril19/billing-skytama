<?php

namespace App\Services\Finance;

use App\Models\CashAccount;
use App\Models\CompanyBankAccount;
use App\Models\Payment;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Jejak uang untuk finance: kas penerima, rekening / kas sumber, penerima, dan foto bukti.
 * Dipakai form web & API. Di API semua isian ini opsional agar klien lama tetap jalan; di form web
 * sumber uang keluar wajib dan bukti wajib untuk transfer keluar (keputusan owner 2026-12-24).
 */
class MoneyTrail
{
    public const PROOF_DISK = 'local';

    private const PROOF_RULES = ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'];

    /** Isian tambahan uang masuk. $keepCashId: kas nonaktif yang sedang dipakai tetap boleh. */
    public static function incomingRules(?int $keepCashId = null): array
    {
        return [
            'cash_account_id' => ['nullable', 'integer', Rule::exists('cash_accounts', 'id')
                ->where(fn ($q) => $q->where(fn ($q) => $q->where('is_active', true)->when($keepCashId, fn ($q, $id) => $q->orWhere('id', $id))))],
            'proof' => ['nullable', ...self::PROOF_RULES],
        ];
    }

    /** Isian tambahan uang keluar. $strict = form web. */
    public static function outgoingRules(bool $strict, string $methodField = 'payment_method'): array
    {
        $method = (string) request($methodField);
        $needsSource = $strict && array_key_exists($method, Payment::METHODS)
            // Sebelum rekening perusahaan didaftarkan, transfer tidak diblokir (sama dengan rekening tujuan).
            && ! (in_array($method, [Payment::METHOD_TRANSFER, 'qris'], true) && ! CompanyBankAccount::hasActive());

        return [
            'source' => [$needsSource ? 'required' : 'nullable', 'string', function (string $attribute, mixed $value, Closure $fail) use ($method) {
                [$kind, $id] = array_pad(explode('-', (string) $value, 2), 2, '');
                $model = ['bank' => CompanyBankAccount::class, 'kas' => CashAccount::class][$kind] ?? null;
                if (! $model || ! ctype_digit($id) || ! $model::query()->active()->whereKey((int) $id)->exists()) {
                    $fail('Sumber uang tidak ditemukan atau sudah nonaktif.');
                } elseif ($method === 'cash' && $kind !== 'kas') {
                    $fail('Pembayaran tunai harus diambil dari kas.');
                } elseif (in_array($method, [Payment::METHOD_TRANSFER, 'qris'], true) && $kind !== 'bank') {
                    $fail('Transfer harus diambil dari rekening bank.');
                }
            }],
            'recipient_bank' => ['nullable', 'string', 'max:100'],
            'recipient_account_number' => ['nullable', 'string', 'max:50'],
            'recipient_account_name' => ['nullable', 'string', 'max:150'],
            'proof' => [$strict && $method === Payment::METHOD_TRANSFER ? 'required' : 'nullable', ...self::PROOF_RULES],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'cash_account_id.exists' => 'Kas tidak ditemukan atau sudah nonaktif.',
            'source.required' => 'Pilih rekening atau kas sumber uangnya.',
            'proof.required' => 'Lampirkan foto bukti transfer.',
            'proof.uploaded' => 'Bukti gagal terkirim (berkas terlalu besar). Kirim screenshot atau foto yang lebih kecil.',
            'proof.mimes' => 'Bukti harus berupa foto (JPG, PNG, WEBP) atau PDF.',
            'proof.max' => 'Ukuran bukti maksimal 5 MB.',
        ];
    }

    /** Kolom jejak untuk payments / customer_deposits. Tunai tanpa pilihan kas masuk ke kas bawaan. */
    public static function incomingFields(array $data): array
    {
        return [
            'cash_account_id' => ($data['payment_method'] ?? null) === 'cash' ? (int) ($data['cash_account_id'] ?? 0) ?: CashAccount::defaultId() : null,
            'receipt_group' => $data['receipt_group'] ?? null,
            'proof_path' => $data['proof_path'] ?? null,
        ];
    }

    /** Kolom jejak untuk deposit_refunds / service_refunds / revenue_shares. */
    public static function outgoingFields(array $data): array
    {
        [$kind, $id] = array_pad(explode('-', (string) ($data['source'] ?? ''), 2), 2, null);
        $text = fn (string $key) => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;

        return [
            'source_account_id' => $kind === 'bank' ? (int) $id : null,
            'source_cash_id' => $kind === 'kas' ? (int) $id : null,
            'recipient_bank' => $text('recipient_bank'),
            'recipient_account_number' => $text('recipient_account_number'),
            'recipient_account_name' => $text('recipient_account_name'),
            'proof_path' => $data['proof_path'] ?? null,
        ];
    }

    /**
     * Simpan berkas bukti (bila ada) lalu jalankan $save dengan proof_path; berkas dihapus lagi bila gagal.
     *
     * @template T
     *
     * @param  Closure(array<string, mixed>): T  $save
     * @return T
     */
    public static function withProof(array $data, Closure $save): mixed
    {
        $file = $data['proof'] ?? null;
        unset($data['proof'], $data['proof_path']);
        if (! $file instanceof UploadedFile) {
            return $save($data);
        }

        $path = $file->storeAs('payment-proofs/'.now()->format('Y/m'), Str::random(32).'.'.($file->guessExtension() ?: 'bin'), self::PROOF_DISK);

        try {
            return $save($data + ['proof_path' => $path]);
        } catch (Throwable $e) {
            Storage::disk(self::PROOF_DISK)->delete($path);
            throw $e;
        }
    }
}
