<?php

namespace App\Http\Controllers;

use App\Models\ModelMeta;
use App\Models\Wc2026Fixture;
use App\Models\Wc2026Group;
use App\Services\WorldCupBracketService;
use App\Services\WorldCupFixtureService;
use Illuminate\Http\JsonResponse;

class WorldCupController extends Controller
{
    public function fixtures(WorldCupFixtureService $service): JsonResponse
    {
        return response()->json($service->fixturesByDate());
    }

    public function bracket(WorldCupBracketService $service): JsonResponse
    {
        return response()->json($service->bracket());
    }

    public function index(): JsonResponse
    {
        $groupRows = Wc2026Group::with(['team.latestFifaRanking'])
            ->orderBy('group_letter')
            ->orderBy('seed_position')
            ->get()
            ->groupBy('group_letter');

        $fixtures = Wc2026Fixture::with(['homeTeam', 'awayTeam'])
            ->where('stage', 'group')
            ->get()
            ->groupBy('group_letter');

        $groups = $groupRows->map(function ($rows, $letter) use ($fixtures) {
            return [
                'letter' => $letter,
                'teams' => $rows->map(fn ($g) => [
                    'code' => $g->team->code,
                    'name' => $g->team->name,
                    'flag' => $g->team->flag_emoji,
                    'fifa_rank' => $g->team->latestFifaRanking?->rank,
                ])->values(),
                'fixtures' => ($fixtures[$letter] ?? collect())->map(fn ($f) => [
                    'home' => $f->homeTeam?->code,
                    'away' => $f->awayTeam?->code,
                    'home_name' => $f->homeTeam?->name,
                    'away_name' => $f->awayTeam?->name,
                    'home_flag' => $f->homeTeam?->flag_emoji,
                    'away_flag' => $f->awayTeam?->flag_emoji,
                ])->values(),
            ];
        })->values();

        return response()->json([
            'tournament' => '2026 FIFA World Cup',
            'hosts' => ['USA', 'Canada', 'Mexico'],
            'coverage' => ModelMeta::get('coverage'),
            'groups' => $groups,
        ]);
    }
}
