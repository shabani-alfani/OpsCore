<?php

namespace App\Http\Requests;

use App\Models\SiteMonitor;
use App\Services\SiteTargetNormalizer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSiteMonitorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        try {
            if ($this->filled('target')) {
                $this->merge(app(SiteTargetNormalizer::class)->normalize((string) $this->input('target')));
            }
        } catch (\InvalidArgumentException $exception) {
            $this->merge(['target_normalization_error' => $exception->getMessage()]);
        }
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'min:3', 'max:120'], 'target' => ['required', 'string', 'max:2048'], 'normalized_url' => ['required', 'url', 'max:2048'], 'host' => ['required', 'string', 'max:255'], 'port' => ['nullable', 'integer', 'between:1,65535'], 'scheme' => ['required', Rule::in(['http', 'https'])], 'check_interval_minutes' => ['required', 'integer', 'between:1,1440'], 'timeout_seconds' => ['required', 'integer', 'between:1,60'], 'email' => ['nullable', 'email', 'max:255'], 'phone' => ['nullable', 'regex:/^\\+[1-9]\\d{7,29}$/'], 'monitoring_status' => ['sometimes', Rule::in(SiteMonitor::MONITORING_STATUSES)]];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            if ($this->input('target_normalization_error')) {
                $validator->errors()->add('target', $this->input('target_normalization_error'));
            }
        });
    }
}
