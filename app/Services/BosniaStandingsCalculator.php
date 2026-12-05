<?php

namespace App\Services;

use App\Models\League;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class BosniaStandingsCalculator
{
    public const PROVISIONAL = 'Privremeni poredak';

    private const STATS = ['played', 'win', 'draw', 'lose', 'goals_for', 'goals_against'];

    // Federation tables checked on 5 December. Each includes one awarded 0–3.
    private const BASELINES = [
        316 => ['prefix' => 'FBiH', 'clubs' => 16, 'rounds' => 15, 'award' => [1606097, 4278, 14146]],
        317 => ['prefix' => 'RS', 'clubs' => 14, 'rounds' => 17, 'award' => [1609912, 3378, 3369]],
    ];

    /** @return array<int,array> Standing attributes keyed by local team ID, in rank order. */
    public function calculate(League $league, int $season, array $official): array
    {
        $id = (int) $league->api_league_id;
        $this->check($season === 2026 && isset(self::BASELINES[$id]), 'Unsupported league or season');
        $base = self::BASELINES[$id];
        $this->check(array_is_list($official) && count($official) === $base['clubs'], 'Incomplete federation table');

        $expected = [];
        foreach ($official as $index => $row) {
            foreach (['api_team_id', 'rank', ...self::STATS, 'goal_diff', 'points'] as $field) {
                $this->check(is_int($row[$field] ?? null), "Invalid federation field {$field}");
            }
            $api = $row['api_team_id'];
            $this->check($api > 0 && ! isset($expected[$api]) && $row['rank'] === $index + 1
                && $row['points'] <= ($official[$index - 1]['points'] ?? PHP_INT_MAX), 'Invalid federation order or club');
            $expected[$api] = $row;
        }
        $clubs = DB::table('teams')->whereIn('api_team_id', array_keys($expected))->pluck('id', 'api_team_id');
        $this->check($clubs->count() === count($expected), 'Missing local club');

        $rows = [];
        foreach ($expected as $api => $row) {
            // Bratstvo has 12 official points from 3 wins and 6 draws. Carry the
            // verified difference forward without inferring sanctions for other clubs.
            $rows[$clubs[$api]] = ['rank' => $row['rank'], 'form' => '', 'description' => null,
                'goal_diff' => 0, 'points' => $id === 316 && $api === 4278 ? -3 : 0];
            foreach (['', 'home_', 'away_'] as $prefix) {
                foreach (self::STATS as $stat) {
                    $rows[$clubs[$api]][$prefix.$stat] = 0;
                }
            }
        }

        $fixtures = DB::table('fixtures as f')
            ->leftJoin('fixture_scores as s', 's.fixture_id', '=', 'f.id')
            ->where('f.league_id', $league->id)->where('f.season', $season)
            ->orderBy('f.kick_off')->orderBy('f.id')->lockForUpdate()
            ->get(['f.api_fixture_id', 'f.home_team_id', 'f.away_team_id', 'f.round', 'f.kick_off',
                'f.status_short', 's.goals_home', 's.goals_away', 's.home_fulltime', 's.away_fulltime']);

        $latest = $base['rounds'];
        $rounds = $pairs = $later = [];
        $awardSeen = false;
        $now = now('UTC');
        foreach ($fixtures as $game) {
            $key = (int) $game->api_fixture_id;
            $this->check($key > 0 && preg_match('/^'.$base['prefix'].' - ([1-9][0-9]?)$/D', (string) $game->round, $match) === 1,
                "Unknown fixture or phase {$key}");
            $round = (int) $match[1];
            $home = (int) $game->home_team_id;
            $away = (int) $game->away_team_id;
            $this->check($round <= 2 * ($base['clubs'] - 1) && $home !== $away && isset($rows[$home], $rows[$away])
                && ! isset($rounds[$round][$home]) && ! isset($rounds[$round][$away]) && ! isset($pairs[$home][$away]),
                "Duplicate or invalid pairing {$key}");
            $rounds[$round][$home] = $rounds[$round][$away] = $pairs[$home][$away] = true;

            $baseline = $round <= $base['rounds'];
            if (! in_array($game->status_short, ['FT', 'AWD'], true)) {
                $this->check(! $baseline && ($game->status_short === 'PST'
                    || (in_array($game->status_short, ['NS', 'TBD', '1H', 'HT', '2H', 'LIVE'], true)
                        && $game->kick_off >= $now->copy()->subHours(3)->toDateTimeString())),
                    "Unresolved fixture {$key}");

                continue;
            }

            $this->check($game->kick_off && $game->kick_off <= $now->toDateTimeString()
                && ($game->kick_off < '2026-12-05') === $baseline, "Unexpected final date {$key}");
            foreach (['home', 'away'] as $side) {
                $goals = $game->{'goals_'.$side};
                $full = $game->{$side.'_fulltime'};
                $this->check(is_int($goals) && $goals >= 0 && ($full === null || $full === $goals), "Invalid score {$key}");
            }
            if ($baseline && ($game->status_short === 'AWD' || $key === $base['award'][0])) {
                [$award, $winnerOpponent, $winner] = $base['award'];
                $this->check(! $awardSeen && $game->status_short === 'AWD' && $key === $award
                    && $home === $clubs->get($winnerOpponent) && $away === $clubs->get($winner)
                    && $game->goals_home === 0 && $game->goals_away === 3, "Incorrect award {$key}");
                $awardSeen = true;
            }
            if ($baseline) {
                $this->record($rows, $game);
            } else {
                $latest = max($latest, $round);
                $later[] = $game;
            }
        }

        $this->check($awardSeen, 'Missing federation award');
        for ($round = 1; $round <= $latest; $round++) {
            $this->check(count($rounds[$round] ?? []) === $base['clubs'], "Incomplete round {$round}");
        }
        foreach ($expected as $api => $row) {
            foreach ([...self::STATS, 'goal_diff', 'points'] as $field) {
                $this->check($rows[$clubs[$api]][$field] === $row[$field], "Federation mismatch for {$api} in {$field}");
            }
        }

        if (! $later) {
            return $rows;
        }
        foreach ($later as $game) {
            $this->record($rows, $game);
        }
        uasort($rows, static fn ($a, $b) => ($b['points'] <=> $a['points'])
            ?: ($b['goal_diff'] <=> $a['goal_diff']) ?: ($b['goals_for'] <=> $a['goals_for'])
            ?: ($a['rank'] <=> $b['rank']));
        $rank = 0;
        foreach ($rows as &$row) {
            $row['rank'] = ++$rank;
            $row['description'] = self::PROVISIONAL;
        }

        return $rows;
    }

    private function record(array &$rows, object $game): void
    {
        foreach (['home' => 'away', 'away' => 'home'] as $side => $other) {
            $row = &$rows[$game->{$side.'_team_id'}];
            $for = $game->{'goals_'.$side};
            $against = $game->{'goals_'.$other};
            $result = $for > $against ? 'win' : ($for === $against ? 'draw' : 'lose');
            foreach (['', $side.'_'] as $prefix) {
                $row[$prefix.'played']++;
                $row[$prefix.$result]++;
                $row[$prefix.'goals_for'] += $for;
                $row[$prefix.'goals_against'] += $against;
            }
            $row['points'] += ['win' => 3, 'draw' => 1, 'lose' => 0][$result];
            $row['goal_diff'] += $for - $against;
            $row['form'] = strtoupper($result[0]).substr($row['form'], 0, 4);
        }
    }

    private function check(bool $valid, string $message): void
    {
        if (! $valid) {
            throw new UnexpectedValueException($message);
        }
    }
}
