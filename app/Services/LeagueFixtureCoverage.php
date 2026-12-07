<?php

namespace App\Services;

use App\Models\League;
use App\Support\FootballFixtureStatus;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class LeagueFixtureCoverage
{
    private const UEFA = [2 => 8, 3 => 8, 848 => 6];

    private const FIELDS = ['played', 'win', 'draw', 'lose', 'goals_for', 'goals_against'];

    /** Compare the existing UTC date response after ingestion. A difference can
     * reflect an official correction, so report it without deleting or moving games.
     */
    public function calendarDifferences(string $date, array $payload, array $leagues): array
    {
        $now = now('UTC')->timestamp;
        $feed = [];
        foreach ($payload as $row) {
            $league = $row['league']['id'] ?? null;
            $id = $row['fixture']['id'] ?? null;
            $time = $row['fixture']['timestamp'] ?? null;
            if (in_array($league, $leagues, true) && is_int($id) && is_int($time) && $time >= $now
                && gmdate('Y-m-d', $time) === $date && in_array($row['fixture']['status']['short'] ?? null, ['NS', 'TBD'], true)) {
                $feed[$id] = $league.' '.gmdate('Y-m-d H:i:s', $time);
            }
        }
        $stored = DB::table('fixtures as f')->join('leagues as l', 'l.id', '=', 'f.league_id')
            ->whereIn('l.api_league_id', $leagues)->whereIn('f.status_short', ['NS', 'TBD'])
            ->whereBetween('f.kick_off', [$date.' 00:00:00', $date.' 23:59:59'])
            ->where('f.kick_off', '>=', gmdate('Y-m-d H:i:s', $now))
            ->get(['f.api_fixture_id', 'f.kick_off', 'l.api_league_id'])
            ->mapWithKeys(fn ($f) => [$f->api_fixture_id => $f->api_league_id.' '.$f->kick_off])->all();

        return array_filter([
            'missing_from_site' => array_keys(array_diff_key($feed, $stored)),
            'missing_from_feed' => array_keys(array_diff_key($stored, $feed)),
            'different_time_or_league' => array_keys(array_diff_assoc(array_intersect_key($feed, $stored), $stored)),
        ]);
    }

    /** A knockout or qualifying match cannot close a league-stage deficit. */
    public static function tableRound(int $id, ?string $round): bool
    {
        if (isset(self::UEFA[$id])) {
            return preg_match('/^League Stage - ([1-9])$/D', (string) $round, $m) === 1 && (int) $m[1] <= self::UEFA[$id];
        }

        $prefix = match ($id) {
            316 => 'FBiH',
            317 => 'RS',
            default => 'Regular Season',
        };

        return preg_match('/^'.$prefix.' - [1-9][0-9]?$/D', (string) $round) === 1;
    }

    /** Compare team participation, not only the total. A postponed game adds no appearance.
     *  Points deliberately do not enter the comparison because of federation adjustments.
     */
    public function inspect(League $league, int $season, bool $lock = false): array
    {
        $id = (int) $league->api_league_id;
        $clubs = $id === 210 ? 10 : (LeagueStandingsSync::CLUB_COUNTS[$id] ?? 0);
        $table = DB::table('standings as s')->join('teams as t', 't.id', '=', 's.team_id')
            ->where('s.league_id', $league->id)->where('s.season', $season)
            ->orderBy('s.team_id')->when($lock, fn ($q) => $q->lockForUpdate())->get(['s.*', 't.api_team_id']);
        $remaining = $api = $problems = $missing = [];
        $expected = $stored = $unlabelled = 0;
        foreach ($table as $row) {
            $api[$row->team_id] = $row->api_team_id;
            $remaining[$row->team_id] = array_intersect_key((array) $row, array_flip(self::FIELDS));
            if ($row->played !== $row->win + $row->draw + $row->lose || min($remaining[$row->team_id]) < 0) {
                $problems[] = 'invalid standings '.$row->api_team_id;
            }
            $expected += $row->played;
        }
        if (! $clubs || count($table) !== $clubs || count(array_unique($api)) !== $clubs || $expected % 2) {
            $problems[] = 'incomplete standings';
        }
        $expected /= 2;
        $games = DB::table('fixtures as f')->leftJoin('fixture_scores as s', 's.fixture_id', '=', 'f.id')
            ->where('f.league_id', $league->id)->where('f.season', $season)
            ->whereIn('f.status_short', FootballFixtureStatus::COMPLETED)
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get(['f.api_fixture_id', 'f.round', 'f.kick_off', 'f.home_team_id', 'f.away_team_id', 's.goals_home', 's.goals_away']);
        $slots = [];
        foreach ($games as $game) {
            if (blank($game->round)) {
                $unlabelled++;
            }
            if (! self::tableRound($id, $game->round) && (isset(self::UEFA[$id]) || filled($game->round))) {
                continue;
            }
            $stored++;
            if (! isset($api[$game->home_team_id], $api[$game->away_team_id]) || $game->home_team_id === $game->away_team_id
                || $game->kick_off > now('UTC')->toDateTimeString() || $game->goals_home === null || $game->goals_away === null
                || min($game->goals_home, $game->goals_away) < 0) {
                $problems[] = 'invalid final '.$game->api_fixture_id;

                continue;
            }
            foreach (['home' => 'away', 'away' => 'home'] as $side => $other) {
                $team = $game->{$side.'_team_id'};
                if (filled($game->round) && isset($slots[$game->round][$team])) {
                    $problems[] = 'duplicate round participant '.$game->api_fixture_id;
                }
                $slots[$game->round][$team] = true;
                $for = $game->{'goals_'.$side};
                $against = $game->{'goals_'.$other};
                $remaining[$team]['played']--;
                $remaining[$team][$for > $against ? 'win' : ($for === $against ? 'draw' : 'lose')]--;
                $remaining[$team]['goals_for'] -= $for;
                $remaining[$team]['goals_against'] -= $against;
            }
        }
        foreach ($remaining as $team => $values) {
            if ($values['played'] > 0) {
                $missing[$api[$team]] = $values['played'];
            }
            if (min($values) < 0 || (! $values['played'] && array_filter($values))) {
                $problems[] = 'standings behind or inconsistent '.$api[$team];
            }
        }
        $status = $problems ? 'review' : ($missing ? 'gap' : 'complete');

        return compact('status', 'expected', 'stored', 'missing', 'unlabelled', 'problems');
    }

    /** All missing results must reconcile together. A partial, ambiguous or stale response
     * cannot change even the first row in the batch. Re-read under locks after the HTTP call.
     */
    public function reconcile(League $league, int $season, array $byId, LeagueFixtureRecoveryWriter $writer): array
    {
        return DB::transaction(function () use ($league, $season, $byId, $writer) {
            $league = League::whereKey($league->id)->lockForUpdate()->firstOrFail();
            $before = $this->inspect($league, $season, true);
            if ($before['status'] !== 'gap') {
                return ['inserted' => 0, 'pending_finals' => []];
            }
            $known = DB::table('fixtures')->where('league_id', $league->id)->where('season', $season)
                ->lockForUpdate()->get(['api_fixture_id', 'home_team_id', 'away_team_id', 'round', 'status_short'])->keyBy('api_fixture_id');
            $roster = DB::table('standings as s')->join('teams as t', 't.id', '=', 's.team_id')
                ->where('s.league_id', $league->id)->where('s.season', $season)->pluck('t.id', 't.api_team_id');
            $inserted = 0;
            $pending = [];
            foreach ($byId as $id => $row) {
                $round = data_get($row, 'league.round');
                if (data_get($row, 'fixture.status.short') !== 'FT'
                    || ! is_string($round) || ! self::tableRound((int) $league->api_league_id, $round)) {
                    continue;
                }
                if ($known->has($id)) {
                    $candidate = $known[$id];
                    if (in_array($known[$id]->status_short, FootballFixtureStatus::PENDING, true)
                        && data_get($row, 'fixture.id') === $id
                        && ! $known->contains(fn ($other) => $other !== $candidate && $other->round === $round
                            && array_intersect([$candidate->home_team_id, $candidate->away_team_id], [$other->home_team_id, $other->away_team_id]))
                        && $writer->finishPending($row) === 'updated') {
                        $pending[] = $id;
                    }
                    continue;
                }
                $home = $roster->get(data_get($row, 'teams.home.id'));
                $away = $roster->get(data_get($row, 'teams.away.id'));
                if (! $home || ! $away || data_get($row, 'league.id') !== (int) $league->api_league_id
                    || data_get($row, 'league.season') !== $season || data_get($row, 'fixture.id') !== $id
                    || $known->contains(fn ($f) => ($f->round === $round && array_intersect([$home, $away], [$f->home_team_id, $f->away_team_id]))
                        || (blank($f->round) && $f->home_team_id === $home && $f->away_team_id === $away))
                    || $writer->insertFinal($row) !== 'inserted') {
                    throw new UnexpectedValueException("Ambiguous missing final {$id}");
                }
                $inserted++;
            }
            if ($this->inspect($league, $season, true)['status'] !== 'complete') {
                throw new UnexpectedValueException('Candidate results do not reproduce every club record');
            }

            return ['inserted' => $inserted, 'pending_finals' => $pending];
        }, 3);
    }
}
