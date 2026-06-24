<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IngestLog extends Model
{
    protected $table = 'ingest_log';

    protected $fillable = [
        'source', 'last_fetched_at', 'row_count', 'status', 'message',
    ];

    protected $casts = [
        'last_fetched_at' => 'datetime',
        'row_count' => 'integer',
    ];
}
