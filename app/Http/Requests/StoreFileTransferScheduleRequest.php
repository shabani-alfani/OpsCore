<?php

namespace App\Http\Requests;

use App\Models\FileServer;
use App\Services\FileManager\RemotePathPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFileTransferScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['compression_enabled', 'checksum_verification', 'delete_source_after_success', 'enabled'] as $field) {
            $this->merge([$field => $this->boolean($field)]);
        }
        foreach (['retention_type', 'retention_value', 'archive_name_template', 'schedule_expression'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    public function rules(): array
    {
        $id = $this->route('schedule')?->id;

        return [
            'name' => ['required', 'string', 'max:120', Rule::unique('file_transfer_schedules')->where('created_by', $this->user()?->id)->ignore($id)],
            'source_server_id' => ['required', 'integer', 'exists:file_servers,id'], 'source_path' => ['required', 'string', 'max:2048'],
            'destination_server_id' => ['required', 'integer', 'exists:file_servers,id'], 'destination_path' => ['required', 'string', 'max:2048'],
            'schedule_type' => ['required', Rule::in(['ONE_TIME', 'HOURLY', 'DAILY', 'WEEKLY', 'MONTHLY', 'CUSTOM_CRON'])],
            'schedule_expression' => ['nullable', 'required_if:schedule_type,CUSTOM_CRON', 'string', 'max:120'], 'timezone' => ['required', 'timezone:all'],
            'compression_enabled' => ['boolean'], 'compression_format' => ['nullable', 'required_if:compression_enabled,1', Rule::in(['ZIP', 'TAR', 'TAR_GZ'])],
            'archive_name_template' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9._{}-]+$/'], 'checksum_verification' => ['boolean'], 'existing_file_policy' => ['required', Rule::in(['SKIP', 'OVERWRITE', 'RENAME', 'FAIL'])],
            'retention_type' => ['nullable', Rule::in(['COUNT', 'DAYS'])], 'retention_value' => ['nullable', 'required_with:retention_type', 'integer', 'between:1,3650'],
            'delete_source_after_success' => ['boolean'], 'notification_policy' => ['required', Rule::in(['ALWAYS', 'ON_FAILURE', 'ON_SUCCESS', 'NONE'])], 'enabled' => ['boolean'],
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
                    app(RemotePathPolicy::class)->authorize($source, (string) $this->input('source_path'), $this->boolean('delete_source_after_success') ? 'delete' : 'read');
                }
            } catch (\Throwable $exception) {
                $validator->errors()->add('source_path', $exception->getMessage());
            }
            try {
                if ($destination) {
                    app(RemotePathPolicy::class)->authorize($destination, (string) $this->input('destination_path'), $this->input('existing_file_policy') === 'OVERWRITE' ? 'delete' : 'write');
                }
            } catch (\Throwable $exception) {
                $validator->errors()->add('destination_path', $exception->getMessage());
            }
            if ($this->input('schedule_type') === 'CUSTOM_CRON' && ! preg_match('/^(?:\*|\d+|\d+-\d+|\*\/\d+)(?:\s+(?:\*|\d+|\d+-\d+|\*\/\d+)){4}$/', (string) $this->input('schedule_expression'))) {
                $validator->errors()->add('schedule_expression', 'Enter a restricted five-field cron expression.');
            }
            if ((($destination?->isProduction() && $this->input('existing_file_policy') === 'OVERWRITE') || ($source?->isProduction() && $this->boolean('delete_source_after_success'))) && $this->input('production_confirmation') !== 'PRODUCTION') {
                $validator->errors()->add('production_confirmation', 'Type PRODUCTION to confirm destructive schedule options.');
            }
        });
    }
}
