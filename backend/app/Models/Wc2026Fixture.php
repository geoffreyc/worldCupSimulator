<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Wc2026Fixture extends Model
{
    protected $table = 'wc2026_fixtures';

    protected $fillable = [
        'stage', 'group_letter', 'home_team_id', 'away_team_id',
        'home_placeholder', 'away_placeholder', 'kickoff', 'venue',
    ];

    protected $casts = [
        'kickoff' => 'datetime',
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
