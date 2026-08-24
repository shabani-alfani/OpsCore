<?php

namespace App\Http\Requests;

use App\Models\ManagedTunnel;
use App\Models\MonitoredDatabaseServer;
use App\Models\SshGateway;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMonitoredDatabaseServerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['default_database', 'description', 'email', 'phone', 'linked_server_id', 'managed_tunnel_id', 'ssh_gateway_id', 'ssh_gateway_name', 'ssh_host', 'ssh_username', 'ssh_credential', 'ssh_credential_path', 'ssh_passphrase'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
        $this->merge(['monitoring_enabled' => $this->boolean('monitoring_enabled', true), 'connection_mode' => $this->input('connection_mode', 'DIRECT')]);
        if (! $this->filled('default_database')) {
            $this->merge(['default_database' => $this->input('engine') === 'MYSQL' ? 'information_schema' : 'postgres']);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'engine' => ['required', Rule::in(MonitoredDatabaseServer::ENGINES)],
            'connection_mode' => ['required', Rule::in(MonitoredDatabaseServer::CONNECTION_MODES)],
            'host' => ['required', 'string', 'max:255', 'regex:/^(?:[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?|\[[0-9A-Fa-f:]+\])$/'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'username' => ['required', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:2048'],
            'default_database' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9_$-]+$/'],
            'ssl_mode' => ['required', Rule::in(['disable', 'allow', 'prefer', 'require', 'verify-ca', 'verify-full'])],
            'environment' => ['required', Rule::in(['PRODUCTION', 'STAGING', 'DEVELOPMENT', 'TESTING'])],
            'description' => ['nullable', 'string', 'max:2000'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'regex:/^\+[1-9]\d{7,29}$/'],
            'linked_server_id' => ['nullable', 'integer', 'exists:monitored_servers,id'],
            'managed_tunnel_id' => ['nullable', 'integer', 'exists:managed_tunnels,id'],
            'monitoring_enabled' => ['boolean'],
            'fast_interval_seconds' => ['required', 'integer', 'between:30,3600'],
            'performance_interval_seconds' => ['required', 'integer', 'between:60,86400'],
            'maintenance_interval_seconds' => ['required', 'integer', 'between:300,86400'],
            'connection_timeout_seconds' => ['required', 'integer', 'between:1,60'],
            'query_timeout_seconds' => ['required', 'integer', 'between:1,120'],
            'thresholds' => ['nullable', 'array'],
            'ssh_gateway_id' => ['nullable', 'integer', 'exists:ssh_gateways,id'],
            'ssh_gateway_name' => ['nullable', 'string', 'max:120'],
            'ssh_host' => ['nullable', 'string', 'max:255', 'regex:/^(?:[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?|\[[0-9A-Fa-f:]+\])$/'],
            'ssh_port' => ['nullable', 'integer', 'between:1,65535'],
            'ssh_username' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/'],
            'ssh_authentication_method' => ['nullable', Rule::in(['PRIVATE_KEY', 'PASSWORD'])],
            'ssh_credential' => ['nullable', 'string', 'max:20000'],
            'ssh_credential_path' => ['nullable', 'string', 'max:4096', 'regex:/^\/[\x20-\x7E]+$/'],
            'ssh_passphrase' => ['nullable', 'string', 'max:2048'],
            'server_alive_interval' => ['nullable', 'integer', 'between:5,3600'],
            'server_alive_count_max' => ['nullable', 'integer', 'between:1,20'],
            'ssh_connect_timeout_seconds' => ['nullable', 'integer', 'between:1,60'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->input('connection_mode') !== 'SSH_TUNNEL') {
                return;
            }
            if ($this->filled('managed_tunnel_id')) {
                $tunnel = ManagedTunnel::query()->whereKey($this->integer('managed_tunnel_id'))->where('created_by', $this->user()?->id)->where('tunnel_type', 'DATABASE')->first();
                if (! $tunnel) {
                    $validator->errors()->add('managed_tunnel_id', 'The selected managed database tunnel is not available to you.');
                } elseif ($tunnel->service_type !== $this->input('engine')) {
                    $validator->errors()->add('managed_tunnel_id', 'The selected tunnel database engine does not match this monitor.');
                }

                return;
            }
            if ($this->filled('ssh_gateway_id')) {
                $gateway = SshGateway::query()->where('id', $this->integer('ssh_gateway_id'))->where('created_by', $this->user()?->id)->first();
                if (! $gateway) {
                    $validator->errors()->add('ssh_gateway_id', 'The selected SSH gateway is not available to you.');
                } elseif (! $gateway->hasCredential() && ! $this->filled('ssh_credential') && ! $this->filled('ssh_credential_path')) {
                    $validator->errors()->add('ssh_credential', 'The selected SSH gateway has no stored credential. Provide a replacement credential or a private-key path.');
                }
            }
            if (! $this->input('ssh_gateway_id')) {
                foreach (['ssh_host', 'ssh_port', 'ssh_username', 'ssh_authentication_method'] as $field) {
                    if (! $this->filled($field)) {
                        $validator->errors()->add($field, 'This SSH tunnel field is required when no existing SSH gateway is selected.');
                    }
                }
                if ($this->input('ssh_authentication_method') === 'PRIVATE_KEY' && ! $this->filled('ssh_credential') && ! $this->filled('ssh_credential_path')) {
                    $validator->errors()->add('ssh_credential', 'Provide the private key contents or an absolute path to the key on the OpsCore server.');
                }
                if ($this->input('ssh_authentication_method') === 'PASSWORD' && ! $this->filled('ssh_credential')) {
                    $validator->errors()->add('ssh_credential', 'Provide the SSH password.');
                }
            }
            if ($this->filled('ssh_credential_path')) {
                $path = $this->input('ssh_credential_path');
                if (! is_file($path) || ! is_readable($path)) {
                    $validator->errors()->add('ssh_credential_path', 'The private-key path must point to a readable file on the OpsCore server.');
                }
                $method = $this->input('ssh_authentication_method');
                if (! $method && $this->filled('ssh_gateway_id')) {
                    $method = SshGateway::query()->whereKey($this->integer('ssh_gateway_id'))->value('authentication_method');
                }
                if ($method === 'PASSWORD') {
                    $validator->errors()->add('ssh_credential_path', 'A private-key path can only be used with SSH private-key authentication.');
                }
            }
        });
    }
}
