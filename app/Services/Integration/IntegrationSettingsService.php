<?php

namespace App\Services\Integration;

use App\Models\IntegrationSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Integrations;
use DomainException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pengaturan koneksi ke sistem lain dari web (menimpa .env saat runtime).
 *
 * - Disimpan di tabel integration_settings, satu baris per field. Tidak ada baris = pakai .env.
 * - Rahasia (token / API key) dienkripsi dengan APP_KEY dan tidak pernah dikembalikan utuh.
 * - Diterapkan ke config() saat boot (IntegrationServiceProvider), jadi aman dengan
 *   `php artisan config:cache`. Cache menyimpan nilai mentah (rahasia tetap terenkripsi)
 *   dan di-flush setiap kali disimpan.
 * - Tabel belum ada (migrate awal / test) → diam-diam memakai .env.
 */
class IntegrationSettingsService
{
    public const CACHE_KEY = 'integration_settings:v1';

    /** Nilai config sebelum ditimpa (= nilai dari .env / bawaan), per path config. */
    private array $envDefaults = [];

    private bool $snapshotTaken = false;

    public function __construct(
        private ConnectionTester $tester,
        private AuditLogger $audit,
    ) {}

    /** Terapkan nilai dari web ke config(). Dipanggil saat boot & setelah disimpan. */
    public function applyToConfig(): void
    {
        $this->snapshotEnvDefaults();

        foreach ($this->storedValues() as $service => $values) {
            foreach ($values as $key => $value) {
                $definition = Integrations::fields($service)[$key] ?? null;

                if ($definition !== null) {
                    config([$definition['config'] => $this->cast($definition, $value)]);
                }
            }
        }
    }

    /**
     * Ringkasan tiap koneksi untuk halaman / API: nilai efektif (rahasia disamarkan) & sumbernya.
     *
     * @return array<string, array<string, mixed>>
     */
    public function overview(): array
    {
        $this->snapshotEnvDefaults();
        $stored = $this->storedValues();
        $result = [];

        foreach (Integrations::CONNECTIONS as $service => $connection) {
            $fields = [];

            foreach ($connection['fields'] as $key => $definition) {
                $fromWeb = array_key_exists($key, $stored[$service] ?? []);
                $env = $this->envDefaults[$definition['config']] ?? null;
                $secret = $definition['type'] === 'secret';

                $fields[$key] = [
                    'key' => $key,
                    'label' => $definition['label'],
                    'type' => $definition['type'],
                    'help' => $definition['help'] ?? null,
                    'options' => $definition['options'] ?? null,
                    'min' => $definition['min'] ?? null,
                    'max' => $definition['max'] ?? null,
                    'env_name' => $definition['env'],
                    'source' => $fromWeb ? 'web' : 'env',
                    // Nilai dari web untuk form (rahasia tidak pernah dikirim balik).
                    'web_value' => $fromWeb && ! $secret ? $this->formValue($definition, $stored[$service][$key]) : null,
                    'has_web_secret' => $fromWeb && $secret,
                    'env_display' => $this->display($definition, $env),
                    'effective_display' => $this->display($definition, config($definition['config'])),
                ];
            }

            $result[$service] = [
                'service' => $service,
                'label' => $connection['label'],
                'icon' => $connection['icon'],
                'description' => $connection['description'],
                'uses_web' => isset($stored[$service]) && $stored[$service] !== [],
                'updated_at' => $this->lastUpdated($service),
                'fields' => $fields,
            ];
        }

        return $result;
    }

    /**
     * Simpan pengaturan satu koneksi. Hanya field yang dikirim yang diproses (boleh sebagian).
     * Field dikirim kosong = kembali ke .env; rahasia kosong = tidak diubah
     * (kirim clear[key]=1 untuk menghapus rahasia dari web).
     *
     * @param  array<string, mixed>  $input
     * @return array{changed: list<string>, test: ?array{ok: bool, message: string}}
     *
     * @throws ValidationException
     * @throws DomainException
     */
    public function save(string $service, array $input, ?User $actor = null, string $via = 'web'): array
    {
        $fields = $this->fieldsOrFail($service);
        $data = $this->validate($service, $fields, $input);
        $clear = array_keys(array_filter((array) ($input['clear'] ?? [])));

        $current = $this->storedValues()[$service] ?? [];
        $upserts = [];
        $deletes = [];

        foreach ($fields as $key => $definition) {
            $value = $data[$key] ?? null;

            if ($definition['type'] === 'secret') {
                if (in_array($key, $clear, true)) {
                    if (array_key_exists($key, $current)) {
                        $deletes[] = $key;
                    }
                } elseif ($value !== null) {
                    if (($current[$key] ?? null) !== $value) {
                        $upserts[$key] = $value;
                    }
                }

                continue;
            }

            if (! array_key_exists($key, $input)) {
                continue;
            }

            if ($value === null) {
                if (array_key_exists($key, $current)) {
                    $deletes[] = $key;
                }
            } elseif (($current[$key] ?? null) !== $value) {
                $upserts[$key] = $value;
            }
        }

        if ($upserts === [] && $deletes === []) {
            return ['changed' => [], 'test' => null];
        }

        $this->persist($service, $upserts, $deletes, $current, $actor, $via);

        return ['changed' => array_values(array_merge(array_keys($upserts), $deletes)), 'test' => null];
    }

    /** Hapus semua nilai web satu koneksi (kembali ke .env). */
    public function reset(string $service, ?User $actor = null, string $via = 'web'): int
    {
        $this->fieldsOrFail($service);
        $current = $this->storedValues()[$service] ?? [];

        if ($current === []) {
            return 0;
        }

        $this->persist($service, [], array_keys($current), $current, $actor, $via, reset: true);

        return count($current);
    }

    /**
     * Tes koneksi memakai nilai efektif, ditimpa nilai kandidat dari form (belum disimpan).
     *
     * @param  array<string, mixed>  $candidate
     * @return array{ok: bool, message: string}
     */
    public function test(string $service, array $candidate = []): array
    {
        $fields = $this->fieldsOrFail($service);
        $values = [];

        foreach ($fields as $key => $definition) {
            $value = $candidate[$key] ?? null;
            $values[$key] = ($value === null || $value === '')
                ? config($definition['config'])
                : $this->cast($definition, (string) $value);
        }

        return $this->tester->test($service, $values);
    }

    /** Nilai .env (sebelum ditimpa web) untuk satu path config. */
    public function envDefault(string $configPath): mixed
    {
        $this->snapshotEnvDefaults();

        return $this->envDefaults[$configPath] ?? null;
    }

    public function flushCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (Throwable) {
            // cache belum siap (mis. tabel cache belum dimigrasi)
        }
    }

    // ── internal ─────────────────────────────────────────────────────────

    private function persist(string $service, array $upserts, array $deletes, array $current, ?User $actor, string $via, bool $reset = false): void
    {
        $fields = Integrations::fields($service);

        DB::transaction(function () use ($service, $upserts, $deletes, $current, $actor, $fields, $via, $reset) {
            foreach ($upserts as $key => $value) {
                $secret = $fields[$key]['type'] === 'secret';

                IntegrationSetting::updateOrCreate(
                    ['service' => $service, 'key' => $key],
                    ['value' => $secret ? Crypt::encryptString($value) : $value, 'is_secret' => $secret, 'updated_by' => $actor?->id],
                );
            }

            if ($deletes !== []) {
                IntegrationSetting::where('service', $service)->whereIn('key', $deletes)->delete();
            }

            [$old, $new] = $this->auditPair($fields, $upserts, $deletes, $current);

            $this->audit->record(
                $reset ? 'integration.reset' : 'integration.updated',
                'integrations',
                null,
                $old,
                $new,
                $reset
                    ? 'Koneksi '.Integrations::label($service).' dikembalikan ke .env'
                    : 'Koneksi '.Integrations::label($service).' diubah',
                ['service' => $service, 'via' => $via],
                $actor,
            );
        });

        $this->flushCache();

        // Field yang dihapus kembali ke nilai .env di request ini juga.
        foreach ($deletes as $key) {
            $path = $fields[$key]['config'];
            config([$path => $this->envDefaults[$path] ?? null]);
        }

        $this->applyToConfig();
    }

    /** Nilai lama/baru untuk audit; rahasia tidak pernah dicatat. */
    private function auditPair(array $fields, array $upserts, array $deletes, array $current): array
    {
        $old = [];
        $new = [];

        foreach ($upserts as $key => $value) {
            $secret = $fields[$key]['type'] === 'secret';
            $old[$key] = $secret ? (array_key_exists($key, $current) ? '[rahasia lama]' : '(.env)') : ($current[$key] ?? '(.env)');
            $new[$key] = $secret ? '[rahasia baru]' : $value;
        }

        foreach ($deletes as $key) {
            $secret = $fields[$key]['type'] === 'secret';
            $old[$key] = $secret ? '[rahasia lama]' : ($current[$key] ?? null);
            $new[$key] = '(.env)';
        }

        return [$old, $new];
    }

    /** @return array<string, array<string, mixed>> */
    private function fieldsOrFail(string $service): array
    {
        if (! Integrations::exists($service)) {
            throw new DomainException('Koneksi tidak dikenal.');
        }

        return Integrations::fields($service);
    }

    /**
     * Validasi & normalisasi input menjadi string (null = kosong / pakai .env).
     *
     * @return array<string, ?string>
     */
    private function validate(string $service, array $fields, array $input): array
    {
        $rules = [];

        foreach ($fields as $key => $definition) {
            $rules[$key] = match ($definition['type']) {
                'url' => ['nullable', 'string', 'max:255', 'url:http,https'],
                'int' => ['nullable', 'integer', 'min:'.$definition['min'], 'max:'.$definition['max']],
                'bool' => ['nullable', 'in:0,1'],
                'select' => ['nullable', 'in:'.implode(',', array_keys($definition['options']))],
                'secret' => ['nullable', 'string', 'max:500'],
                default => ['nullable', 'string', 'max:255'],
            };
        }

        $labels = array_map(fn ($definition) => $definition['label'], $fields);
        $data = Validator::make($input, $rules, [], $labels)->validate();

        $normalized = [];
        foreach ($fields as $key => $definition) {
            $value = $data[$key] ?? null;
            $value = is_bool($value) ? ($value ? '1' : '0') : ($value === null ? null : trim((string) $value));

            if ($value !== null && $definition['type'] === 'url') {
                $value = rtrim($value, '/');
            }

            $normalized[$key] = $value === '' ? null : $value;
        }

        return $normalized;
    }

    /**
     * Nilai tersimpan per koneksi (rahasia sudah didekripsi, hanya di memori).
     *
     * @return array<string, array<string, string>>
     */
    private function storedValues(): array
    {
        try {
            $rows = Cache::rememberForever(self::CACHE_KEY, fn () => IntegrationSetting::query()
                ->get(['service', 'key', 'value', 'is_secret'])
                ->map(fn ($row) => [$row->service, $row->key, $row->getRawOriginal('value'), (bool) $row->is_secret])
                ->all());
        } catch (Throwable) {
            return []; // tabel / cache belum ada → .env
        }

        $values = [];
        foreach ($rows as [$service, $key, $value, $secret]) {
            if ($value === null) {
                continue;
            }

            if ($secret) {
                try {
                    $value = Crypt::decryptString($value);
                } catch (DecryptException) {
                    Log::warning("Pengaturan koneksi {$service}.{$key} tidak bisa didekripsi (APP_KEY berubah?). Memakai .env.");

                    continue;
                }
            }

            $values[$service][$key] = $value;
        }

        return $values;
    }

    private function snapshotEnvDefaults(): void
    {
        if ($this->snapshotTaken) {
            return;
        }

        foreach (Integrations::CONNECTIONS as $connection) {
            foreach ($connection['fields'] as $definition) {
                $this->envDefaults[$definition['config']] = config($definition['config']);
            }
        }

        $this->snapshotTaken = true;
    }

    private function cast(array $definition, string $value): mixed
    {
        return match ($definition['type']) {
            'int' => (int) $value,
            'bool' => $value === '1',
            default => $value,
        };
    }

    private function formValue(array $definition, string $value): string
    {
        return $value;
    }

    private function display(array $definition, mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($definition['type']) {
            'secret' => self::mask((string) $value),
            'bool' => $value ? 'Ya' : 'Tidak',
            'select' => $definition['options'][(string) $value] ?? (string) $value,
            default => (string) $value,
        };
    }

    /** "abcd••••••wxyz" — cukup untuk mengenali, tidak cukup untuk dipakai. */
    public static function mask(string $secret): string
    {
        $length = mb_strlen($secret);

        if ($length <= 8) {
            return str_repeat('•', 8);
        }

        return mb_substr($secret, 0, 3).str_repeat('•', 8).mb_substr($secret, -3);
    }

    private function lastUpdated(string $service): ?string
    {
        try {
            $at = IntegrationSetting::where('service', $service)->max('updated_at');
        } catch (Throwable) {
            return null;
        }

        return $at ? (string) $at : null;
    }
}
