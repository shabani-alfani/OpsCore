<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FileManagerNotificationEvent extends Model
{
    protected $fillable = ['file_transfer_id', 'event_type', 'channel', 'recipient', 'delivery_status', 'provider_response', 'sent_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }
}
