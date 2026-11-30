<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Simpan / ubah router MikroTik. Password wajib saat tambah, opsional saat ubah. */
class NetworkRouterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // Form web selalu mengirim 0/1 (hidden input); API boleh tidak mengirim (nilai lama / default tetap).
        foreach (['use_ssl', 'is_active'] as $flag) {
            if ($this->has($flag)) {
                $this->merge([$flag => $this->boolean($flag)]);
            }
        }
    }

    public function rules(): array
    {
        $creating = $this->route('router') === null;

        return [
            'name' => ['required', 'string', 'max:100'],
            'host' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-:\[\]]+$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'use_ssl' => ['sometimes', 'boolean'],
            'username' => ['required', 'string', 'max:100'],
            'password' => [$creating ? 'required' : 'nullable', 'string', 'max:255'],
            'timeout' => ['required', 'integer', 'between:2,60'],
            'isolation_profile' => ['nullable', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return [
            'name' => 'Nama router',
            'host' => 'Host / IP',
            'port' => 'Port API',
            'username' => 'User API',
            'password' => 'Password API',
            'timeout' => 'Timeout',
            'isolation_profile' => 'Profile isolir',
        ];
    }

    public function messages(): array
    {
        return ['host.regex' => 'Host hanya boleh berisi IP atau nama host (tanpa http://).'];
    }
}
