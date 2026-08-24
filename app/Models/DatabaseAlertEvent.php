<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatabaseAlertEvent extends Model
{
    protected $fillable = ['database_server_id', 'database_incident_id', 'type', 'channel', 'recipient', 'message', 'delivery_status', 'provider_response', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(MonitoredDatabaseServer::class, 'database_server_id');
    }

    public function incident(): BelongsTo
    {
        return $this->belongsTo(DatabaseIncident::class, 'database_incident_id');
    }
}
