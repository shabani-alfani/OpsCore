<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FileServerRoot extends Model
{
    protected $fillable = ['file_server_id', 'path', 'label', 'can_read', 'can_write', 'can_delete'];

    protected function casts(): array
    {
        return ['can_read' => 'boolean', 'can_write' => 'boolean', 'can_delete' => 'boolean'];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(FileServer::class, 'file_server_id');
    }
}
