<?php

namespace App\Services;

use App\Models\Team;
use Illuminate\Support\Str;

/**
 * Reconciles team names coming from heterogeneous source datasets
 * (martj42 results, FIFA rankings, …) to a single canonical Team row.
 *
 * Lookup is by a normalized form of the name plus any seeded aliases and the
 * FIFA code. Unknown names (historical teams not in the WC2026 set) are created
 * on the fly so the full match history can still be ingested.
 */
class TeamResolver
{
    /** @var array<string,Team> normalized name/alias/code => Team */
    private array $map = [];

    private bool $loaded = false;

    public function normalize(string $name): string
    {
        $s = strtolower(Str::ascii($name));
        $s = preg_replace('/[^a-z0-9]+/', ' ', $s);

        return trim($s);
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }
        Team::all()->each(fn (Team $t) => $this->index($t));
        $this->loaded = true;
    }

    private function index(Team $team): void
    {
        $this->map[$this->normalize($team->name)] = $team;
        if ($team->code) {
            $this->map[$this->normalize($team->code)] = $team;
        }
        foreach ($team->aliases ?? [] as $alias) {
            $this->map[$this->normalize($alias)] = $team;
        }
    }

    public function resolve(string $name): Team
    {
        $this->load();
        $key = $this->normalize($name);

        if (isset($this->map[$key])) {
            return $this->map[$key];
        }

        $team = Team::create(['name' => trim($name)]);
        $this->index($team);

        return $team;
    }

    /** Look up an existing team by name/alias/code without creating one. */
    public function find(string $name): ?Team
    {
        $this->load();

        return $this->map[$this->normalize($name)] ?? null;
    }
}
