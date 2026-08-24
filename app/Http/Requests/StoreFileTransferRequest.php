<?php

namespace App\Http\Requests;

use App\Models\FileServer;
use App\Services\FileManager\RemotePathPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreFileTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['checksum_verification', 'compression_enabled', 'delete_source_after_success'] as $field) {
            $this->merge([$field => $this->boolean($field)]);
        }
    }

    public function rules(): array
    {
        return [
            'source_server_id' => ['required', 'integer', 'exists:file_servers,id'],
            'destination_server_id' => ['required', 'integer', 'exists:file_servers,id'],
            'source_path' => ['required', 'string', 'max:2048'],
            'destination_path' => ['required', 'string', 'max:2048'],
            'existing_file_policy' => ['required', Rule::in(['SKIP', 'OVERWRITE', 'RENAME', 'FAIL'])],
            'checksum_verification' => ['boolean'],
            'compression_enabled' => ['boolean'],
            'compression_format' => ['nullable', 'required_if:compression_enabled,1', Rule::in(['ZIP', 'TAR', 'TAR_GZ'])],
            'delete_source_after_success' => ['boolean'],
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
            if (($destination?->isProduction() && $this->input('existing_file_policy') === 'OVERWRITE') || ($source?->isProduction() && $this->boolean('delete_source_after_success'))) {
                if ($this->input('production_confirmation') !== 'PRODUCTION') {
                    $validator->errors()->add('production_confirmation', 'Type PRODUCTION to confirm destructive production transfer options.');
                }
            }
        });
    }
}
