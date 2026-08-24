<?php

namespace App\Http\Requests;

use App\Models\SslMonitor;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSslMonitorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('domain') !== null) {
            $this->merge(['domain' => preg_replace('#^https?://#i', '', rtrim((string) $this->input('domain'), '/'))]);
        }
        foreach (['email', 'phone'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'min:3', 'max:120'], 'domain' => ['required', 'string', 'max:255', 'regex:/^[A-Za-z0-9](?:[A-Za-z0-9.-]*[A-Za-z0-9])?$/'], 'port' => ['required', 'integer', 'between:1,65535'], 'check_interval_minutes' => ['required', 'integer', 'between:1,1440'], 'timeout_seconds' => ['required', 'integer', 'between:1,60'], 'expiry_warning_days' => ['required', 'integer', 'between:1,365'], 'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'regex:/^\\+[1-9]\\d{7,29}$/'], 'monitoring_status' => ['sometimes', Rule::in(SslMonitor::MONITORING_STATUSES)]];
    }
}
