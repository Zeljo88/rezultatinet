<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class HnlStandingsSplits
{
    private const TOTALS = [
        'played' => 0, 'win' => 0, 'draw' => 0, 'lose' => 0,
        'goals_for' => 0, 'goals_against' => 0, 'goal_diff' => 0, 'points' => 0,
    ];

    public static function rows(int $leagueId, int $season, array $standings, string $venue): array
    {
        $fixtures = DB::table('fixtures')->leftJoin('fixture_scores', 'fixtures.id', '=', 'fixture_scores.fixture_id')
            ->where('league_id', $leagueId)->where('season', $season)
            ->whereIn('status_short', FootballFixtureStatus::COMPLETED)->where('kick_off', '<=', now())
            ->select('home_team_id', 'away_team_id')
            ->selectRaw('COALESCE(home_fulltime, goals_home) AS home_goals, COALESCE(away_fulltime, goals_away) AS away_goals')
            ->get();

        $totals = array_fill_keys(array_column($standings, 'team_id'), ['home' => self::TOTALS, 'away' => self::TOTALS]);
        foreach ($fixtures as $fixture) {
            $home = $fixture->home_team_id;
            $away = $fixture->away_team_id;
            if (! isset($totals[$home], $totals[$away], $fixture->home_goals, $fixture->away_goals)) {
                return [];
            }

            self::record($totals[$home]['home'], (int) $fixture->home_goals, (int) $fixture->away_goals);
            self::record($totals[$away]['away'], (int) $fixture->away_goals, (int) $fixture->home_goals);
        }

        $rows = [];
        foreach ($standings as $standing) {
            $split = $totals[$standing['team_id']];
            foreach (array_keys(self::TOTALS) as $field) {
                if (! isset($standing[$field]) || $split['home'][$field] + $split['away'][$field] !== (int) $standing[$field]) {
                    return [];
                }
            }
            $rows[] = $split[$venue] + $standing;
        }

        $rows = collect($rows)->sortBy([
            ['points', 'desc'], ['goal_diff', 'desc'], ['goals_for', 'desc'], ['rank', 'asc'],
        ])->values();

        return $rows->map(fn (array $row, int $index) => ['rank' => $index + 1] + $row)->all();
    }

    private static function record(array &$row, int $scored, int $conceded): void
    {
        $result = match ($scored <=> $conceded) {
            1 => 'win',
            0 => 'draw',
            -1 => 'lose',
        };

        $row['played']++;
        $row[$result]++;
        $row['goals_for'] += $scored;
        $row['goals_against'] += $conceded;
        $row['goal_diff'] += $scored - $conceded;
        $row['points'] += ['win' => 3, 'draw' => 1, 'lose' => 0][$result];
    }
}
