<?php

namespace Landing\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Landing\Support\RichText;

/**
 * Dasar FormRequest landing. Hak akses dicek middleware `perm:` di route,
 * jadi authorize() selalu true di sini.
 */
abstract class LandingRequest extends FormRequest
{
    /** Tautan tombol: URL http(s), path relatif "/..." atau anchor "#...". Skema lain (javascript:, data:) ditolak. */
    public const LINK_RULE = 'regex:/^(https?:\/\/[^\s]+|\/[^\s]*|#[\w\-]*)$/i';

    public function authorize(): bool
    {
        return true;
    }

    /** Checkbox / "1"/"0"/"true" → boolean; kosong → $default. */
    protected function booleanField(string $key, bool $default = false): void
    {
        $this->merge([$key => $this->has($key) ? filter_var($this->input($key), FILTER_VALIDATE_BOOLEAN) : $default]);
    }

    /** Konten editor kaya → HTML yang sudah disanitasi (lihat RichText). */
    protected function richFields(string ...$keys): void
    {
        foreach ($keys as $key) {
            if ($this->has($key) && is_string($this->input($key))) {
                $this->merge([$key => RichText::clean($this->input($key))]);
            }
        }
    }

    /** Textarea satu-item-per-baris atau array → list string bersih. */
    protected function linesField(string $key): void
    {
        if (! $this->has($key)) {
            return;
        }
        $value = $this->input($key);
        $lines = is_array($value) ? $value : preg_split('/\R/', (string) $value);
        $this->merge([$key => array_values(array_filter(array_map(fn ($l) => trim((string) $l), $lines), fn ($l) => $l !== ''))]);
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'max' => ':attribute maksimal :max karakter.',
            'regex' => 'Format :attribute tidak valid.',
            'url' => ':attribute harus berupa URL yang valid (diawali https://).',
            'after_or_equal' => ':attribute harus sama atau setelah :date.',
            'in' => 'Pilihan :attribute tidak valid.',
            'integer' => ':attribute harus berupa angka.',
            'date' => ':attribute harus berupa tanggal.',
        ];
    }
}
