<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamMarketValue extends Model
{
    protected $fillable = [
        'team_id', 'as_of_date', 'squad_value_eur', 'players_counted',
    ];

    protected $casts = [
        'as_of_date' => 'date',
        'squad_value_eur' => 'integer',
        'players_counted' => 'integer',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
