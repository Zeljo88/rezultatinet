<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\FixtureScore;
use App\Models\League;
use App\Models\Team;
use App\Support\FootballFixtureStatus;
use App\Support\MatchRoute;
use App\Support\ReviewedFixtures;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

final class LeagueFixtureRecoveryWriter
{
    public const REVISIT = ['PST', '1H', 'HT', '2H', 'ET', 'BT', 'P', 'LIVE', 'INT', 'SUSP'];

    /** @param array<int, array{0:int,1:int}> $verifiedAwards Reviewed provider fixture IDs and official awarded scores. */
    public function __construct(private readonly array $verifiedAwards = []) {}

    /** A dry run returns the projected outcome without changing rows, sequences or caches. */
    public function write(array $row, bool $allowInsert, bool $apply): string
    {
        return $this->persist($row, $allowInsert, $apply, 'reviewed');
    }

    public function recover(array $row, bool $apply = true): string
    {
        return $this->persist($row, false, $apply, 'recover');
    }

    public function fillRound(array $row, bool $apply): string
    {
        return $this->persist($row, false, $apply, 'round');
    }

    /** Called only in the transaction that verifies the resulting table against every club. */
    public function insertFinal(array $row): string
    {
        return $this->persist($row, true, true, 'insert');
    }

    /** Only the coverage transaction may advance a pending match before the normal deadline. */
    public function finishPending(array $row): string
    {
        if (! DB::transactionLevel() || data_get($row, 'fixture.status.short') !== 'FT') {
            return 'skipped';
        }

        return $this->persist($row, false, true, 'pending');
    }

    private function persist(array $row, bool $allowInsert, bool $apply, string $mode): string
    {
        $identity = [
            'api_fixture_id' => data_get($row, 'fixture.id'),
            'api_league_id' => data_get($row, 'league.id'),
            'season' => data_get($row, 'league.season'),
            'home_api_id' => data_get($row, 'teams.home.id'),
            'away_api_id' => data_get($row, 'teams.away.id'),
        ];
        foreach ($identity as $id) {
            if (! is_int($id) || $id < 1 || $id > 4294967295) {
                return 'conflict';
            }
        }
        $round = data_get($row, 'league.round');
        if ($identity['home_api_id'] === $identity['away_api_id']
            || $identity['season'] < 2000 || $identity['season'] > 2100
            || ($round !== null && (! is_string($round) || mb_strlen($round) > 50))) {
            return 'conflict';
        }

        $award = $this->verifiedAwards[$identity['api_fixture_id']] ?? null;
        $status = data_get($row, 'fixture.status.short');
        if ($mode !== 'reviewed' && ReviewedFixtures::protects($identity['api_fixture_id'])
            && ($mode !== 'recover' || $status !== 'FT')) {
            return 'skipped';
        }
        if (in_array($mode, ['round', 'insert', 'pending'], true) && ($status !== 'FT' || ! filled($round))) {
            return 'skipped';
        }
        if (in_array($mode, ['round', 'insert', 'pending'], true)
            && ! LeagueFixtureCoverage::tableRound($identity['api_league_id'], $round)) {
            return 'conflict';
        }
        if (! in_array($status, ['FT', 'NS', 'PST'], true) && ! ($award && $status === 'AWD')) {
            // These require separate adjudication or extra-time/penalty rendering.
            return in_array($status, ['AWD', 'WO', 'AET', 'PEN'], true) ? 'conflict' : 'skipped';
        }
        try {
            $facts = (new StaleFixturePolicy)->response([$row], $identity);
        } catch (UnexpectedValueException|InvalidFormatException|\TypeError) {
            return 'conflict';
        }
        $fields = $facts['fixture'];
        $scores = $facts['score'];
        if ($award !== null) {
            if (! $allowInsert || ! in_array($status, ['FT', 'AWD'], true)
                || [$scores['goals_home'], $scores['goals_away']] !== $award
                || ! is_int($award[0]) || ! is_int($award[1])) {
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
        if ($status === 'NS' && ! $kickoff->isFuture()) {
            return 'skipped';
        }

        try {
            return DB::transaction(function () use ($identity, $fields, $scores, $row, $round, $kickoff, $allowInsert, $apply, $mode) {
                $league = League::where('api_league_id', $identity['api_league_id'])->lockForUpdate()->first();
                if (! $league) {
                    return 'conflict';
                }
                $fixture = Fixture::where('api_fixture_id', $identity['api_fixture_id'])->lockForUpdate()->first();
                if ($fixture && $mode === 'insert') {
                    return 'conflict';
                }
                if (! $fixture && (! $allowInsert || $fields['status_short'] === 'PST')) {
                    return 'skipped';
                }
                $teams = [];
                foreach (['home', 'away'] as $side) {
                    $apiId = $identity[$side.'_api_id'];
                    $team = Team::where('api_team_id', $apiId)->lockForUpdate()->first();
                    if (! $team) {
                        $name = data_get($row, "teams.$side.name");
                        if ($mode !== 'reviewed' || $fixture || ! is_string($name) || trim($name) === '' || mb_strlen($name) > 100) {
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
                    // FixtureScore declares a public updated_at flag which shadows the database column.
                    $scoreTime = $score?->getRawOriginal('updated_at');
                    if ($mode === 'pending') {
                        $quiet = now('UTC')->subHours(2);
                        if (! in_array($fixture->status_short, FootballFixtureStatus::PENDING, true)
                            || ! $fixture->kick_off?->equalTo($kickoff) || $kickoff->gt($quiet)
                            || $fixture->kick_off->lt(now('UTC')->subDay()) || $fixture->round !== $round
                            || $fixture->updated_at?->gt($quiet)
                            || ($scoreTime && CarbonImmutable::parse($scoreTime, 'UTC')->gt($quiet))) {
                            return 'skipped';
                        }
                    }
                    if ($mode === 'recover' && ReviewedFixtures::protects($identity['api_fixture_id'])
                        && (! $fixture->kick_off?->equalTo($kickoff) || ReviewedFixtures::rejects($fixture, $row))) {
                        return 'conflict';
                    }
                    if ((int) $fixture->league_id !== (int) $league->id || (int) $fixture->season !== $identity['season']
                        || (int) $fixture->home_team_id !== (int) $home->id || (int) $fixture->away_team_id !== (int) $away->id
                        || ($fixture->round && $round && $fixture->round !== $round)) {
                        return 'conflict';
                    }
                    if ($fixture->status_short === $fields['status_short'] && $fixture->kick_off?->equalTo($kickoff)) {
                        if ($mode === 'round') {
                            if (! $score || $score->goals_home !== $scores['goals_home'] || $score->goals_away !== $scores['goals_away']) {
                                return 'conflict';
                            }
                            if (filled($fixture->round)) {
                                return 'unchanged';
                            }
                            $participants = [$home->id, $away->id];
                            if (Fixture::where('league_id', $league->id)->where('season', $identity['season'])->where('round', $round)
                                ->where(fn ($q) => $q->whereIn('home_team_id', $participants)->orWhereIn('away_team_id', $participants))
                                ->lockForUpdate()->first()) {
                                return 'conflict';
                            }
                            if ($apply) {
                                $fixture->fill(['round' => $round])->saveOrFail();
                            }

                            return 'updated';
                        }
                        if (! $score) {
                            return in_array($fixture->status_short, ['FT', 'AWD'], true) ? 'conflict' : 'unchanged';
                        }

                        return $score->only(StaleFixturePolicy::SCORE_FIELDS) === $scores ? 'unchanged' : 'conflict';
                    }
                    if ($mode === 'round') {
                        return 'conflict';
                    }
                    $revisit = $mode === 'recover' && in_array($fixture->status_short, self::REVISIT, true)
                        && $fixture->kick_off?->lt(now('UTC')->subDay());
                    if ($mode !== 'pending' && ! $revisit && ! FootballFixtureStatus::isOverdue($fixture->status_short, $fixture->kick_off, now('UTC'))) {
                        return 'skipped';
                    }
                    if ($revisit && ($fixture->updated_at?->gt(now('UTC')->subHours(2))
                        || ($scoreTime && CarbonImmutable::parse($scoreTime, 'UTC')->gt(now('UTC')->subHours(2))))) {
                        return 'skipped';
                    }
                    // A stale live observation may advance to a verified final. Never erase
                    // recorded progress on a reschedule or discard additional periods.
                    if ($revisit && $fields['status_short'] === 'FT') {
                        foreach (['home_extratime', 'away_extratime', 'home_penalties', 'away_penalties'] as $field) {
                            if ($score?->$field !== null) {
                                return 'conflict';
                            }
                        }
                        foreach (['home_halftime', 'away_halftime', 'home_fulltime', 'away_fulltime'] as $field) {
                            if ($score?->$field !== null && $scores[$field] !== $score->$field) {
                                return 'conflict';
                            }
                        }
                        if ($score && ($score->goals_home > $scores['goals_home'] || $score->goals_away > $scores['goals_away'])) {
                            return 'conflict';
                        }
                    } elseif ($fixture->elapsed_minute !== null || $fixture->elapsed_extra !== null
                        || ($score && array_filter($score->only(StaleFixturePolicy::SCORE_FIELDS), fn ($v) => $v !== null))) {
                        return 'conflict';
                    }
                    if ($fixture->kick_off->toDateString() !== $kickoff->toDateString()
                        && MatchRoute::canonicalSlugs(collect([$fixture]))->has($fixture->id)
                        && ! MatchRoute::hasRescheduleAlias($fixture)) {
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
                if (! $apply) {
                    return $outcome;
                }
                foreach ($teams as $team) {
                    if (! $team->exists) {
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
                $score->setAttribute('updated_at', now('UTC'));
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
