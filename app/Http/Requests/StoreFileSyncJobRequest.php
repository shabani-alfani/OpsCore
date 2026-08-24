<?php

namespace App\Http\Requests;

use App\Models\FileServer;
use App\Services\FileManager\RemotePathPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFileSyncJobRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['delete_destination_extras', 'checksum_verification'] as $field) {
            $this->merge([$field => $this->boolean($field)]);
        }
        foreach (['include_patterns', 'exclude_patterns'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => array_values(array_filter(array_map('trim', explode(',', $this->input($field)))))]);
            }
        }
    }

    public function rules(): array
    {
        $id = $this->route('syncJob')?->id;

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('file_sync_jobs')->where('created_by', $this->user()?->id)->ignore($id)],
            'source_server_id' => ['required', 'integer', 'exists:file_servers,id'], 'source_path' => ['required', 'string', 'max:2048'],
            'destination_server_id' => ['required', 'integer', 'exists:file_servers,id'], 'destination_path' => ['required', 'string', 'max:2048'],
            'sync_type' => ['required', Rule::in(['ONE_TIME', 'CONTINUOUS', 'SCHEDULED'])], 'sync_direction' => ['required', Rule::in(['ONE_WAY'])],
            'interval_seconds' => ['required', 'integer', 'between:60,86400'], 'conflict_policy' => ['required', Rule::in(['SOURCE_WINS', 'SKIP_EXISTING', 'NEWER_WINS', 'FAIL_ON_CONFLICT'])],
            'delete_destination_extras' => ['boolean'], 'checksum_verification' => ['boolean'], 'include_patterns' => ['nullable', 'array', 'max:30'], 'include_patterns.*' => ['string', 'max:255'], 'exclude_patterns' => ['nullable', 'array', 'max:30'], 'exclude_patterns.*' => ['string', 'max:255'],
            'production_confirmation' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $owner = $this->user()?->id;
            $source = FileServer::query()->whereKey($this->input('source_server_id'))->where('created_by', $owner)->with('roots')->first();
            $destination = FileServer::query()->whereKey($this->input('destination_server_id'))->where('created_by', $owner)->with('roots')->first();
            if (! $source) {
                $validator->errors()->add('source_server_id', 'The source server is not available to you.');
            }
            if (! $destination) {
                $validator->errors()->add('destination_server_id', 'The destination server is not available to you.');
            }
            try {
                if ($source) {
                    app(RemotePathPolicy::class)->authorize($source, (string) $this->input('source_path'), 'read');
                }
            } catch (\Throwable $exception) {
                $validator->errors()->add('source_path', $exception->getMessage());
            }
            try {
                if ($destination) {
                    app(RemotePathPolicy::class)->authorize($destination, (string) $this->input('destination_path'), $this->boolean('delete_destination_extras') ? 'delete' : 'write');
                }
            } catch (\Throwable $exception) {
                $validator->errors()->add('destination_path', $exception->getMessage());
            }
            if ($this->boolean('delete_destination_extras') && $destination?->isProduction() && $this->input('production_confirmation') !== 'PRODUCTION') {
                $validator->errors()->add('production_confirmation', 'Type PRODUCTION to enable destination deletion on a production sync.');
            }
        });
    }
}
