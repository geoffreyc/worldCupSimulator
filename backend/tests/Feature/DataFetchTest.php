<?php

namespace Tests\Feature;

use App\Models\FifaRanking;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DataFetchTest extends TestCase
{
    use RefreshDatabase;

    private function fakeSources($fifaResponse): void
    {
        Http::fake([
            '*results.csv' => Http::response(
                "date,home_team,away_team,home_score,away_score,tournament,city,country,neutral\n".
                "2026-06-01,Argentina,Brazil,2,1,Friendly,Doha,Qatar,TRUE\n"
            ),
            '*shootouts.csv' => Http::response("date,home_team,away_team,winner\n"),
            '*api.fifa.com*' => $fifaResponse,
        ]);
    }

    public function test_fifa_rankings_ingested_from_live_api(): void
    {
        Team::create(['code' => 'ARG', 'name' => 'Argentina']);
        Team::create(['code' => 'BRA', 'name' => 'Brazil']);

        $this->fakeSources(Http::response(['Results' => [
            ['IdCountry' => 'ARG', 'TeamName' => [['Description' => 'Argentina']], 'Rank' => 1, 'TotalPoints' => 1889.06, 'ConfederationName' => 'CONMEBOL'],
            ['IdCountry' => 'BRA', 'TeamName' => [['Description' => 'Brazil']], 'Rank' => 5, 'TotalPoints' => 1760.5, 'ConfederationName' => 'CONMEBOL'],
            ['IdCountry' => 'ZZZ', 'TeamName' => [['Description' => 'Nowhere']], 'Rank' => 99, 'TotalPoints' => 900, 'ConfederationName' => 'X'],
        ]]));

        $this->artisan('data:fetch')->assertSuccessful();

        $this->assertDatabaseHas('fifa_rankings', [
            'team_id' => Team::where('code', 'ARG')->value('id'),
            'rank' => 1,
            'rank_date' => now()->toDateString(),
        ]);
        // Unknown nations are never created from the ranking feed.
        $this->assertDatabaseMissing('teams', ['name' => 'Nowhere']);
        $this->assertSame(2, FifaRanking::whereDate('rank_date', now()->toDateString())->count());
    }

    public function test_fifa_failure_keeps_existing_ranking(): void
    {
        $arg = Team::create(['code' => 'ARG', 'name' => 'Argentina']);
        Team::create(['code' => 'BRA', 'name' => 'Brazil']);
        FifaRanking::create(['team_id' => $arg->id, 'rank' => 1, 'total_points' => 1880, 'rank_date' => '2026-06-11']);

        $this->fakeSources(Http::response('upstream error', 500));

        // FIFA failure is non-fatal — the rest of the fetch still succeeds.
        $this->artisan('data:fetch')->assertSuccessful();

        $this->assertTrue(
            FifaRanking::where('team_id', $arg->id)->whereDate('rank_date', '2026-06-11')->exists()
        );
        $this->assertSame(0, FifaRanking::whereDate('rank_date', now()->toDateString())->count());
    }
}
