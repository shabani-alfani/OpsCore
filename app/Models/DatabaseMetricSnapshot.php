<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatabaseMetricSnapshot extends Model
{
    protected $fillable = ['database_server_id', 'collector', 'captured_at', 'connection_success', 'connection_latency_ms', 'connections_current', 'connections_max', 'connection_utilization', 'active_sessions', 'idle_sessions', 'idle_in_transaction', 'blocked_sessions', 'long_running_queries', 'deadlocks_delta', 'transactions_per_second', 'rollback_ratio', 'cache_efficiency', 'database_size_bytes', 'query_latency_ms', 'dead_tuple_ratio', 'connectivity_status', 'health_status', 'stress_score', 'metrics', 'error_message'];

    protected function casts(): array
    {
        return ['captured_at' => 'datetime', 'connection_success' => 'boolean', 'metrics' => 'array'];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(MonitoredDatabaseServer::class, 'database_server_id');
    }
}
