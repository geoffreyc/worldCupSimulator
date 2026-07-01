<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Models\Wc2026Group;
use Illuminate\Http\JsonResponse;

class TeamController extends Controller
{
    public function index(): JsonResponse
    {
        $wcTeamIds = Wc2026Group::pluck('team_id')->flip();

        $teams = Team::with(['rating', 'latestFifaRanking', 'latestMarketValue'])
            ->whereHas('rating')
            ->get()
            ->map(fn (Team $t) => [
                'code' => $t->code,
                'name' => $t->name,
                'flag' => $t->flag_emoji,
                'confederation' => $t->confederation,
                'elo' => round($t->rating?->elo ?? 1500),
                'fifa_rank' => $t->latestFifaRanking?->rank,
                'market_value' => $t->latestMarketValue?->squad_value_eur,
                'wc2026' => $wcTeamIds->has($t->id),
            ])
            ->sortByDesc('elo')
            ->values();

        return response()->json(['teams' => $teams]);
    }
}
