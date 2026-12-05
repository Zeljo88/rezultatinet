<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\FixtureScore;
use App\Models\League;
use App\Models\Team;
use App\Support\FootballFixtureStatus;
use App\Support\MatchRoute;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

final class LeagueFixtureRecoveryWriter
{
    /** @param array<int, array{0:int,1:int}> $verifiedAwards Reviewed provider fixture IDs and official awarded scores. */
    public function __construct(private readonly array $verifiedAwards = []) {}

    /** A dry run returns the projected outcome without changing rows, sequences or caches. */
    public function write(array $row, bool $allowInsert, bool $apply): string
    {
        $identity = [
            'api_fixture_id' => data_get($row, 'fixture.id'),
            'api_league_id' => data_get($row, 'league.id'),
            'season' => data_get($row, 'league.season'),
            'home_api_id' => data_get($row, 'teams.home.id'),
            'away_api_id' => data_get($row, 'teams.away.id'),
        ];
        foreach ($identity as $id) {
            if (!is_int($id) || $id < 1 || $id > 4294967295) {
                return 'conflict';
            }
        }
        $round = data_get($row, 'league.round');
        if ($identity['home_api_id'] === $identity['away_api_id']
            || $identity['season'] < 2000 || $identity['season'] > 2100
            || ($round !== null && (!is_string($round) || mb_strlen($round) > 50))) {
            return 'conflict';
        }

        $award = $this->verifiedAwards[$identity['api_fixture_id']] ?? null;
        $status = data_get($row, 'fixture.status.short');
        if (!in_array($status, ['FT', 'NS', 'PST'], true) && !($award && $status === 'AWD')) {
            // These require separate adjudication or extra-time/penalty rendering.
            return in_array($status, ['AWD', 'WO', 'AET', 'PEN'], true) ? 'conflict' : 'skipped';
        }
        try {
            $facts = (new StaleFixturePolicy)->response([$row], $identity);
        } catch (UnexpectedValueException|InvalidFormatException) {
            return 'conflict';
        }
        $fields = $facts['fixture'];
        $scores = $facts['score'];
        if ($award !== null) {
            if (!$allowInsert || !in_array($status, ['FT', 'AWD'], true)
                || [$scores['goals_home'], $scores['goals_away']] !== $award
                || !is_int($award[0]) || !is_int($award[1])) {
                return 'conflict';
            }
            $fields['status_short'] = 'AWD';
            $fields['status_long'] = 'Match Awarded';
            $fields['elapsed_minute'] = $fields['elapsed_extra'] = null;
            $scores = array_fill_keys(StaleFixturePolicy::SCORE_FIELDS, null);
            [$scores['goals_home'], $scores['goals_away']] = $award;
            [$scores['home_fulltime'], $scores['away_fulltime']] = $award;
        }
        $kickoff = CarbonImmutable::parse($fields['kick_off'], 'UTC');
        $final = in_array($fields['status_short'], ['FT', 'AWD'], true);
        if ($final && $kickoff->isFuture()) {
            return 'conflict';
        }
        if ($status === 'NS' && !$kickoff->isFuture()) {
            return 'skipped';
        }

        try {
            return DB::transaction(function () use ($identity, $fields, $scores, $row, $round, $kickoff, $allowInsert, $apply) {
                $league = League::where('api_league_id', $identity['api_league_id'])->lockForUpdate()->first();
                if (!$league) {
                    return 'conflict';
                }
                $fixture = Fixture::where('api_fixture_id', $identity['api_fixture_id'])->lockForUpdate()->first();
                if (!$fixture && (!$allowInsert || $fields['status_short'] === 'PST')) {
                    return 'skipped';
                }
                $teams = [];
                foreach (['home', 'away'] as $side) {
                    $apiId = $identity[$side.'_api_id'];
                    $team = Team::where('api_team_id', $apiId)->lockForUpdate()->first();
                    if (!$team) {
                        $name = data_get($row, "teams.$side.name");
                        if ($fixture || !is_string($name) || trim($name) === '' || mb_strlen($name) > 100) {
                            return 'conflict';
                        }
                        // Never rename an established team or take over its public slug.
                        $slug = (Str::slug($name) ?: 'klub').'-'.$apiId;
                        if (Team::where('slug', $slug)->exists()) {
                            return 'conflict';
                        }
                        $team = new Team(['api_team_id' => $apiId, 'name' => trim($name), 'slug' => $slug]);
                    }
                    $teams[$side] = $team;
                }
                $home = $teams['home'];
                $away = $teams['away'];
                $score = $fixture ? FixtureScore::where('fixture_id', $fixture->id)->lockForUpdate()->first() : null;
                if ($fixture) {
                    if ((int) $fixture->league_id !== (int) $league->id || (int) $fixture->season !== $identity['season']
                        || (int) $fixture->home_team_id !== (int) $home->id || (int) $fixture->away_team_id !== (int) $away->id
                        || ($fixture->round && $round && $fixture->round !== $round)) {
                        return 'conflict';
                    }
                    if ($fixture->status_short === $fields['status_short'] && $fixture->kick_off?->equalTo($kickoff)) {
                        if (!$score) {
                            return in_array($fixture->status_short, ['FT', 'AWD'], true) ? 'conflict' : 'unchanged';
                        }

                        return $score->only(StaleFixturePolicy::SCORE_FIELDS) === $scores ? 'unchanged' : 'conflict';
                    }
                    if (!FootballFixtureStatus::isOverdue($fixture->status_short, $fixture->kick_off, now('UTC'))) {
                        return 'skipped';
                    }
                    if ($fixture->elapsed_minute !== null || $fixture->elapsed_extra !== null
                        || ($score && array_filter($score->only(StaleFixturePolicy::SCORE_FIELDS), fn ($v) => $v !== null))) {
                        return 'conflict';
                    }
                    if ($fixture->kick_off->toDateString() !== $kickoff->toDateString()
                        && MatchRoute::canonicalSlugs(collect([$fixture]))->has($fixture->id)
                        && !MatchRoute::hasRescheduleAlias($fixture)) {
                        return 'conflict';
                    }
                }
                if ($home->exists && $away->exists && Fixture::where('home_team_id', $home->id)
                    ->where('away_team_id', $away->id)->where('api_fixture_id', '!=', $identity['api_fixture_id'])
                    ->where(function ($q) use ($kickoff, $round, $league, $identity) {
                        $q->whereDate('kick_off', $kickoff->toDateString());
                        if (filled($round)) {
                            $q->orWhere(fn ($other) => $other->where('league_id', $league->id)
                                ->where('season', $identity['season'])->where('round', $round));
                        }
                    })->lockForUpdate()->first()) {
                    return 'conflict';
                }

                $outcome = $fixture ? 'updated' : 'inserted';
                if (!$apply) {
                    return $outcome;
                }
                foreach ($teams as $team) {
                    if (!$team->exists) {
                        $team->save();
                    }
                }
                $fixture ??= new Fixture([
                    'api_fixture_id' => $identity['api_fixture_id'], 'league_id' => $league->id,
                    'season' => $identity['season'], 'home_team_id' => $home->id, 'away_team_id' => $away->id,
                ]);
                $fixture->fill($fields + ['round' => $round ?: $fixture->round])->save();
                $score ??= new FixtureScore(['fixture_id' => $fixture->id]);
                $score->fill($scores);
                $score->updated_at = now('UTC');
                $score->save();
                DB::afterCommit(static function () use ($league) {
                    foreach (['next_matches_league', 'upcoming_fixtures', 'recent_results'] as $key) {
                        Cache::forget($key.':'.$league->id);
                    }
                });

                return $outcome;
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            // Another importer claimed an ID or slug. The transaction rolled back.
            return 'conflict';
        }
    }
}
