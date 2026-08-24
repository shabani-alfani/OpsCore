<?php

namespace App\Services;

use App\Models\ManagedTunnel;
use App\Models\TunnelAuditEvent;
use App\Models\User;

class TunnelAuditService
{
    public function record(?ManagedTunnel $tunnel, ?User $user, string $event, array $metadata = [], ?string $ip = null): TunnelAuditEvent
    {
        $safe = collect($metadata)->except(['password', 'credential', 'private_key', 'passphrase', 'database_credential', 'ssh_credential'])->all();

        return TunnelAuditEvent::create(['managed_tunnel_id' => $tunnel?->id, 'user_id' => $user?->id, 'event_type' => $event, 'ip_address' => $ip, 'metadata' => $safe]);
    }
}
