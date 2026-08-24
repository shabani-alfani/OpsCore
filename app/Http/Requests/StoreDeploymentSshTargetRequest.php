<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class StoreDeploymentSshTargetRequest extends TestSshGatewayRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'ssh_gateway_name' => [
                'required',
                'string',
                'max:120',
                Rule::unique('ssh_gateways', 'name')->where(fn ($query) => $query->where('created_by', $this->user()?->id)),
            ],
            'trusted_fingerprint' => ['required', 'string', 'max:255', 'regex:/^SHA256:[A-Za-z0-9+\/=]+$/'],
        ];
    }
}
