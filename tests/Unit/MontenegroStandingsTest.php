<?php

namespace Tests\Unit;

use App\Support\MontenegroStandings;
use PHPUnit\Framework\TestCase;

final class MontenegroStandingsTest extends TestCase
{
    public function test_only_the_verified_tie_is_corrected_and_position_labels_follow_the_rank(): void
    {
        $teams = [3744 => 10, 3748 => 20];
        $common = ['played' => 18, 'points' => 21, 'goal_diff' => -5];
        $rows = [
            10 => $common + ['win' => 5, 'draw' => 6, 'lose' => 7, 'goals_for' => 12, 'goals_against' => 17, 'rank' => 8, 'description' => 'Play-off'],
            20 => $common + ['win' => 4, 'draw' => 9, 'lose' => 5, 'goals_for' => 19, 'goals_against' => 24, 'rank' => 7, 'description' => null],
        ];
        $fixed = MontenegroStandings::reviewedOrder(355, 2026, $teams, $rows);
        $this->assertSame(7, $fixed[10]['rank']);
        $this->assertNull($fixed[10]['description']);
        $this->assertSame(8, $fixed[20]['rank']);
        $this->assertSame('Play-off', $fixed[20]['description']);
        $this->assertSame($fixed, MontenegroStandings::reviewedOrder(355, 2026, $teams, $fixed));
        $this->assertSame($rows, MontenegroStandings::reviewedOrder(355, 2025, $teams, $rows));
        $this->assertSame($rows, MontenegroStandings::reviewedOrder(371, 2026, $teams, $rows));
        $rows[20]['played']++;
        $this->assertSame($rows, MontenegroStandings::reviewedOrder(355, 2026, $teams, $rows));
    }
}
