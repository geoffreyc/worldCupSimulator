<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Shootout extends Model
{
    protected $fillable = [
        'match_date', 'home_team_id', 'away_team_id', 'winner_team_id',
    ];

    protected $casts = [
        'match_date' => 'date',
    ];
}
