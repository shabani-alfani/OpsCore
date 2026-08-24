<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatabaseServerDatabase extends Model
{
    protected $fillable = ['database_server_id', 'name', 'size_bytes', 'is_system', 'monitoring_enabled', 'discovered_at', 'last_seen_at'];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'is_system' => 'boolean', 'monitoring_enabled' => 'boolean', 'discovered_at' => 'datetime', 'last_seen_at' => 'datetime'];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(MonitoredDatabaseServer::class, 'database_server_id');
    }
}
