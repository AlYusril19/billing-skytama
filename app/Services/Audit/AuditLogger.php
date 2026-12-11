<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\CustomerAccount;
use App\Models\User;
use BackedEnum;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Pencatat audit trail (append-only).
 *
 * Dipanggil dari:
 * - trait Auditable  → created / updated / deleted / restored pada model master data;
 * - service bisnis   → event tingkat aksi (generate, suspend, pembayaran, konfigurasi);
 * - controller auth  → login, login gagal, logout.
 *
 * Nilai sensitif (password, token, API key) tidak pernah disimpan; NIK/NPWP
 * disamarkan sebagian.
 */
class AuditLogger
{
    /** Field yang selalu dibuang dari nilai lama/baru. */
    private const IGNORED = [
        'created_at', 'updated_at', 'deleted_at', 'created_by', 'updated_by',
        'remember_token', 'last_sync_at',
    ];

    /** Field yang disembunyikan total. */
    private const REDACTED = [
        'password', 'password_confirmation', 'current_password', 'token', 'api_token',
        'api_key', 'secret', 'fonnte_token', 'bot_token',
    ];

    /** Field yang disamarkan sebagian. */
    private const MASKED = ['nik', 'npwp'];

    private const MAX_STRING = 2000;

    private static int $muted = 0;

    /**
     * Catat satu aktivitas.
     *
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     * @param  array<string, mixed>  $meta
     */
    public function record(
        string $event,
        string $module,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        ?string $description = null,
        array $meta = [],
        ?User $actor = null,
    ): ?AuditLog {
        if (self::$muted > 0) {
            return null;
        }

        [$actorType, $user, $actorName] = $this->resolveActor($actor) + [2 => null];
        $request = $this->currentRequest();

        return AuditLog::create([
            'user_id' => $user?->getKey(),
            'user_name' => $user?->name ?? $actorName,
            'actor_type' => $actorType,
            'event' => $event,
            'module' => $module,
            'description' => $description ? Str::limit($description, 250) : null,
            'auditable_type' => $subject ? $subject->getMorphClass() : null,
            'auditable_id' => $subject?->getKey(),
            'old_values' => $old ? $this->clean($old) : null,
            'new_values' => $new ? $this->clean($new) : null,
            'meta' => $meta ? $this->clean($meta, keepIgnored: true) : null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') ?: null : null,
            'method' => $request?->method(),
            'url' => $request ? Str::limit($request->fullUrl(), 1000, '') : null,
        ]);
    }

    /** Event model standar dari trait Auditable. */
    public function modelEvent(string $event, Model $model, string $module): ?AuditLog
    {
        [$old, $new] = match ($event) {
            'created' => [null, $model->getAttributes()],
            'updated' => $this->dirtyPair($model),
            'deleted' => [$model->getAttributes(), null],
            'restored' => [null, ['deleted_at' => null]],
            default => [null, null],
        };

        if ($event === 'updated' && ($new === null || $this->clean($new) === [])) {
            return null; // hanya kolom teknis yang berubah
        }

        return $this->record($event, $module, $model, $old, $new, $this->describe($model));
    }

    /**
     * Jalankan callback tanpa mencatat audit (mis. aksi massal yang sudah
     * dicatat sebagai satu event ringkasan).
     */
    public static function withoutAuditing(callable $callback): mixed
    {
        self::$muted++;

        try {
            return $callback();
        } finally {
            self::$muted--;
        }
    }

    /** @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null} */
    private function dirtyPair(Model $model): array
    {
        $changes = array_diff_key($model->getChanges(), array_flip(self::IGNORED));

        if ($changes === []) {
            return [null, null];
        }

        $old = [];
        foreach (array_keys($changes) as $key) {
            $old[$key] = $model->getRawOriginal($key);
        }

        return [$old, $changes];
    }

    private function describe(Model $model): ?string
    {
        // Mis. "CUS000012 · Budi" agar mudah dicari di riwayat aktivitas.
        $parts = [];
        foreach (['invoice_number', 'service_number', 'customer_code', 'code', 'name', 'key'] as $attribute) {
            if (filled($model->getAttribute($attribute)) && count($parts) < 2) {
                $parts[] = (string) $model->getAttribute($attribute);
            }
        }

        return $parts === [] ? null : implode(' · ', $parts);
    }

    /** @return array{0: string, 1: ?User, 2?: ?string} */
    private function resolveActor(?User $actor): array
    {
        // Proses otomatis dari luar (mis. callback payment gateway) dicatat sebagai Sistem.
        if (! $actor && $this->currentRequest()?->attributes->get('audit_system')) {
            return [AuditLog::ACTOR_SYSTEM, null];
        }

        // Request dengan X-API-Key tidak pernah membawa user.
        if (! $actor && $this->currentRequest()?->attributes->get('api_key_principal')) {
            // Klien API per project dicatat namanya; key .env lama tanpa nama.
            $client = $this->currentRequest()->attributes->get('api_client');

            return [AuditLog::ACTOR_API_KEY, null, $client ? 'API '.$client->label() : null];
        }

        $user = $actor ?? Auth::user();

        if ($user instanceof User) {
            return [AuditLog::ACTOR_USER, $user];
        }

        // Phase 12: aksi pelanggan dari portal (guard terpisah dari admin).
        $customer = Auth::guard('customer')->user();

        if ($customer instanceof CustomerAccount) {
            return [AuditLog::ACTOR_CUSTOMER, null, 'Pelanggan '.$customer->displayName()];
        }

        return [app()->runningInConsole() && ! app()->runningUnitTests() ? AuditLog::ACTOR_SYSTEM : AuditLog::ACTOR_GUEST, null];
    }

    private function currentRequest(): ?Request
    {
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            return null;
        }

        return app()->bound('request') ? request() : null;
    }

    /** @param  array<string, mixed>  $values */
    private function clean(array $values, bool $keepIgnored = false): array
    {
        $clean = [];

        foreach ($values as $key => $value) {
            $lower = Str::lower((string) $key);

            if (! $keepIgnored && in_array($lower, self::IGNORED, true)) {
                continue;
            }

            if (in_array($lower, self::REDACTED, true) || Str::endsWith($lower, ['_token', '_secret', '_password'])) {
                $clean[$key] = '[disembunyikan]';

                continue;
            }

            if (in_array($lower, self::MASKED, true) && is_string($value) && $value !== '') {
                $clean[$key] = Str::mask($value, '*', 3, max(strlen($value) - 7, 1));

                continue;
            }

            $clean[$key] = $this->normalize($value);
        }

        return $clean;
    }

    private function normalize(mixed $value): mixed
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value->format('Y-m-d H:i:s'),
            $value instanceof BackedEnum => $value->value,
            is_array($value) => array_map(fn ($item) => $this->normalize($item), $value),
            is_string($value) => Str::limit($value, self::MAX_STRING),
            is_object($value) => method_exists($value, '__toString') ? (string) $value : null,
            default => $value,
        };
    }
}
