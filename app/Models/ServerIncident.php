<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServerIncident extends Model
{
    public const TYPES = ['DOWN', 'RECOVERED', 'FLAPPING', 'DEGRADED'];

    protected $fillable = ['server_id', 'incident_type', 'started_at', 'ended_at', 'duration_seconds', 'root_summary'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'ended_at' => 'datetime', 'duration_seconds' => 'integer'];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(MonitoredServer::class, 'server_id');
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(ServerNotificationLog::class, 'incident_id');
    }
}
