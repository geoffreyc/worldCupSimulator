<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamRating extends Model
{
    protected $fillable = [
        'team_id', 'elo', 'attack_strength', 'defense_strength',
        'matches_used', 'computed_at',
    ];

    protected $casts = [
        'elo' => 'float',
        'attack_strength' => 'float',
        'defense_strength' => 'float',
        'matches_used' => 'integer',
        'computed_at' => 'datetime',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
