<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FifaRanking extends Model
{
    protected $fillable = [
        'team_id', 'rank', 'total_points', 'confederation', 'rank_date',
    ];

    protected $casts = [
        'rank_date' => 'date',
        'rank' => 'integer',
        'total_points' => 'float',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
