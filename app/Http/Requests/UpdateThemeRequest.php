<?php

namespace App\Http\Requests;

use App\Services\Appearance\ThemeService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateThemeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // setiap pengguna hanya mengubah temanya sendiri
    }

    public function rules(): array
    {
        $rules = [
            'reset' => ['sometimes', 'boolean'],
            'accent' => ['sometimes', 'string', 'regex:/\A#[0-9a-fA-F]{6}\z/'],
        ];
        foreach (ThemeService::OPTIONS as $key => $allowed) {
            $rules[$key] = ['sometimes', 'string', Rule::in(array_keys($allowed))];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'accent.regex' => 'Warna utama harus berupa kode warna, contoh #696cff.',
            '*.in' => 'Pilihan tampilan tidak dikenal.',
        ];
    }
}
