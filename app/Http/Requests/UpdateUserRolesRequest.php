<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi penetapan role ke user (web & API). Hak akses dicek di route (perm:access.users).
 */
class UpdateUserRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['roles' => array_values((array) $this->input('roles', []))]);
    }

    public function rules(): array
    {
        return [
            'roles' => ['array'],
            'roles.*' => ['string', Rule::exists('roles', 'name')->where('guard_name', 'web')],
        ];
    }

    public function attributes(): array
    {
        return ['roles' => 'role', 'roles.*' => 'role'];
    }
}
