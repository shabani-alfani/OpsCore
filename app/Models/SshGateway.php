<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class SshGateway extends Model
{
    public const AUTHENTICATION_METHODS = ['PRIVATE_KEY', 'PASSWORD'];

    public const STATUSES = ['UNKNOWN', 'HEALTHY', 'DOWN', 'HOST_KEY_CHANGED'];

    protected $fillable = ['created_by', 'name', 'host', 'port', 'username', 'authentication_method', 'encrypted_credential', 'encrypted_credential_path', 'encrypted_passphrase', 'trusted_host_key', 'host_key_type', 'host_key_fingerprint', 'host_key_verified_at', 'host_key_verified_by', 'status', 'last_checked_at'];

    protected $hidden = ['encrypted_credential', 'encrypted_credential_path', 'encrypted_passphrase', 'trusted_host_key'];

    protected function casts(): array
    {
        return ['port' => 'integer', 'host_key_verified_at' => 'datetime', 'last_checked_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function hostKeyVerifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'host_key_verified_by');
    }

    public function tunnels(): HasMany
    {
        return $this->hasMany(DatabaseServerTunnel::class);
    }

    public function managedTunnels(): HasMany
    {
        return $this->hasMany(ManagedTunnel::class);
    }

    public function setCredential(string $credential): void
    {
        $this->encrypted_credential = Crypt::encryptString($credential);
    }

    public function credential(): string
    {
        return $this->encrypted_credential ? Crypt::decryptString($this->encrypted_credential) : '';
    }

    public function setCredentialPath(?string $path): void
    {
        $this->encrypted_credential_path = $path ? Crypt::encryptString($path) : null;
    }

    public function credentialPath(): string
    {
        return $this->encrypted_credential_path ? Crypt::decryptString($this->encrypted_credential_path) : '';
    }

    public function hasCredential(): bool
    {
        return (bool) ($this->encrypted_credential || $this->encrypted_credential_path);
    }

    public function setPassphrase(string $passphrase): void
    {
        $this->encrypted_passphrase = $passphrase === '' ? null : Crypt::encryptString($passphrase);
    }

    public function passphrase(): string
    {
        return $this->encrypted_passphrase ? Crypt::decryptString($this->encrypted_passphrase) : '';
    }

    public function isHostKeyVerified(): bool
    {
        return (bool) ($this->host_key_fingerprint && $this->trusted_host_key && $this->host_key_verified_at);
    }
}
