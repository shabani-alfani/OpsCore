<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DatabaseIncident extends Model
{
    protected $fillable = ['database_server_id', 'incident_type', 'severity', 'status', 'title', 'summary', 'evidence', 'breach_count', 'recovery_count', 'started_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['evidence' => 'array', 'started_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(MonitoredDatabaseServer::class, 'database_server_id');
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(DatabaseAlertEvent::class, 'database_incident_id');
    }
}
