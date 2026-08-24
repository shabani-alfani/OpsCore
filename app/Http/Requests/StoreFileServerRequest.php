<?php

namespace App\Http\Requests;

use App\Models\DeploymentCredential;
use App\Models\FileServer;
use App\Models\ManagedTunnel;
use App\Models\SshGateway;
use App\Services\FileManager\RemotePathPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFileServerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['description', 'monitored_server_id', 'ssh_gateway_id', 'managed_tunnel_id', 'target_credential_id'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
        $roots = collect($this->input('roots', []))->map(fn ($root) => [
            ...$root,
            'can_read' => filter_var($root['can_read'] ?? true, FILTER_VALIDATE_BOOL),
            'can_write' => filter_var($root['can_write'] ?? false, FILTER_VALIDATE_BOOL),
            'can_delete' => filter_var($root['can_delete'] ?? false, FILTER_VALIDATE_BOOL),
        ])->all();
        $this->merge(['roots' => $roots]);
    }

    public function rules(): array
    {
        $id = $this->route('fileServer')?->id;

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('file_servers')->where('created_by', $this->user()?->id)->ignore($id)],
            'description' => ['nullable', 'string', 'max:2000'],
            'notification_email' => ['nullable', 'email:rfc', 'max:255'],
            'notification_phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9]{9,15}$/'],
            'environment' => ['required', Rule::in(FileServer::ENVIRONMENTS)],
            'operating_system' => ['required', Rule::in(['LINUX', 'UNIX', 'OTHER'])],
            'connection_mode' => ['required', Rule::in(FileServer::CONNECTION_MODES)],
            'host' => ['required', 'string', 'max:255', 'regex:/^(?:[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?|\[[0-9A-Fa-f:]+\])$/'],
            'ssh_port' => ['required', 'integer', 'between:1,65535'],
            'ssh_username' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9._-]+$/'],
            'ssh_gateway_id' => ['nullable', 'integer', 'exists:ssh_gateways,id'],
            'managed_tunnel_id' => ['nullable', 'integer', 'exists:managed_tunnels,id'],
            'target_credential_id' => ['nullable', 'integer', 'exists:deployment_credentials,id'],
            'monitored_server_id' => ['nullable', 'integer', 'exists:monitored_servers,id'],
            'trusted_fingerprint' => ['nullable', 'string', 'max:255', 'regex:/^SHA256:[A-Za-z0-9+\/=]+$/'],
            'roots' => ['required', 'array', 'min:1', 'max:20'],
            'roots.*.path' => ['required', 'string', 'max:2048'],
            'roots.*.label' => ['nullable', 'string', 'max:120'],
            'roots.*.can_read' => ['boolean'],
            'roots.*.can_write' => ['boolean'],
            'roots.*.can_delete' => ['boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $owner = $this->user()?->id;
            if ($this->input('connection_mode') === 'DIRECT_SSH') {
                $gateway = SshGateway::query()->whereKey($this->input('ssh_gateway_id'))->where('created_by', $owner)->first();
                if (! $gateway || ! $gateway->hasCredential() || ! $gateway->isHostKeyVerified()) {
                    $validator->errors()->add('ssh_gateway_id', 'Select a tested, host-key-verified SSH profile with a credential.');
                }
            } else {
                $tunnel = ManagedTunnel::query()->whereKey($this->input('managed_tunnel_id'))->where('created_by', $owner)->where('tunnel_type', 'SERVER')->where('service_type', 'SSH')->first();
                if (! $tunnel) {
                    $validator->errors()->add('managed_tunnel_id', 'Select an owned SSH managed tunnel.');
                }
                $credential = DeploymentCredential::query()->whereKey($this->input('target_credential_id'))->where('created_by', $owner)->whereIn('credential_type', ['TARGET_SSH_KEY', 'TARGET_SSH_PASSWORD'])->first();
                if (! $credential) {
                    $validator->errors()->add('target_credential_id', 'Select a target SSH key or password credential.');
                }
            }
            $paths = [];
            foreach ($this->input('roots', []) as $index => $root) {
                try {
                    $path = app(RemotePathPolicy::class)->normalize((string) ($root['path'] ?? ''));
                    if (isset($paths[$path])) {
                        $validator->errors()->add("roots.{$index}.path", 'Duplicate allowed root path.');
                    }
                    $paths[$path] = true;
                    if (! ($root['can_read'] ?? false)) {
                        $validator->errors()->add("roots.{$index}.can_read", 'Every root must permit reading.');
                    }
                } catch (\Throwable $exception) {
                    $validator->errors()->add("roots.{$index}.path", $exception->getMessage());
                }
            }
        });
    }
}
