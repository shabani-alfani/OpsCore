<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerNotificationLog extends Model
{
    public const CHANNELS = ['EMAIL', 'SMS'];

    public const DELIVERY_STATUSES = ['QUEUED', 'SENT', 'FAILED', 'SKIPPED'];

    protected $fillable = ['server_id', 'incident_id', 'type', 'channel', 'recipient', 'message', 'delivery_status', 'provider_response', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(MonitoredServer::class, 'server_id');
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(ServerIncident::class, 'incident_id');
    }
}
