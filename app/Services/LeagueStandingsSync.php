<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Standing;
use App\Models\Team;
use App\Support\FootballFixtureStatus;
use App\Support\MontenegroStandings;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use UnexpectedValueException;

final class LeagueStandingsSync
{
    public const CLUB_COUNTS = [
        315 => 10, 373 => 10, 286 => 14, 287 => 16, 78 => 18, 61 => 18, 140 => 20, 39 => 20,
        135 => 20, 2 => 36, 3 => 36, 848 => 36, 211 => 16, 946 => 16, 316 => 16, 317 => 14,
        355 => 10, 371 => 10, 664 => 10,
    ];

    private const LEAGUE_PHASE_GAMES = [2 => 8, 3 => 8, 848 => 6];

    public function __construct(private readonly ApiFootballService $api) {}

    // The deployed client returns only the response list. Retain its original
    // envelope for the duration of this import so paging and parameters can also be checked.
    public static function observeResponse(ResponseReceived $event): void
    {
        $target = Context::getHidden('league_standings_request');
        if ($target !== null && $event->request->method() === 'GET'
            && $event->request->url() === $target && $event->response->successful()) {
            Context::addHidden('league_standings_envelope', $event->response->json());
        }
    }

    // Both 2026/27 tables were checked against the federations on 5 December.
    // The provider omits RS and trails the FBiH results and disciplinary decisions.
    private const LOCAL_SEASON = [316 => 2026, 317 => 2026];

    public function refreshAfterRecovery(int $providerLeague, int $season): void
    {
        if ((self::LOCAL_SEASON[$providerLeague] ?? null) !== $season) {
            return;
        }
        $id = League::where('api_league_id', $providerLeague)->value('id');
        if (Standing::where('league_id', $id)->where('season', $season)->exists()) {
            $this->sync($providerLeague, localOnly: true);
        }
    }

    public function sync(int $providerLeague, bool $localOnly = false): int
    {
        // Lock before fetching so overlapping runs cannot publish in reverse order.
        // A database retry would make another provider request.
        return DB::transaction(function () use ($providerLeague, $localOnly): int {
            $league = League::where('api_league_id', $providerLeague)->lockForUpdate()->firstOrFail();
            $fixtures = Fixture::where('league_id', $league->id);
            // The German and French relegation play-offs include a second-tier club.
            if (in_array($providerLeague, [78, 61], true)) {
                $fixtures->where('round', 'like', 'Regular Season - %');
            }
            // Qualifying and knockout games do not belong to the UEFA league table.
            if (isset(self::LEAGUE_PHASE_GAMES[$providerLeague])) {
                $fixtures->whereIn('round', array_map(
                    fn (int $round) => 'League Stage - '.$round,
                    range(1, self::LEAGUE_PHASE_GAMES[$providerLeague])
                ));
            }
            $now = now('UTC');
            $season = (clone $fixtures)->whereBetween('kick_off', [$now->copy()->subDays(45), $now])
                ->whereBetween('season', [$now->year - 1, $now->year])->max('season');
            $reviewed = self::LOCAL_SEASON[$providerLeague] ?? null;
            if ($reviewed !== null && $season === null) {
                // A winter break can exceed 45 days. Never select a future-only successor.
                $started = (clone $fixtures)->where('kick_off', '<=', $now)->max('season');
                if ((int) $started === $reviewed) {
                    $season = $reviewed;
                }
            }
            if ($season === null) {
                throw new UnexpectedValueException('No recent fixtures identify the season.');
            }
            $season = (int) $season;
            if (Standing::where('league_id', $league->id)->where('season', '>', $season)->exists()) {
                throw new UnexpectedValueException('Refusing to refresh an older standings archive.');
            }
            $fixtures->where('season', $season);
            $participants = (clone $fixtures)->select('home_team_id')
                ->union((clone $fixtures)->select('away_team_id'));
            $teams = Team::whereIn('id', $participants)->pluck('id', 'api_team_id')->all();
            if (count($teams) !== self::CLUB_COUNTS[$providerLeague]) {
                throw new UnexpectedValueException('Fixtures do not identify the expected league roster.');
            }
            $finished = (clone $fixtures)->whereIn('status_short', FootballFixtureStatus::COMPLETED)
                ->where('kick_off', '<=', $now)->get(['home_team_id', 'away_team_id']);
            $games = $finished->pluck('home_team_id')->concat($finished->pluck('away_team_id'))->countBy();

            $stored = Standing::where('league_id', $league->id)->where('season', $season)
                ->lockForUpdate()->get()->keyBy('team_id');
            if ($stored->keys()->diff(array_values($teams))->isNotEmpty()) {
                throw new UnexpectedValueException('Stored standings contain a club outside the fixture roster.');
            }
            if ($season === $reviewed) {
                $official = json_decode(file_get_contents(resource_path("data/bosnia-standings-$season.json")), true, flags: JSON_THROW_ON_ERROR);
                $rows = app(BosniaStandingsCalculator::class)->calculate($league, $season, $official[$providerLeague]);
                if (count($rows) !== count($teams) || array_diff(array_keys($rows), array_values($teams))) {
                    throw new UnexpectedValueException('Calculated standings do not match the fixture roster.');
                }
            } elseif ($localOnly) {
                throw new UnexpectedValueException('Recovery cannot request provider standings.');
            } else {
                $rows = $this->fetchTable($providerLeague, $season, $teams);
            }
            foreach ($rows as $teamId => $values) {
                $row = $stored->get($teamId) ?? new Standing(['league_id' => $league->id, 'season' => $season, 'team_id' => $teamId]);
                if ($values['played'] < max($row->played ?? 0, $games->get($teamId, 0))) {
                    throw new UnexpectedValueException('standings trail recorded games for club '.$teamId.'.');
                }
                $row->fill($values);
                if ($row->isDirty() && ! $row->save()) {
                    throw new \RuntimeException('standings write was cancelled.');
                }
            }

            DB::afterCommit(static function () use ($league) {
                foreach (['league-page:v2', 'league-table', 'table-page'] as $reader) {
                    Cache::forget("standings:{$reader}:{$league->id}");
                }
            });

            return $season;
        }, 1);
    }

    private function fetchTable(int $providerLeague, int $season, array $teams): array
    {
        $query = http_build_query(['league' => $providerLeague, 'season' => $season]);
        $target = rtrim(config('api_football.base_url'), '/').'/standings?'.$query;

        return Context::scope(function () use ($providerLeague, $season, $teams): array {
            $response = $this->api->getStandings($providerLeague, $season);
            $envelope = Context::getHidden('league_standings_envelope');
            if ($response === [] || ! is_array($envelope) || ($envelope['response'] ?? null) !== $response) {
                throw new UnexpectedValueException('The provider returned no complete standings.');
            }

            return $this->table($envelope, $providerLeague, $season, $teams);
        }, hidden: ['league_standings_request' => $target, 'league_standings_envelope' => null]);
    }

    private function table(array $envelope, int $providerLeague, int $season, array $teams): array
    {
        $league = $envelope['response'][0]['league'] ?? [];
        $groups = $league['standings'] ?? [];
        if (($envelope['get'] ?? null) !== 'standings' || ($envelope['errors'] ?? null) !== []
            || ! in_array($envelope['parameters']['league'] ?? null, [$providerLeague, (string) $providerLeague], true)
            || ! in_array($envelope['parameters']['season'] ?? null, [$season, (string) $season], true)
            || ($envelope['results'] ?? null) !== 1 || count($envelope['response'] ?? []) !== 1
            || ($envelope['paging']['current'] ?? null) !== 1 || ($envelope['paging']['total'] ?? null) !== 1
            || ($league['id'] ?? null) !== $providerLeague || ($league['season'] ?? null) !== $season
            || ! is_array($groups) || array_keys($groups) !== [0] || ! is_array($groups[0])
            || ! array_is_list($groups[0]) || count($groups[0]) !== self::CLUB_COUNTS[$providerLeague]) {
            throw new UnexpectedValueException('Unexpected standings competition, season or table size.');
        }

        $mapped = [];
        $ranks = [];
        foreach ($groups[0] as $row) {
            $apiId = $row['team']['id'] ?? null;
            $rank = $row['rank'] ?? null;
            if (! is_int($apiId) || ! isset($teams[$apiId]) || isset($mapped[$teams[$apiId]])
                || ! is_int($rank) || $rank < 1 || $rank > self::CLUB_COUNTS[$providerLeague] || isset($ranks[$rank])) {
                throw new UnexpectedValueException('standings contain an unexpected team or rank.');
            }
            $ranks[$rank] = $row['points'] ?? null;
            $values = ['rank' => $row['rank'], 'points' => $row['points'] ?? null, 'goal_diff' => $row['goalsDiff'] ?? null];
            foreach (['all' => '', 'home' => 'home_', 'away' => 'away_'] as $scope => $prefix) {
                $stats = $row[$scope] ?? [];
                foreach (['played', 'win', 'draw', 'lose'] as $field) {
                    $values[$prefix.$field] = $this->count($stats[$field] ?? null, 255);
                }
                foreach (['for', 'against'] as $field) {
                    $values[$prefix.'goals_'.$field] = $this->count($stats['goals'][$field] ?? null, 65535);
                }
                if ($stats['played'] !== $stats['win'] + $stats['draw'] + $stats['lose']) {
                    throw new UnexpectedValueException('games played disagree with results.');
                }
            }
            foreach (['played', 'win', 'draw', 'lose', 'goals_for', 'goals_against'] as $field) {
                if ($values[$field] !== $values['home_'.$field] + $values['away_'.$field]) {
                    throw new UnexpectedValueException('overall and venue totals disagree.');
                }
            }
            if (! is_int($values['points']) || $values['goal_diff'] !== $values['goals_for'] - $values['goals_against']) {
                throw new UnexpectedValueException('points or goal difference is invalid.');
            }
            if (isset(self::LEAGUE_PHASE_GAMES[$providerLeague])
                && $values['played'] > self::LEAGUE_PHASE_GAMES[$providerLeague]) {
                throw new UnexpectedValueException('UEFA table includes games beyond the league phase.');
            }
            // These competitions may only have overdue fixtures locally. Require
            // a played table before treating the provider as independent evidence.
            if (in_array($providerLeague, [316, 317], true) && $values['played'] === 0) {
                throw new UnexpectedValueException('No played standings for a league participant.');
            }
            foreach (['form' => 10, 'description' => 255] as $field => $limit) {
                $text = $row[$field] ?? null;
                if ($text !== null && (! is_string($text) || mb_strlen($text) > $limit)) {
                    throw new UnexpectedValueException('Invalid standing '.$field.'.');
                }
                $values[$field] = $text;
            }
            $mapped[$teams[$apiId]] = $values;
        }

        ksort($ranks);
        foreach ($ranks as $rank => $points) {
            if ($rank > 1 && $points > $ranks[$rank - 1]) {
                throw new UnexpectedValueException('Points disagree with the order of the standings.');
            }
        }

        foreach (['played' => 'played', 'win' => 'lose', 'lose' => 'win', 'draw' => 'draw',
            'goals_for' => 'goals_against', 'goals_against' => 'goals_for'] as $home => $away) {
            if (array_sum(array_column($mapped, 'home_'.$home)) !== array_sum(array_column($mapped, 'away_'.$away))) {
                throw new UnexpectedValueException('Home and away results do not balance across the table.');
            }
        }

        return MontenegroStandings::reviewedOrder($providerLeague, $season, $teams, $mapped);
    }

    private function count(mixed $value, int $maximum): int
    {
        if (! is_int($value) || $value < 0 || $value > $maximum) {
            throw new UnexpectedValueException('Missing or invalid numeric standing.');
        }

        return $value;
    }
}
