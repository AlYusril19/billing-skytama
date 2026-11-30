<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PppoeMappingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'network_router_id' => ['required', 'integer', Rule::exists('network_routers', 'id')->whereNull('deleted_at')],
            'pppoe_username' => ['required', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'network_router_id' => 'Router',
            'pppoe_username' => 'Username PPPoE',
        ];
    }
}
