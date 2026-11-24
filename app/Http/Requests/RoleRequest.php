<?php

namespace App\Http\Requests;

use App\Support\Permissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi buat / ubah role (web & API). Hak akses dicek di route (perm:access.roles).
 */
class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('name')) {
            $this->merge(['name' => strtolower(trim(preg_replace('/\s+/', ' ', (string) $this->input('name'))))]);
        }

        $this->merge(['permissions' => array_values((array) $this->input('permissions', []))]);
    }

    public function rules(): array
    {
        $role = $this->route('role');

        return [
            'name' => [
                $role ? 'sometimes' : 'required',
                'string',
                'min:3',
                'max:50',
                'regex:/^[a-z0-9][a-z0-9 _-]*$/',
                Rule::unique('roles', 'name')->where('guard_name', 'web')->ignore($role?->id),
            ],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(Permissions::all())],
        ];
    }

    public function messages(): array
    {
        return [
            'name.regex' => 'Nama role hanya boleh huruf kecil, angka, spasi, tanda - dan _.',
            'name.unique' => 'Nama role sudah dipakai.',
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'nama role',
            'permissions' => 'permission',
            'permissions.*' => 'permission',
        ];
    }
}
