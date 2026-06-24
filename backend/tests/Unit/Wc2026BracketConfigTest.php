<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Locks the static knockout configuration: the fixed bracket tree and FIFA's
 * Annex C third-place allocation table (all 495 combinations). Pure data checks,
 * no Laravel/DB — the config file returns a plain array.
 */
class Wc2026BracketConfigTest extends TestCase
{
    private array $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = require __DIR__.'/../../config/wc2026.php';
    }

    public function test_bracket_has_the_full_32_match_knockout_tree(): void
    {
        $matches = $this->config['matches'];
        $this->assertCount(32, $matches);

        $byStage = [];
        foreach ($matches as $cfg) {
            $byStage[$cfg['stage']] = ($byStage[$cfg['stage']] ?? 0) + 1;
        }
        $this->assertSame(16, $byStage['R32']);
        $this->assertSame(8, $byStage['R16']);
        $this->assertSame(4, $byStage['QF']);
        $this->assertSame(2, $byStage['SF']);
        $this->assertSame(1, $byStage['final']);
        $this->assertSame(1, $byStage['third']);
    }

    public function test_every_match_source_references_resolve(): void
    {
        $matches = $this->config['matches'];
        $pools = $this->config['third_place']['pools'];

        foreach ($matches as $no => $cfg) {
            foreach (['home', 'away'] as $side) {
                $src = $cfg[$side];
                switch ($src[0]) {
                    case 'group':
                        $this->assertMatchesRegularExpression('/^[A-L]$/', $src[1], "match $no $side group");
                        $this->assertContains($src[2], ['W', 'R'], "match $no $side pos");
                        break;
                    case 'third':
                        $this->assertArrayHasKey($src[1], $pools, "match $no $side third slot has a pool");
                        break;
                    case 'winner':
                    case 'loser':
                        $this->assertArrayHasKey($src[1], $matches, "match $no $side references match {$src[1]}");
                        break;
                    default:
                        $this->fail("match $no $side has unknown source type {$src[0]}");
                }
            }
        }
    }

    public function test_third_place_host_slots_match_the_column_order(): void
    {
        $slots = [];
        foreach ($this->config['matches'] as $cfg) {
            foreach (['home', 'away'] as $side) {
                if ($cfg[$side][0] === 'third') {
                    $slots[] = $cfg[$side][1];
                }
            }
        }
        sort($slots);
        $order = $this->config['third_place']['match_order'];
        sort($order);

        $this->assertSame($order, $slots);
    }

    public function test_annex_c_table_covers_all_495_combinations_validly(): void
    {
        $assignments = $this->config['third_place']['assignments'];
        $order = $this->config['third_place']['match_order'];
        $pools = $this->config['third_place']['pools'];

        $this->assertCount(495, $assignments);

        // Every C(12,8) combination is present exactly once.
        $expected = $this->combinations(str_split('ABCDEFGHIJKL'), 8);
        $this->assertSame($expected, array_keys($this->ksortedCopy($assignments)));

        foreach ($assignments as $key => $value) {
            $this->assertSame(8, strlen($value), "row $key length");

            // Each host slot draws from a group in its allowed pool …
            for ($i = 0; $i < 8; $i++) {
                $slot = $order[$i];
                $this->assertStringContainsString(
                    $value[$i],
                    $pools[$slot],
                    "row $key slot $slot assigns {$value[$i]} outside pool {$pools[$slot]}"
                );
            }

            // … and the eight assigned groups are exactly the qualifying set.
            $assigned = str_split($value);
            sort($assigned);
            $this->assertSame($key, implode('', $assigned), "row $key must cover its own qualifying set");
        }
    }

    /** @return list<string> all sorted k-combinations of $items, as joined strings */
    private function combinations(array $items, int $k): array
    {
        $out = [];
        $n = count($items);
        $rec = function (int $start, array $chosen) use (&$rec, &$out, $items, $n, $k) {
            if (count($chosen) === $k) {
                $out[] = implode('', $chosen);

                return;
            }
            for ($i = $start; $i < $n; $i++) {
                $rec($i + 1, [...$chosen, $items[$i]]);
            }
        };
        $rec(0, []);
        sort($out);

        return $out;
    }

    private function ksortedCopy(array $a): array
    {
        ksort($a);

        return $a;
    }
}
