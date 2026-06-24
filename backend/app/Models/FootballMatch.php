<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FootballMatch extends Model
{
    protected $table = 'matches';

    protected $fillable = [
        'match_date', 'home_team_id', 'away_team_id',
        'home_score', 'away_score', 'tournament', 'neutral', 'source',
    ];

    protected $casts = [
        'match_date' => 'date',
        'neutral' => 'boolean',
        'home_score' => 'integer',
        'away_score' => 'integer',
    ];

    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }
}
