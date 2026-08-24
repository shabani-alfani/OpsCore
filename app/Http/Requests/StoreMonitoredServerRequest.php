<?php

namespace App\Http\Requests;

use App\Models\MonitoredServer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreMonitoredServerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['domain', 'ip_address', 'email', 'phone', 'description', 'maintenance_start_at', 'maintenance_end_at'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
        $this->merge([
            'notifications_enabled' => $this->boolean('notifications_enabled'),
            'recovery_notification_enabled' => $this->boolean('recovery_notification_enabled'),
            'maintenance_mode' => $this->boolean('maintenance_mode'),
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:120'],
            'site' => ['nullable', 'string', 'max:120'],
            'domain' => ['nullable', 'string', 'max:255', 'regex:/^(?:https?:\\/\\/)?[A-Za-z0-9](?:[A-Za-z0-9.:-]*[A-Za-z0-9])?$/'],
            'ip_address' => ['nullable', 'ip'],
            'description' => ['nullable', 'string', 'max:2000'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'regex:/^\\+[1-9]\\d{7,29}$/'],
            'check_method' => ['required', Rule::in(MonitoredServer::CHECK_METHODS)],
            'expected_port' => [Rule::requiredIf(fn (): bool => $this->input('check_method') === 'TCP'), 'nullable', 'integer', 'between:1,65535'],
            'check_interval_minutes' => ['required', 'integer', 'between:1,1440'],
            'timeout_seconds' => ['required', 'integer', 'between:1,60'],
            'failure_threshold' => ['required', 'integer', 'between:1,10'],
            'recovery_threshold' => ['required', 'integer', 'between:1,10'],
            'notifications_enabled' => ['boolean'], 'recovery_notification_enabled' => ['boolean'], 'maintenance_mode' => ['boolean'],
            'maintenance_start_at' => ['nullable', 'date'], 'maintenance_end_at' => ['nullable', 'date', 'after:maintenance_start_at'],
            'monitoring_status' => ['sometimes', Rule::in(MonitoredServer::MONITORING_STATUSES)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('domain') && ! $this->filled('ip_address')) {
                $validator->errors()->add('domain', 'Provide a domain/hostname or an IP address.');
            }
            if ($this->boolean('maintenance_mode') && (! $this->filled('maintenance_start_at') || ! $this->filled('maintenance_end_at'))) {
                $validator->errors()->add('maintenance_start_at', 'Maintenance mode requires both a start and end time.');
            }
        });
    }
}
