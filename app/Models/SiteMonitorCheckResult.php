<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SiteMonitorCheckResult extends Model
{
    use HasFactory;

    protected $fillable = ['site_monitor_id', 'checked_at', 'status', 'http_status', 'response_time_ms', 'final_url', 'error_message'];

    protected function casts(): array
    {
        return ['checked_at' => 'datetime', 'http_status' => 'integer', 'response_time_ms' => 'integer'];
    }

    public function monitor(): BelongsTo
    {
        return $this->belongsTo(SiteMonitor::class, 'site_monitor_id');
    }
}
