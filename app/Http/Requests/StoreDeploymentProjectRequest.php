<?php

namespace App\Http\Requests;

use App\Models\DeploymentCredential;
use App\Models\DeploymentProject;
use App\Models\SshGateway;
use App\Rules\DeploymentPath;
use App\Rules\SafeRepositoryUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDeploymentProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['maintenance_mode_enabled', 'migration_enabled', 'backup_before_migration', 'auto_rollback', 'requires_approval', 'email_notifications_enabled', 'sms_notifications_enabled'] as $key) {
            $this->merge([$key => $this->boolean($key)]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:2000'],
            'environment' => ['required', Rule::in(DeploymentProject::ENVIRONMENTS)], 'technology' => ['required', Rule::in(DeploymentProject::TECHNOLOGIES)],
            'status' => ['required', Rule::in(['ACTIVE', 'DISABLED'])], 'target_mode' => ['required', Rule::in(DeploymentProject::TARGET_MODES)],
            'monitored_server_id' => ['nullable', 'integer', 'exists:monitored_servers,id'], 'database_server_id' => ['nullable', 'integer', 'exists:monitored_database_servers,id'],
            'ssh_gateway_id' => ['nullable', 'integer', 'exists:ssh_gateways,id'], 'managed_tunnel_id' => ['nullable', 'integer', 'exists:managed_tunnels,id'],
            'git_credential_id' => ['nullable', 'integer', 'exists:deployment_credentials,id'], 'target_credential_id' => ['nullable', 'integer', 'exists:deployment_credentials,id'],
            'project_path' => ['required', 'string', 'max:1024', new DeploymentPath], 'repository_url' => ['required', 'string', 'max:1024', new SafeRepositoryUrl],
            'repository_provider' => ['required', Rule::in(['GITHUB', 'GITLAB', 'BITBUCKET', 'GENERIC'])], 'repository_visibility' => ['required', Rule::in(['PUBLIC', 'PRIVATE'])],
            'source_type' => ['required', Rule::in(DeploymentProject::SOURCE_TYPES)], 'source_reference' => ['required', 'string', 'max:255', 'regex:/\A[A-Za-z0-9._\/-]+\z/'],
            'deployment_strategy' => ['required', Rule::in(DeploymentProject::STRATEGIES)], 'process_manager' => ['required', Rule::in(['NONE', 'PM2', 'SYSTEMD', 'HORIZON'])],
            'process_name' => ['nullable', 'string', 'max:255', 'regex:/\A[A-Za-z0-9_.@-]+\z/'], 'queue_system' => ['required', Rule::in(['NONE', 'LARAVEL_QUEUE', 'HORIZON'])],
            'health_check_type' => ['required', Rule::in(['NONE', 'HTTP'])], 'health_url' => ['nullable', 'required_if:health_check_type,HTTP', 'url:http,https', 'max:2048'],
            'expected_http_status' => ['required', 'integer', 'min:100', 'max:599'], 'expected_response_text' => ['nullable', 'string', 'max:255'], 'observation_seconds' => ['required', 'integer', 'min:0', 'max:600'],
            'notification_email' => ['nullable', 'email', 'max:255'], 'notification_phone' => ['nullable', 'regex:/^\+?[1-9]\d{7,14}$/'],
            'email_notifications_enabled' => ['boolean'], 'sms_notifications_enabled' => ['boolean'], 'maintenance_mode_enabled' => ['boolean'], 'migration_enabled' => ['boolean'], 'backup_before_migration' => ['boolean'], 'auto_rollback' => ['boolean'], 'requires_approval' => ['boolean'],
            'keep_releases' => ['required', 'integer', 'min:2', 'max:25'], 'profile_options' => ['nullable', 'array'], 'profile_options.build_script' => ['nullable', 'string', 'max:80', 'regex:/\A[A-Za-z0-9:_-]+\z/'],
        ];
    }

    public function after(): array
    {
        return [function ($validator): void {
            if ($this->input('repository_visibility') === 'PRIVATE' && ! $this->filled('git_credential_id')) {
                $validator->errors()->add('git_credential_id', 'A reusable Git credential is required for a private repository.');
            }
            if ($this->filled('git_credential_id') && ! DeploymentCredential::query()->whereKey($this->input('git_credential_id'))->where('created_by', $this->user()->id)->whereIn('credential_type', ['GIT_TOKEN', 'GIT_SSH_KEY'])->exists()) {
                $validator->errors()->add('git_credential_id', 'Select a Git token or Git SSH deploy-key credential.');
            }
            if ($this->input('target_mode') === 'SSH_DIRECT' && ! $this->filled('ssh_gateway_id')) {
                $validator->errors()->add('ssh_gateway_id', 'Select a verified SSH gateway/host profile for direct SSH deployments.');
            }
            if ($this->input('target_mode') === 'SSH_DIRECT' && $this->filled('ssh_gateway_id')) {
                $gateway = SshGateway::query()->whereKey($this->input('ssh_gateway_id'))->where('created_by', $this->user()->id)->first();
                if (! $gateway || ! $gateway->hasCredential() || ! $gateway->isHostKeyVerified()) {
                    $validator->errors()->add('ssh_gateway_id', 'Select a tested and host-key-verified SSH target with a configured credential.');
                }
            }
            if ($this->input('target_mode') === 'MANAGED_TUNNEL' && ! $this->filled('managed_tunnel_id')) {
                $validator->errors()->add('managed_tunnel_id', 'Select a managed tunnel.');
            }
            if ($this->input('environment') === 'PRODUCTION' && $this->boolean('migration_enabled') && ! $this->boolean('backup_before_migration')) {
                $validator->errors()->add('backup_before_migration', 'Production migrations require a verified backup step.');
            }
            if ($this->input('process_manager') === 'PM2' && ! $this->filled('process_name')) {
                $validator->errors()->add('process_name', 'A registered PM2 application name is required.');
            }
        }];
    }
}
