<?php

namespace App\Http\Requests;

use App\Models\SshGateway;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class TestSshGatewayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['ssh_gateway_id', 'ssh_gateway_name', 'ssh_host', 'ssh_username', 'ssh_credential', 'ssh_credential_path', 'ssh_passphrase'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'ssh_gateway_id' => ['nullable', 'integer', 'exists:ssh_gateways,id'],
            'ssh_gateway_name' => ['nullable', 'string', 'max:120'],
            'ssh_host' => ['nullable', 'string', 'max:255', 'regex:/^(?:[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?|\[[0-9A-Fa-f:]+\])$/'],
            'ssh_port' => ['nullable', 'integer', 'between:1,65535'],
            'ssh_username' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/'],
            'ssh_authentication_method' => ['nullable', Rule::in(['PRIVATE_KEY', 'PASSWORD'])],
            'ssh_credential' => ['nullable', 'string', 'max:20000'],
            'ssh_credential_path' => ['nullable', 'string', 'max:4096', 'regex:/^\/[\x20-\x7E]+$/'],
            'ssh_passphrase' => ['nullable', 'string', 'max:2048'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $gateway = null;
            if ($this->filled('ssh_gateway_id')) {
                $gateway = SshGateway::query()->whereKey($this->integer('ssh_gateway_id'))->where('created_by', $this->user()?->id)->first();
                if (! $gateway) {
                    $validator->errors()->add('ssh_gateway_id', 'The selected SSH gateway is not available to you.');

                    return;
                }
            }

            $method = $this->input('ssh_authentication_method') ?: $gateway?->authentication_method;
            if (! $gateway) {
                foreach (['ssh_host', 'ssh_port', 'ssh_username', 'ssh_authentication_method'] as $field) {
                    if (! $this->filled($field)) {
                        $validator->errors()->add($field, 'This field is required when creating a new SSH gateway test.');
                    }
                }
                $method = $this->input('ssh_authentication_method');
            }

            if ($method === 'PRIVATE_KEY' && ! $this->filled('ssh_credential') && ! $this->filled('ssh_credential_path') && ! $gateway?->hasCredential()) {
                $validator->errors()->add('ssh_credential', 'Provide the private key contents or an absolute path on the OpsCore server.');
            }
            if ($method === 'PASSWORD' && ! $this->filled('ssh_credential') && ! $gateway?->hasCredential()) {
                $validator->errors()->add('ssh_credential', 'Provide the SSH password.');
            }
            if ($this->filled('ssh_credential_path')) {
                if (! is_file($this->input('ssh_credential_path')) || ! is_readable($this->input('ssh_credential_path'))) {
                    $validator->errors()->add('ssh_credential_path', 'The private-key path must point to a readable file on the OpsCore server.');
                }
                if ($method === 'PASSWORD') {
                    $validator->errors()->add('ssh_credential_path', 'A private-key path can only be used with SSH private-key authentication.');
                }
            }
        });
    }
}
