<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Team extends Model
{
    protected $fillable = ['code', 'name', 'aliases', 'confederation', 'flag_emoji'];

    protected $casts = [
        'aliases' => 'array',
    ];

    public function rating(): HasOne
    {
        return $this->hasOne(TeamRating::class);
    }

    public function form(): HasOne
    {
        return $this->hasOne(TeamForm::class);
    }

    public function fifaRankings(): HasMany
    {
        return $this->hasMany(FifaRanking::class);
    }

    public function latestFifaRanking(): HasOne
    {
        return $this->hasOne(FifaRanking::class)->latestOfMany('rank_date');
    }

    public function marketValues(): HasMany
    {
        return $this->hasMany(TeamMarketValue::class);
    }

    public function latestMarketValue(): HasOne
    {
        return $this->hasOne(TeamMarketValue::class)->latestOfMany('as_of_date');
    }
}
