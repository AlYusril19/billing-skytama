<?php

namespace App\Services\Mitra;

use App\Events\NotificationCenter\ActivityOccurred;
use App\Models\Billing;
use App\Models\CompanyBankAccount;
use App\Models\CustomerService;
use App\Models\MitraPaymentConfirmation;
use App\Models\Payment;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Audit\AuditLogger;
use App\Services\NotificationCenter\NotificationCenter;
use App\Services\Payment\PaymentService;
use App\Support\Banks;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pembayaran manual dari portal mitra (permintaan pengguna 2026-12-09): mitra mentransfer
 * sendiri lalu mengirim konfirmasi + bukti (bank asal, rekening tujuan SKYTAMA, nominal, tanggal).
 * Admin pemegang payments.create mengecek mutasi lalu menyetujui (dicatat sebagai pembayaran
 * transfer biasa lewat PaymentService, lengkap dengan bank asal & rekening tujuan) atau menolak.
 * Satu konfirmasi menunggu per invoice; mitra boleh membatalkan konfirmasinya selama menunggu.
 */
class MitraPaymentConfirmationService
{
    public const APPROVE_PERMISSION = 'payments.create';

    public const PROOF_DISK = 'local';

    public function __construct(
        private PaymentService $payments,
        private AuditLogger $audit,
        private NotificationCenter $center,
    ) {}

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1', 'max:999999999999'],
            'transfer_date' => ['required', 'date', 'before_or_equal:today', 'after:'.now()->subYear()->toDateString()],
            'sender_bank' => ['required', Rule::in(Banks::codes())],
            'sender_bank_name' => ['nullable', 'required_if:sender_bank,'.Banks::OTHER, 'string', 'max:100'],
            'sender_account_number' => ['nullable', 'string', 'max:50'],
            'sender_account_name' => ['required', 'string', 'max:100'],
            'destination_account_id' => [CompanyBankAccount::hasActive() ? 'required' : 'nullable', 'integer',
                Rule::exists('company_bank_accounts', 'id')->where('is_active', true)],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'proof.required' => 'Lampirkan foto / screenshot bukti transfer.',
            'proof.uploaded' => 'Bukti gagal terkirim (file terlalu besar atau tidak bisa dibaca HP). Simpan foto ke galeri, pilih lagi, lalu kirim. Bisa juga kirim screenshot bukti transfer.',
            'proof.file' => 'Bukti gagal terkirim. Pilih lagi foto / screenshot bukti transfer.',
            'proof.mimes' => 'Bukti harus berupa foto (JPG, PNG, WEBP) atau PDF.',
            'proof.max' => 'Ukuran bukti maksimal 5 MB. Kirim screenshot bukti transfer agar lebih kecil.',
        ];
    }

    /** @return array<string, mixed> */
    public static function decisionRules(bool $reject = false): array
    {
        return ['decision_note' => [$reject ? 'required' : 'nullable', 'string', 'max:500']];
    }

    public static function canDecide(?User $user): bool
    {
        return (bool) $user?->can(self::APPROVE_PERMISSION);
    }

    /** @return Collection<int, MitraPaymentConfirmation> */
    public function forBilling(Billing $billing): Collection
    {
        return MitraPaymentConfirmation::query()->where('billing_id', $billing->id)
            ->with(['destinationAccount', 'decider', 'submitter'])->latest('id')->get();
    }

    /** @return Collection<int, MitraPaymentConfirmation> */
    public function pending(?CustomerService $service = null): Collection
    {
        return MitraPaymentConfirmation::query()->where('status', MitraPaymentConfirmation::STATUS_PENDING)
            ->when($service, fn ($q) => $q->where('customer_service_id', $service->id))
            ->with(['billing', 'customerService.customer', 'destinationAccount', 'submitter'])
            ->oldest('id')->get();
    }

    /**
     * Mitra mengirim konfirmasi transfer untuk invoicenya sendiri.
     *
     * @throws DomainException invoice bukan milik mitra / tidak terbuka / sudah ada konfirmasi menunggu
     * @throws ValidationException nominal melebihi sisa tagihan
     */
    public function submit(User $user, CustomerService $service, Billing $billing, array $data, UploadedFile $proof): MitraPaymentConfirmation
    {
        $this->ensureOwnInvoice($service, $billing);

        $path = $proof->storeAs('mitra-payments/'.now()->format('Y/m'), Str::random(32).'.'.($proof->guessExtension() ?: 'bin'), self::PROOF_DISK);

        try {
            return DB::transaction(function () use ($user, $service, $billing, $data, $path) {
                $locked = Billing::query()->whereKey($billing->id)->lockForUpdate()->firstOrFail();
                if ($locked->status !== Billing::STATUS_UNPAID) {
                    throw new DomainException('Invoice ini '.($locked->status === Billing::STATUS_PAID ? 'sudah lunas' : 'dibatalkan').'.');
                }
                if (MitraPaymentConfirmation::where('billing_id', $locked->id)->where('status', MitraPaymentConfirmation::STATUS_PENDING)->exists()) {
                    throw new DomainException('Masih ada konfirmasi pembayaran yang menunggu dicek untuk invoice ini. Batalkan dulu bila ingin mengirim ulang.');
                }

                $amount = round((float) $data['amount'], 2);
                $outstanding = $locked->outstandingAmount();
                if ($amount > $outstanding) {
                    throw ValidationException::withMessages(['amount' => 'Nominal melebihi sisa tagihan (Rp '.number_format($outstanding, 0, ',', '.').').']);
                }

                $bank = (string) $data['sender_bank'];
                $confirmation = MitraPaymentConfirmation::create([
                    'billing_id' => $locked->id,
                    'customer_service_id' => $service->id,
                    'amount' => $amount,
                    'transfer_date' => $data['transfer_date'],
                    'sender_bank' => $bank,
                    'sender_bank_name' => $bank === Banks::OTHER ? trim((string) ($data['sender_bank_name'] ?? '')) ?: null : null,
                    'sender_account_number' => filled($data['sender_account_number'] ?? null) ? trim($data['sender_account_number']) : null,
                    'sender_account_name' => trim((string) $data['sender_account_name']),
                    'destination_account_id' => filled($data['destination_account_id'] ?? null) ? (int) $data['destination_account_id'] : null,
                    'reference_number' => filled($data['reference_number'] ?? null) ? trim($data['reference_number']) : null,
                    'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null,
                    'proof_path' => $path,
                    'status' => MitraPaymentConfirmation::STATUS_PENDING,
                    'submitted_by' => $user->id,
                ]);

                $this->audit->record('mitra.payment_confirmation_submitted', 'mitras', $confirmation, null, [
                    'amount' => $amount, 'transfer_date' => $confirmation->transfer_date->toDateString(),
                    'sender_bank' => $confirmation->sender_bank, 'destination_account_id' => $confirmation->destination_account_id,
                ], 'Konfirmasi pembayaran mitra '.$locked->invoice_number, ['billing_id' => $locked->id, 'customer_id' => $locked->customer_id]);

                $deciders = $this->center->usersWithPermission(self::APPROVE_PERMISSION)
                    ->intersect($this->center->usersWithPermission('mitras.view'))->values()->all();
                if ($deciders !== []) {
                    ActivityOccurred::dispatch($deciders, [
                        'category' => UserNotification::CATEGORY_APPROVAL,
                        'type' => 'mitra.payment_confirmation',
                        'module' => 'mitras',
                        'title' => 'Konfirmasi pembayaran mitra '.($service->customer?->name ?? '').' menunggu dicek',
                        'body' => $locked->invoice_number.' · Rp '.number_format($amount, 0, ',', '.').' · '.$confirmation->senderLabel(),
                        'reference' => $locked->invoice_number,
                        'url' => route('mitras.show', $service).'#konfirmasi-bayar',
                        'subject_type' => $confirmation->getMorphClass(),
                        'subject_id' => $confirmation->id,
                        'actor_id' => $user->id,
                        'actor_name' => $user->name,
                        'approval_status' => UserNotification::APPROVAL_PENDING,
                        'action_permission' => self::APPROVE_PERMISSION,
                        'dedupe_key' => 'mitra-payment-confirmation:'.$confirmation->id,
                    ]);
                }

                return $confirmation;
            });
        } catch (\Throwable $e) {
            Storage::disk(self::PROOF_DISK)->delete($path);
            throw $e;
        }
    }

    /** Mitra membatalkan konfirmasinya sendiri selama belum dicek. */
    public function cancel(User $user, CustomerService $service, MitraPaymentConfirmation $confirmation): MitraPaymentConfirmation
    {
        if ($confirmation->customer_service_id !== $service->id) {
            throw new DomainException('Konfirmasi ini bukan milik Anda.');
        }

        return DB::transaction(function () use ($user, $confirmation) {
            $locked = MitraPaymentConfirmation::whereKey($confirmation->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw new DomainException('Konfirmasi ini sudah '.strtolower($locked->statusLabel()).'.');
            }
            $locked->update(['status' => MitraPaymentConfirmation::STATUS_CANCELLED, 'decided_by' => $user->id, 'decided_at' => now()]);
            $this->center->syncApprovalStatus($locked->getMorphClass(), $locked->id, 'cancelled');
            $this->audit->record('mitra.payment_confirmation_cancelled', 'mitras', $locked, ['status' => 'pending'], ['status' => 'cancelled'],
                'Mitra membatalkan konfirmasi pembayaran');

            return $locked;
        });
    }

    /**
     * Admin menyetujui: dicatat sebagai pembayaran transfer (tanggal bayar = tanggal transfer)
     * dengan bank asal, rekening asal & rekening tujuan dari konfirmasi.
     *
     * @throws DomainException sudah diputuskan / tagihan sudah lunas, batal, atau sisanya kurang
     */
    public function approve(User $actor, MitraPaymentConfirmation $confirmation, ?string $note = null): MitraPaymentConfirmation
    {
        return DB::transaction(function () use ($actor, $confirmation, $note) {
            $locked = MitraPaymentConfirmation::whereKey($confirmation->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw new DomainException('Konfirmasi ini sudah '.strtolower($locked->statusLabel()).'.');
            }

            try {
                $payment = $this->payments->record($locked->billing, [
                    'amount' => (float) $locked->amount,
                    'payment_date' => $locked->transfer_date->toDateString(),
                    'payment_method' => Payment::METHOD_TRANSFER,
                    'reference_number' => $locked->reference_number,
                    'notes' => trim('Konfirmasi mitra #'.$locked->id.($locked->notes ? ' · '.$locked->notes : '')),
                    'sender_bank' => $locked->sender_bank,
                    'sender_bank_name' => $locked->sender_bank_name,
                    'sender_account_number' => $locked->sender_account_number,
                    'sender_account_name' => $locked->sender_account_name,
                    'destination_account_id' => $locked->destination_account_id,
                    'transfer_date' => $locked->transfer_date->toDateString(),
                    'proof_path' => $locked->proof_path,
                ], $actor->id);
            } catch (ValidationException $e) {
                throw new DomainException(collect($e->errors())->flatten()->first() ?? 'Pembayaran tidak bisa dicatat.');
            }

            $locked->update([
                'status' => MitraPaymentConfirmation::STATUS_APPROVED,
                'decided_by' => $actor->id, 'decided_at' => now(),
                'decision_note' => $note, 'payment_id' => $payment->id,
            ]);
            $this->audit->record('mitra.payment_confirmation_approved', 'mitras', $locked, ['status' => 'pending'],
                ['status' => 'approved', 'payment_id' => $payment->id, 'decision_note' => $note],
                'Konfirmasi pembayaran mitra diterima '.$locked->billing->invoice_number);
            $this->center->syncApprovalStatus($locked->getMorphClass(), $locked->id, 'approved');
            $this->notifyMitra($locked, $actor, 'Pembayaran '.$locked->billing->invoice_number.' diterima');

            return $locked;
        });
    }

    public function reject(User $actor, MitraPaymentConfirmation $confirmation, string $note): MitraPaymentConfirmation
    {
        return DB::transaction(function () use ($actor, $confirmation, $note) {
            $locked = MitraPaymentConfirmation::whereKey($confirmation->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                throw new DomainException('Konfirmasi ini sudah '.strtolower($locked->statusLabel()).'.');
            }
            $locked->update([
                'status' => MitraPaymentConfirmation::STATUS_REJECTED,
                'decided_by' => $actor->id, 'decided_at' => now(), 'decision_note' => $note,
            ]);
            $this->audit->record('mitra.payment_confirmation_rejected', 'mitras', $locked, ['status' => 'pending'],
                ['status' => 'rejected', 'decision_note' => $note], 'Konfirmasi pembayaran mitra ditolak '.$locked->billing->invoice_number);
            $this->center->syncApprovalStatus($locked->getMorphClass(), $locked->id, 'rejected');
            $this->notifyMitra($locked, $actor, 'Konfirmasi pembayaran '.$locked->billing->invoice_number.' ditolak');

            return $locked;
        });
    }

    /** Pembayarannya dibatalkan karena salah catat (PaymentCancellationService): mitra dikabari dan bisa mengirim ulang. */
    public function void(MitraPaymentConfirmation $confirmation, User $actor, string $note): void
    {
        $confirmation->update(['status' => MitraPaymentConfirmation::STATUS_VOIDED, 'decision_note' => $note]);
        $this->notifyMitra($confirmation, $actor, 'Pembayaran '.$confirmation->billing->invoice_number.' dibatalkan');
    }

    public function proofResponse(MitraPaymentConfirmation $confirmation): StreamedResponse
    {
        $disk = Storage::disk(self::PROOF_DISK);
        abort_if(blank($confirmation->proof_path) || ! $disk->exists($confirmation->proof_path), 404);

        return $disk->response($confirmation->proof_path, 'bukti-transfer-'.$confirmation->id.'.'.pathinfo($confirmation->proof_path, PATHINFO_EXTENSION));
    }

    private function ensureOwnInvoice(CustomerService $service, Billing $billing): void
    {
        if ($billing->customer_service_id !== $service->id || ! $billing->isMitraInvoice()) {
            throw new DomainException('Invoice ini bukan milik Anda.');
        }
    }

    private function notifyMitra(MitraPaymentConfirmation $confirmation, User $actor, string $title): void
    {
        $userId = $confirmation->customerService?->customer?->mitra_user_id ?? $confirmation->submitted_by;
        if (! $userId) {
            return;
        }

        ActivityOccurred::dispatch([(int) $userId], [
            'category' => UserNotification::CATEGORY_ACTIVITY,
            'type' => 'mitra.payment_confirmation_decided',
            'module' => 'mitras',
            'title' => $title,
            'body' => 'Rp '.number_format((float) $confirmation->amount, 0, ',', '.').($confirmation->decision_note ? ' · '.$confirmation->decision_note : ''),
            'reference' => $confirmation->billing->invoice_number,
            'url' => route('mitra-portal.billings.show', $confirmation->billing_id),
            'subject_type' => $confirmation->getMorphClass(),
            'subject_id' => $confirmation->id,
            'actor_id' => $actor->id,
            'actor_name' => $actor->name,
            'dedupe_key' => 'mitra-payment-confirmation:'.$confirmation->id.':'.$confirmation->status,
        ]);
    }
}
