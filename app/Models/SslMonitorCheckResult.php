<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SslMonitorCheckResult extends Model
{
    use HasFactory;

    protected $fillable = ['ssl_monitor_id', 'checked_at', 'status', 'issuer', 'valid_from_at', 'valid_to_at', 'days_remaining', 'error_message'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'valid_from_at' => 'datetime', 'valid_to_at' => 'datetime', 'days_remaining' => 'integer'];
    }

    public function monitor(): BelongsTo
    {
        return $this->belongsTo(SslMonitor::class, 'ssl_monitor_id');
    }
}
