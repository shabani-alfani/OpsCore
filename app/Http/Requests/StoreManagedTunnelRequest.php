<?php

namespace App\Http\Requests;

use App\Models\ManagedTunnel;
use App\Models\SshGateway;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreManagedTunnelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['description', 'database_engine', 'database_username', 'database_credential', 'ssh_gateway_id', 'ssh_gateway_name', 'ssh_host', 'ssh_username', 'ssh_credential', 'ssh_credential_path', 'ssh_passphrase'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
        $this->merge(['switch_on' => $this->boolean('switch_on')]);
    }

    public function rules(): array
    {
        $id = $this->route('tunnel')?->id;

        return [
            'name' => ['required', 'string', 'min:3', 'max:120', Rule::unique('managed_tunnels')->where('created_by', $this->user()?->id)->ignore($id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'environment' => ['required', Rule::in(['PRODUCTION', 'STAGING', 'DEVELOPMENT', 'TESTING'])],
            'tunnel_type' => ['required', Rule::in(ManagedTunnel::TYPES)],
            'service_type' => ['required', Rule::in(ManagedTunnel::SERVICES)],
            'database_engine' => ['nullable', Rule::in(['MYSQL', 'POSTGRESQL'])],
            'target_host' => ['required', 'string', 'max:255', 'regex:/^(?:[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?|\[[0-9A-Fa-f:]+\])$/'],
            'target_port' => ['required', 'integer', 'between:1,65535'],
            'database_username' => ['nullable', 'string', 'max:255'],
            'database_credential' => ['nullable', 'string', 'max:2048'],
            'access_mode' => ['required', Rule::in(['MONITORING', 'MANUAL_COMMAND'])],
            'switch_on' => ['boolean'],
            'ssh_gateway_id' => ['nullable', 'integer', 'exists:ssh_gateways,id'],
            'ssh_gateway_name' => ['nullable', 'string', 'max:120'],
            'ssh_host' => ['nullable', 'string', 'max:255'],
            'ssh_port' => ['nullable', 'integer', 'between:1,65535'],
            'ssh_username' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/'],
            'ssh_authentication_method' => ['nullable', Rule::in(['PRIVATE_KEY', 'PASSWORD'])],
            'ssh_credential' => ['nullable', 'string', 'max:20000'],
            'ssh_credential_path' => ['nullable', 'string', 'max:4096', 'regex:/^\/[\x20-\x7E]+$/'],
            'ssh_passphrase' => ['nullable', 'string', 'max:2048'],
            'server_alive_interval' => ['required', 'integer', 'between:5,3600'],
            'server_alive_count_max' => ['required', 'integer', 'between:1,20'],
            'connect_timeout_seconds' => ['required', 'integer', 'between:1,60'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('tunnel_type') === 'DATABASE' && ! in_array($this->input('service_type'), ['MYSQL', 'POSTGRESQL'], true)) {
                $validator->errors()->add('service_type', 'Select MySQL or PostgreSQL for a database tunnel.');
            }
            if ($this->input('tunnel_type') === 'SERVER' && in_array($this->input('service_type'), ['MYSQL', 'POSTGRESQL'], true)) {
                $validator->errors()->add('service_type', 'Select a server service type.');
            }
            if ($this->filled('ssh_gateway_id')) {
                $gateway = SshGateway::query()->whereKey($this->integer('ssh_gateway_id'))->where('created_by', $this->user()?->id)->first();
                if (! $gateway) {
                    $validator->errors()->add('ssh_gateway_id', 'The selected SSH gateway is not available to you.');
                } elseif (! $gateway->hasCredential()) {
                    $validator->errors()->add('ssh_gateway_id', 'The selected SSH gateway has no encrypted credential configured.');
                }
            } else {
                foreach (['ssh_gateway_name', 'ssh_host', 'ssh_port', 'ssh_username', 'ssh_authentication_method'] as $field) {
                    if (! $this->filled($field)) {
                        $validator->errors()->add($field, 'This field is required for a new gateway.');
                    }
                }
                if ($this->input('ssh_authentication_method') === 'PRIVATE_KEY' && ! $this->filled('ssh_credential') && ! $this->filled('ssh_credential_path')) {
                    $validator->errors()->add('ssh_credential', 'Provide a private key or an absolute key path.');
                }
                if ($this->input('ssh_authentication_method') === 'PASSWORD' && ! $this->filled('ssh_credential')) {
                    $validator->errors()->add('ssh_credential', 'Provide the SSH password.');
                }
            }
            if ($this->filled('ssh_credential_path') && (! is_file($this->input('ssh_credential_path')) || ! is_readable($this->input('ssh_credential_path')))) {
                $validator->errors()->add('ssh_credential_path', 'The private-key path must be readable by the OpsCore service account.');
            }
        });
    }
}
