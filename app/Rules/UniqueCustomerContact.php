<?php

namespace App\Rules;

use App\Models\Customer;
use App\Services\Notification\NotificationService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * No. HP / NPWP customer tidak boleh sama dengan customer lain (termasuk arsip).
 * Dibandingkan dalam bentuk ternormalisasi: "0857…", "62857…", "+62 857…" dianggap sama;
 * NPWP dibandingkan angkanya saja ("01.234.567.8-901.000" = "012345678901000").
 */
class UniqueCustomerContact implements ValidationRule
{
    public function __construct(private string $field, private ?int $ignoreId = null) {}

    public static function key(string $field, ?string $value): ?string
    {
        $value = trim((string) $value);

        if ($field === 'npwp') {
            $digits = preg_replace('/\D+/', '', $value);

            return $digits === '' ? null : $digits;
        }

        return $value === '' ? null : (NotificationService::normalizePhone($value) ?? mb_strtolower($value));
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $key = self::key($this->field, is_scalar($value) ? (string) $value : null);

        if ($key === null) {
            return;
        }

        // Bandingkan bentuk ternormalisasi. Tidak dipersempit dengan LIKE karena tanda baca
        // ("901.000", "0857-1234") bisa memotong angka; hanya satu kolom yang dibaca.
        $taken = Customer::withTrashed()
            ->when($this->ignoreId, fn ($q) => $q->whereKeyNot($this->ignoreId))
            ->whereNotNull($this->field)
            ->pluck($this->field)
            ->contains(fn ($other) => self::key($this->field, $other) === $key);

        if ($taken) {
            $label = $this->field === 'npwp' ? 'NPWP' : 'Nomor HP';
            $fail("{$label} sudah dipakai customer lain (termasuk arsip).");
        }
    }
}
