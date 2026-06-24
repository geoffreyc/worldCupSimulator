<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Wc2026Group extends Model
{
    protected $table = 'wc2026_groups';

    protected $fillable = ['group_letter', 'team_id', 'seed_position'];

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
