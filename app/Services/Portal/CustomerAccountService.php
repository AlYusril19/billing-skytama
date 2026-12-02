<?php

namespace App\Services\Portal;

use App\Events\NotificationCenter\ApprovalDecided;
use App\Events\NotificationCenter\ApprovalRequested;
use App\Models\Customer;
use App\Models\CustomerAccount;
use App\Models\CustomerAccountToken;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\LoginRateLimiter;
use App\Services\Notification\NotificationService;
use App\Services\Notification\PortalNotifier;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Siklus hidup akun portal pelanggan.
 *
 * Akun TIDAK pernah dibuat otomatis untuk semua customer. Dua jalur resmi:
 * 1. Admin mengundang customer → link aktivasi (sekali pakai, 24 jam) dikirim ke WhatsApp.
 * 2. Pelanggan mengajukan aktivasi mandiri (No. Pelanggan + NIK + No. HP harus cocok)
 *    → status "requested" → admin menyetujui → link aktivasi dikirim ke WhatsApp terdaftar.
 * Password selalu dibuat pelanggan sendiri lewat link aktivasi.
 */
class CustomerAccountService
{
    public function __construct(
        private PortalTokenService $tokens,
        private PortalNotifier $notifier,
        private AuditLogger $audit,
        private LoginRateLimiter $limiter,
    ) {}

    /** Aturan password portal (sama untuk aktivasi, reset, ganti password). */
    public static function passwordRules(): array
    {
        return ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()];
    }

    // ── Login ────────────────────────────────────────────────────────────────

    /**
     * Verifikasi login (No. Pelanggan atau No. HP + password).
     *
     * @throws ValidationException pesan generik; tidak membocorkan apakah akun ada
     */
    public function attempt(string $identifier, string $password, ?string $ip): CustomerAccount
    {
        $key = 'portal|'.Str::lower(trim($identifier));

        if ($this->limiter->tooManyAttempts($key, $ip)) {
            throw ValidationException::withMessages(['identifier' => $this->limiter->message($key, $ip)]);
        }

        $account = $this->findByIdentifier($identifier);
        // Hash tetap dicek walau akun tidak ada agar waktu respons tidak membocorkan keberadaan akun.
        $valid = Hash::check($password, $account?->password ?: '$2y$12$'.str_repeat('a', 53));

        if (! $account || ! $valid || ! $account->canLogin()) {
            $this->limiter->hit($key, $ip);
            $this->audit->record('portal.login_failed', 'portal', $account, null, null, null, [
                'identifier' => Str::mask(trim($identifier), '*', 3),
                'reason' => ! $account ? 'unknown' : (! $valid ? 'wrong_password' : 'inactive'),
            ]);

            throw ValidationException::withMessages([
                'identifier' => $account && $valid && $account->status === CustomerAccount::STATUS_DISABLED
                    ? 'Akun portal Anda dinonaktifkan. Silakan hubungi kami.'
                    : 'No. Pelanggan / No. HP atau password salah.',
            ]);
        }

        $this->limiter->clear($key, $ip);
        $account->forceFill(['last_login_at' => now(), 'last_login_ip' => $ip])->saveQuietly();

        return $account;
    }

    /** Cari akun berdasarkan No. Pelanggan atau No. HP (null bila tidak ada / No. HP dipakai lebih dari satu akun). */
    public function findByIdentifier(string $identifier): ?CustomerAccount
    {
        $identifier = trim($identifier);

        if ($identifier === '') {
            return null;
        }

        $byCode = CustomerAccount::query()
            ->whereHas('customer', fn ($q) => $q->where('customer_code', $identifier))
            ->with('customer')
            ->first();

        if ($byCode) {
            return $byCode;
        }

        $customerIds = $this->customersByPhone($identifier)->pluck('id');

        if ($customerIds->isEmpty()) {
            return null;
        }

        $accounts = CustomerAccount::query()->whereIn('customer_id', $customerIds)->with('customer')->get();

        return $accounts->count() === 1 ? $accounts->first() : null;
    }

    // ── Undangan & aktivasi ──────────────────────────────────────────────────

    /**
     * Undang customer ke portal (admin) — juga dipakai untuk mengirim ulang undangan.
     *
     * @return array{account: CustomerAccount, url: string, sent: bool}
     *
     * @throws DomainException
     */
    public function invite(Customer $customer, ?User $admin): array
    {
        if ($customer->trashed()) {
            throw new DomainException('Customer yang diarsipkan tidak dapat diundang ke portal.');
        }

        if (NotificationService::normalizePhone($customer->phone) === null) {
            throw new DomainException('No. HP customer kosong atau tidak valid.');
        }

        $account = DB::transaction(function () use ($customer, $admin) {
            $account = CustomerAccount::query()->where('customer_id', $customer->id)->lockForUpdate()->first();

            if ($account?->isActive()) {
                throw new DomainException('Akun portal customer ini sudah aktif. Gunakan reset password bila pelanggan lupa password.');
            }

            if ($account?->status === CustomerAccount::STATUS_DISABLED) {
                throw new DomainException('Akun portal customer ini dinonaktifkan. Aktifkan kembali terlebih dahulu.');
            }

            $account ??= new CustomerAccount(['customer_id' => $customer->id]);
            $wasRequested = $account->status === CustomerAccount::STATUS_REQUESTED;

            $account->fill([
                'status' => CustomerAccount::STATUS_INVITED,
                'invited_by' => $admin?->id,
                'invited_at' => now(),
            ] + ($wasRequested ? ['approved_by' => $admin?->id, 'approved_at' => now()] : []));
            $account->save();

            if ($wasRequested) {
                ApprovalDecided::dispatch('portal_activation', $account->id, 'approved', $admin?->id);
            }

            return $account;
        });

        $url = route('portal.activate', $this->tokens->issue($account, CustomerAccountToken::TYPE_ACTIVATION));
        $sent = (bool) rescue(fn () => $this->notifier->invitation($account, $url), null, report: false);

        $this->audit->record('portal.invited', 'portal', $account, null, ['status' => $account->status], $account->displayName(), [
            'sent_whatsapp' => $sent,
            'approved_request' => $account->approved_at !== null,
        ]);

        return ['account' => $account->fresh('customer'), 'url' => $url, 'sent' => $sent];
    }

    /**
     * Aktivasi mandiri: pelanggan mengajukan, admin menyetujui. Respons ke pelanggan selalu
     * generik (tidak membocorkan apakah data cocok) — hasil hanya untuk test & audit.
     */
    public function requestActivation(string $customerCode, string $nik, string $phone): bool
    {
        $customer = Customer::query()
            ->where('customer_code', trim($customerCode))
            ->where('nik', preg_replace('/\D/', '', $nik))
            ->first();

        $normalized = NotificationService::normalizePhone($phone);

        if (! $customer || $normalized === null || NotificationService::normalizePhone($customer->phone) !== $normalized) {
            $this->audit->record('portal.activation_requested', 'portal', null, null, null, null, [
                'matched' => false,
                'customer_code' => mb_substr(trim($customerCode), 0, 30),
            ]);

            return false;
        }

        $account = DB::transaction(function () use ($customer, $normalized) {
            if (CustomerAccount::query()->where('customer_id', $customer->id)->lockForUpdate()->exists()) {
                return null; // sudah punya akun / permintaan: tidak membuat ulang
            }

            return CustomerAccount::create([
                'customer_id' => $customer->id,
                'status' => CustomerAccount::STATUS_REQUESTED,
                'request_phone' => $normalized,
                'requested_at' => now(),
            ]);
        });

        $this->audit->record('portal.activation_requested', 'portal', $account ?? $customer, null, null, $customer->customer_code, [
            'matched' => true,
            'created' => $account !== null,
        ]);

        if ($account) {
            rescue(fn () => $this->notifier->activationRequested($account->load('customer')), report: false);
            ApprovalRequested::dispatch('portal_activation', $account->id, null);
        }

        return $account !== null;
    }

    /** Tolak permintaan aktivasi mandiri (akun dihapus agar pelanggan bisa mengajukan lagi). */
    public function rejectRequest(CustomerAccount $account, User $admin, string $reason): void
    {
        if ($account->status !== CustomerAccount::STATUS_REQUESTED) {
            throw new DomainException('Hanya permintaan aktivasi yang menunggu persetujuan yang dapat ditolak.');
        }

        $this->audit->record('portal.activation_rejected', 'portal', $account->customer, ['status' => $account->status], null,
            $account->displayName(), ['reason' => $reason]);
        $account->delete();
        ApprovalDecided::dispatch('portal_activation', $account->id, 'rejected', $admin->id, $reason);
    }

    /**
     * Pelanggan membuat password lewat link aktivasi.
     *
     * @throws DomainException link tidak berlaku
     */
    public function activate(string $plainToken, string $password): CustomerAccount
    {
        $token = $this->tokens->find($plainToken, CustomerAccountToken::TYPE_ACTIVATION);
        $account = $token?->account;

        if (! $token || ! $account || $account->status !== CustomerAccount::STATUS_INVITED || $account->customer?->trashed()) {
            throw new DomainException('Link aktivasi tidak berlaku atau sudah dipakai. Minta link baru ke admin.');
        }

        return DB::transaction(function () use ($token, $account, $password) {
            if (! $this->tokens->consume($token)) {
                throw new DomainException('Link aktivasi sudah dipakai.');
            }

            $account->forceFill([
                'password' => $password,
                'status' => CustomerAccount::STATUS_ACTIVE,
                'activated_at' => now(),
                'password_changed_at' => now(),
            ])->save();

            $this->audit->record('portal.activated', 'portal', $account, null, ['status' => 'active'], $account->displayName());

            return $account;
        });
    }

    // ── Password ─────────────────────────────────────────────────────────────

    /**
     * Kirim link reset ke WhatsApp terdaftar. Selalu "berhasil" bagi pemanggil
     * (tidak membocorkan keberadaan akun); dibatasi 3x per 15 menit per akun.
     */
    public function sendResetLink(string $identifier): bool
    {
        $account = $this->findByIdentifier($identifier);

        if (! $account || ! $account->canLogin()) {
            return false;
        }

        $key = 'portal-reset:'.$account->id;

        if (RateLimiter::tooManyAttempts($key, 3)) {
            return false;
        }

        RateLimiter::hit($key, 900);

        $url = route('portal.password.reset', $this->tokens->issue($account, CustomerAccountToken::TYPE_RESET));
        $sent = (bool) rescue(fn () => $this->notifier->passwordReset($account, $url), null, report: false);

        $this->audit->record('portal.password_reset_requested', 'portal', $account, null, null, $account->displayName(), ['sent_whatsapp' => $sent]);

        return $sent;
    }

    /** @throws DomainException link tidak berlaku */
    public function resetPassword(string $plainToken, string $password): CustomerAccount
    {
        $token = $this->tokens->find($plainToken, CustomerAccountToken::TYPE_RESET);
        $account = $token?->account;

        if (! $token || ! $account || ! $account->canLogin()) {
            throw new DomainException('Link reset password tidak berlaku atau sudah dipakai.');
        }

        return DB::transaction(function () use ($token, $account, $password) {
            if (! $this->tokens->consume($token)) {
                throw new DomainException('Link reset password sudah dipakai.');
            }

            $account->forceFill(['password' => $password, 'password_changed_at' => now()])->save();
            // Semua sesi & token API lain berakhir (sesi dicek lewat password_changed_at).
            $this->tokens->revokeAll($account);
            $this->audit->record('portal.password_reset', 'portal', $account, null, null, $account->displayName());

            return $account;
        });
    }

    /** @throws ValidationException password lama salah */
    public function changePassword(CustomerAccount $account, string $current, string $password, ?int $keepTokenId = null): void
    {
        if (! Hash::check($current, (string) $account->password)) {
            throw ValidationException::withMessages(['current_password' => 'Password lama salah.']);
        }

        $account->forceFill(['password' => $password, 'password_changed_at' => now()])->save();
        $this->tokens->revokeAll($account, $keepTokenId);
        $this->audit->record('portal.password_changed', 'portal', $account, null, null, $account->displayName());
    }

    // ── Admin: nonaktif / aktif ──────────────────────────────────────────────

    public function disable(CustomerAccount $account, User $admin, string $reason): void
    {
        $old = $account->status;
        $account->forceFill([
            'status' => CustomerAccount::STATUS_DISABLED,
            'disabled_reason' => $reason,
            'disabled_by' => $admin->id,
            'disabled_at' => now(),
        ])->save();
        $account->tokens()->delete();

        $this->audit->record('portal.disabled', 'portal', $account, ['status' => $old], ['status' => 'disabled'], $account->displayName(), ['reason' => $reason]);
    }

    public function enable(CustomerAccount $account, User $admin): void
    {
        if ($account->status !== CustomerAccount::STATUS_DISABLED) {
            throw new DomainException('Akun ini tidak dalam status nonaktif.');
        }

        // Akun yang belum pernah membuat password kembali ke status diundang.
        $status = filled($account->password) ? CustomerAccount::STATUS_ACTIVE : CustomerAccount::STATUS_INVITED;
        $account->forceFill(['status' => $status, 'disabled_reason' => null, 'disabled_by' => null, 'disabled_at' => null])->save();

        $this->audit->record('portal.enabled', 'portal', $account, ['status' => 'disabled'], ['status' => $status], $account->displayName());
    }

    // ── Profil ───────────────────────────────────────────────────────────────

    /** Email boleh diubah langsung oleh pelanggan (kebijakan perusahaan). */
    public function updateEmail(CustomerAccount $account, ?string $email): Customer
    {
        $customer = $account->customer;
        $old = $customer->email;

        if ($old !== $email) {
            $customer->update(['email' => $email]);
            $this->audit->record('portal.email_changed', 'portal', $customer, ['email' => $old], ['email' => $email], $customer->customer_code);
        }

        return $customer;
    }

    /** Customer aktif (tidak diarsipkan) dengan No. HP yang sama setelah normalisasi. */
    private function customersByPhone(string $phone)
    {
        $normalized = NotificationService::normalizePhone($phone);

        if ($normalized === null) {
            return collect();
        }

        // Kandidat: nomor yang berakhiran 4 digit sama (format penulisan nomor bisa berbeda-beda).
        return Customer::query()
            ->where('phone', 'like', '%'.substr($normalized, -4))
            ->get(['id', 'phone'])
            ->filter(fn (Customer $c) => NotificationService::normalizePhone($c->phone) === $normalized)
            ->values();
    }
}
