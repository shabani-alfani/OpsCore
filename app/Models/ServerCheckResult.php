<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServerCheckResult extends Model
{
    public $timestamps = false;

    protected $fillable = ['server_id', 'checked_at', 'status', 'response_time_ms', 'error_message', 'raw_output', 'http_status_code', 'packet_loss'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'response_time_ms' => 'integer', 'http_status_code' => 'integer', 'packet_loss' => 'float'];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(MonitoredServer::class, 'server_id');
    }
}
