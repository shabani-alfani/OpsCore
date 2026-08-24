<?php

namespace App\Http\Requests;

use App\Models\DeploymentCredential;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDeploymentCredentialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:120', Rule::unique('deployment_credentials', 'name')->where(fn ($query) => $query->where('created_by', $this->user()->id)->whereNull('deleted_at'))], 'credential_type' => ['required', Rule::in(DeploymentCredential::TYPES)], 'username' => ['nullable', 'string', 'max:255'], 'secret' => ['required', 'string', 'max:65535'], 'passphrase' => ['nullable', 'string', 'max:4096']];
    }
}
