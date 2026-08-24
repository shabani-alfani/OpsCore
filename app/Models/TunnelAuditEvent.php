<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TunnelAuditEvent extends Model
{
    protected $fillable = ['managed_tunnel_id', 'user_id', 'event_type', 'ip_address', 'metadata'];

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }

    public function tunnel(): BelongsTo
    {
        return $this->belongsTo(ManagedTunnel::class, 'managed_tunnel_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
