<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SslMonitorNotificationLog extends Model
{
    use HasFactory;

    protected $fillable = ['ssl_monitor_id', 'channel', 'recipient', 'message', 'delivery_status', 'provider_response', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    public function monitor(): BelongsTo
    {
        return $this->belongsTo(SslMonitor::class, 'ssl_monitor_id');
    }
}
