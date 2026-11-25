<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreServicePackageRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'service_catalog_id' => [
                'required',
                'exists:service_catalogs,id',
            ],

            'name' => [
                'required',
                'string',
                'max:100',
            ],

            'download_speed' => [
                'required',
                'integer',
                'min:1',
            ],

            'upload_speed' => [
                'required',
                'integer',
                'min:1',
            ],

            'monthly_price' => [
                'required',
                'numeric',
                'min:0',
            ],

            'installation_fee' => [
                'nullable',
                'numeric',
                'min:0',
            ],

            'description' => [
                'nullable',
                'string',
            ],
            'is_active' => [
                'required',
                'boolean',
            ],
        ];
    }

    /**
     * Biaya instalasi kosong = gratis (kolom database tidak boleh NULL);
     * status default aktif bila tidak dikirim.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'installation_fee' => $this->filled('installation_fee') ? $this->input('installation_fee') : 0,
            'is_active' => $this->input('is_active', 1),
        ]);
    }
}
