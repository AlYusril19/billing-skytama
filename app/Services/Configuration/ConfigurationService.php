<?php

namespace App\Services\Configuration;

use App\Models\Configuration;
use Illuminate\Support\Facades\DB;

class ConfigurationService
{
    /**
     * Mengambil satu konfigurasi berdasarkan key.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return Configuration::query()
            ->where('key', $key)
            ->value('value') ?? $default;
    }

    /**
     * Menyimpan atau memperbarui konfigurasi.
     */
    public function set(
        string $key,
        mixed $value,
        string $group = 'general',
        string $type = 'string',
        ?string $description = null
    ): Configuration {
        return Configuration::updateOrCreate(
            [
                'key' => $key,
            ],
            [
                'value' => $value,
                'group' => $group,
                'type' => $type,
                'description' => $description,
            ]
        );
    }

    /**
     * Mengambil konfigurasi berdasarkan group.
     */
    public function getByGroup(string $group)
    {
        return Configuration::query()
            ->where('group', $group)
            ->orderBy('key')
            ->get();
    }
    public function updateMultiple(array $configurations): void
    {
        DB::transaction(function () use ($configurations) {

            // Audit (Phase 10): catat hanya key yang nilainya benar-benar berubah.
            $before = Configuration::query()
                ->whereIn('key', array_keys($configurations))
                ->pluck('value', 'key');

            $old = [];
            $new = [];
            foreach ($configurations as $key => $value) {
                if ($before->has($key) && (string) $before[$key] !== (string) $value) {
                    $old[$key] = $before[$key];
                    $new[$key] = $value;
                }
            }

            if ($new !== []) {
                app(\App\Services\Audit\AuditLogger::class)->record(
                    'configuration.updated', 'configurations', null, $old, $new,
                    count($new).' pengaturan diubah'
                );
            }

            foreach ($configurations as $key => $value) {

                Configuration::where('key', $key)
                    ->update([
                        'value' => $value,
                    ]);

            }

        });
    }
}