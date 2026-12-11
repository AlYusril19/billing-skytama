<?php

namespace App\Services\Integration;

use App\Models\ApiClient;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Permissions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Klien API per project. API key dibuat acak, ditampilkan sekali, disimpan sebagai sha256.
 * Key .env (BILLING_API_KEY) tetap berlaku sebagai fallback (lihat AuthenticateApi).
 */
class ApiClientService
{
    public const KEY_PREFIX = 'skb_';

    public function __construct(private AuditLogger $audit) {}

    /** Default izin project baru: hanya baca (sama dengan key .env tanpa BILLING_API_PERMISSIONS). */
    public static function defaultPermissions(): array
    {
        return array_values(array_filter(Permissions::all(), fn ($p) => Str::endsWith($p, '.view') && $p !== 'audit.view'));
    }

    /**
     * @return array{client: ApiClient, key: string}
     */
    public function create(array $input, ?User $actor = null): array
    {
        $data = $this->validate($input);
        $key = $this->generateKey();

        $client = DB::transaction(function () use ($data, $key, $actor) {
            $client = ApiClient::create($data + [
                'key_prefix' => Str::substr($key, 0, 12),
                'key_hash' => hash('sha256', $key),
                'key_rotated_at' => now(),
                'created_by' => $actor?->id,
                'updated_by' => $actor?->id,
            ]);

            $this->audit->record('api_client.created', 'api_clients', $client, null, $this->auditView($client),
                'Klien API '.$client->label().' dibuat', actor: $actor);

            return $client;
        });

        return ['client' => $client, 'key' => $key];
    }

    public function update(ApiClient $client, array $input, ?User $actor = null): ApiClient
    {
        $data = $this->validate($input, $client);
        $before = $this->auditView($client);

        $client->fill($data + ['updated_by' => $actor?->id])->save();

        $after = $this->auditView($client);
        $old = array_diff_assoc(array_map('json_encode', $before), array_map('json_encode', $after));

        if ($old !== []) {
            $this->audit->record('api_client.updated', 'api_clients', $client,
                array_intersect_key($before, $old), array_intersect_key($after, $old),
                'Klien API '.$client->label().' diubah', actor: $actor);
        }

        return $client;
    }

    /** Ganti API key (key lama langsung tidak berlaku). */
    public function regenerate(ApiClient $client, ?User $actor = null): string
    {
        $key = $this->generateKey();

        $client->forceFill([
            'key_prefix' => Str::substr($key, 0, 12),
            'key_hash' => hash('sha256', $key),
            'key_rotated_at' => now(),
            'updated_by' => $actor?->id,
        ])->save();

        $this->audit->record('api_client.key_rotated', 'api_clients', $client, null, null,
            'API key '.$client->label().' diganti', actor: $actor);

        return $key;
    }

    public function setActive(ApiClient $client, bool $active, ?User $actor = null): ApiClient
    {
        if ($client->is_active !== $active) {
            $client->forceFill(['is_active' => $active, 'updated_by' => $actor?->id])->save();
            $this->audit->record($active ? 'api_client.enabled' : 'api_client.disabled', 'api_clients', $client,
                ['is_active' => ! $active], ['is_active' => $active],
                'Klien API '.$client->label().($active ? ' diaktifkan' : ' dinonaktifkan'), actor: $actor);
        }

        return $client;
    }

    public function delete(ApiClient $client, ?User $actor = null): void
    {
        $this->audit->record('api_client.deleted', 'api_clients', $client, $this->auditView($client), null,
            'Klien API '.$client->label().' dihapus', actor: $actor);
        $client->delete();
    }

    /**
     * Cari klien dari API key. null = bukan key project (lanjut cek key .env).
     * Tabel belum ada (deploy sebelum migrate) → null.
     */
    public function findByKey(string $key): ?ApiClient
    {
        if (! Str::startsWith($key, self::KEY_PREFIX)) {
            return null;
        }

        try {
            return ApiClient::where('key_hash', hash('sha256', $key))->first();
        } catch (Throwable) {
            return null;
        }
    }

    /** Catat pemakaian terakhir (paling sering sekali per menit agar tidak menulis DB tiap request). */
    public function touch(ApiClient $client, ?string $ip): void
    {
        if ($client->last_used_at && $client->last_used_at->gt(now()->subMinute()) && $client->last_used_ip === $ip) {
            return;
        }

        ApiClient::whereKey($client->id)->update(['last_used_at' => now(), 'last_used_ip' => $ip]);
    }

    /** Permission efektif klien (hanya yang masih ada di daftar permission). */
    public function permissionsFor(ApiClient $client): array
    {
        return array_values(array_intersect(Permissions::all(), $client->permissionList()));
    }

    private function generateKey(): string
    {
        return self::KEY_PREFIX.Str::random(48);
    }

    private function validate(array $input, ?ApiClient $client = null): array
    {
        if (isset($input['allowed_ips']) && is_string($input['allowed_ips'])) {
            $input['allowed_ips'] = preg_split('/[\s,;]+/', $input['allowed_ips'], -1, PREG_SPLIT_NO_EMPTY);
        }

        if (isset($input['code']) && is_string($input['code'])) {
            $input['code'] = Str::lower(trim($input['code']));
        }

        $data = Validator::make($input, [
            'code' => [$client ? 'sometimes' : 'required', 'string', 'min:2', 'max:40', 'regex:/^[a-z0-9][a-z0-9_-]*$/',
                Rule::unique('api_clients', 'code')->ignore($client?->id)],
            'name' => [$client ? 'sometimes' : 'required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*' => ['string', Rule::in(Permissions::all())],
            'allowed_ips' => ['nullable', 'array', 'max:50'],
            'allowed_ips.*' => ['string', 'max:50', function ($attribute, $value, $fail) {
                if (! $this->validIpOrCidr($value)) {
                    $fail("{$value} bukan IP / CIDR yang valid.");
                }
            }],
            'is_active' => ['sometimes', 'boolean'],
        ], [
            'code.regex' => 'Kode project hanya huruf kecil, angka, - dan _ (mis. web-teknisi).',
            'code.unique' => 'Kode project sudah dipakai.',
        ], [
            'code' => 'kode project', 'name' => 'nama', 'permissions' => 'hak akses', 'allowed_ips' => 'whitelist IP',
        ])->validate();

        if (! $client && ! array_key_exists('permissions', $data)) {
            $data['permissions'] = self::defaultPermissions();
        }

        if (array_key_exists('permissions', $data)) {
            $data['permissions'] = array_values(array_intersect(Permissions::all(), $data['permissions'] ?? []));
        }

        if (array_key_exists('allowed_ips', $data)) {
            $data['allowed_ips'] = array_values(array_unique($data['allowed_ips'] ?? [])) ?: null;
        }

        return $data;
    }

    private function validIpOrCidr(string $value): bool
    {
        [$ip, $mask] = array_pad(explode('/', $value, 2), 2, null);

        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        if ($mask === null) {
            return true;
        }

        $max = str_contains($ip, ':') ? 128 : 32;

        return ctype_digit($mask) && (int) $mask >= 0 && (int) $mask <= $max;
    }

    private function auditView(ApiClient $client): array
    {
        return [
            'code' => $client->code,
            'name' => $client->name,
            'description' => $client->description,
            'permissions' => $client->permissionList(),
            'allowed_ips' => $client->ipList(),
            'is_active' => (bool) $client->is_active,
        ];
    }
}
