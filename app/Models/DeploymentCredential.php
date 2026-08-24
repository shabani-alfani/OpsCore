<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Crypt;

class DeploymentCredential extends Model
{
    use SoftDeletes;

    public const TYPES = ['GIT_TOKEN', 'GIT_SSH_KEY', 'TARGET_SSH_KEY', 'TARGET_SSH_PASSWORD'];

    protected $fillable = ['created_by', 'name', 'credential_type', 'username', 'encrypted_secret', 'encrypted_passphrase', 'metadata', 'last_used_at'];

    protected $hidden = ['encrypted_secret', 'encrypted_passphrase'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'last_used_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function gitProjects(): HasMany
    {
        return $this->hasMany(DeploymentProject::class, 'git_credential_id');
    }

    public function targetProjects(): HasMany
    {
        return $this->hasMany(DeploymentProject::class, 'target_credential_id');
    }

    public function setSecret(string $value): void
    {
        $this->encrypted_secret = Crypt::encryptString($value);
    }

    public function secret(): string
    {
        return Crypt::decryptString($this->encrypted_secret);
    }

    public function setPassphrase(?string $value): void
    {
        $this->encrypted_passphrase = filled($value) ? Crypt::encryptString($value) : null;
    }

    public function passphrase(): string
    {
        return $this->encrypted_passphrase ? Crypt::decryptString($this->encrypted_passphrase) : '';
    }
}
