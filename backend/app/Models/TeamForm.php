<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TeamForm extends Model
{
    protected $table = 'team_form';

    protected $fillable = [
        'team_id', 'last_results', 'streak_type', 'streak_len',
        'form_score', 'computed_at',
    ];

    protected $casts = [
        'last_results' => 'array',
        'streak_len' => 'integer',
        'form_score' => 'float',
        'computed_at' => 'datetime',
    ];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
