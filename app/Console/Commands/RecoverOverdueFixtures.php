<?php

namespace App\Console\Commands;

use App\Exceptions\ApiFootballBlocked;
use App\Models\Fixture;
use App\Services\ApiFootball\ApiFootballGateway;
use App\Services\LeagueFixtureRecoveryWriter;
use App\Services\LeagueStandingsSync;
use App\Support\FootballFixtureStatus;
use App\Support\LeagueRoute;
use App\Support\SitemapLeaguePolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

final class RecoverOverdueFixtures extends Command
{
    protected $signature = 'fixtures:recover-overdue {--apply : Fetch and reconcile eligible existing matches}';

    protected $description = 'Count overdue featured fixtures offline, or reconcile them in league and season batches';

    public function handle(ApiFootballGateway $api, LeagueFixtureRecoveryWriter $writer): int
    {
        $pending = Fixture::query()->join('leagues as l', 'l.id', '=', 'fixtures.league_id')
            ->whereIn('l.api_league_id', array_map(LeagueRoute::id(...), SitemapLeaguePolicy::SLUGS))
            ->whereIn('fixtures.status_short', FootballFixtureStatus::PENDING)
            ->where('fixtures.kick_off', '<', now('UTC')->subDay())
            ->orderByDesc('fixtures.kick_off')
            ->get(['l.api_league_id', 'fixtures.api_fixture_id', 'fixtures.season', 'fixtures.kick_off']);
        $this->info("Overdue fixtures: {$pending->count()}");
        if (! $this->option('apply')) {
            return self::SUCCESS;
        }

        $failed = false;
        $groups = $pending->filter(fn ($f) => ! Cache::has($this->key($f)))
            ->groupBy(fn ($f) => $f->api_league_id.':'.$f->season)
            // Rotate batches when the shared budget cannot cover every season.
            ->sortBy(fn ($group, $key) => Cache::get('league-recovery:last:'.$key, 0));
        foreach ($groups as $key => $group) {
            $league = (int) $group->first()->api_league_id;
            $season = (int) $group->first()->season;
            if ($season < 1900 || $season > now()->year + 1) {
                Log::warning('Fixture recovery needs a valid season', compact('league', 'season'));
                $failed = true;

                continue;
            }
            try {
                $rows = $api->get('/fixtures', compact('league', 'season'), 'fixture_repair', 'LeagueFixtureRecovery',
                    validateEnvelope: static function (array $e): void {
                        if (($e['errors'] ?? null) !== [] || ($e['paging']['current'] ?? null) !== 1 || ($e['paging']['total'] ?? null) !== 1
                            || ($e['results'] ?? null) !== count($e['response'])) {
                            throw new UnexpectedValueException('Incomplete fixture response');
                        }
                    });
                Cache::put('league-recovery:last:'.$key, now()->timestamp, now()->addMonth());
                $byId = [];
                foreach ($rows as $row) {
                    $id = $row['fixture']['id'] ?? null;
                    if (! is_int($id) || $id <= 0 || isset($byId[$id])
                        || ($row['league']['id'] ?? null) !== $league || ($row['league']['season'] ?? null) !== $season) {
                        throw new UnexpectedValueException('Ambiguous fixture response');
                    }
                    $byId[$id] = $row;
                }
                if (! $byId) {
                    throw new UnexpectedValueException('No usable fixture response');
                }
                $counts = [];
                foreach ($group as $fixture) {
                    $id = (int) $fixture->api_fixture_id;
                    $result = isset($byId[$id]) ? $writer->write($byId[$id], false, true) : 'missing';
                    $counts[$result] = ($counts[$result] ?? 0) + 1;
                    if ($result === 'updated') {
                        Log::info('Recovered overdue fixture', compact('league', 'season', 'id') + [
                            'previous_kickoff' => $fixture->kick_off->toIso8601String(),
                            'status' => $byId[$id]['fixture']['status']['short'],
                        ]);
                    }
                    if ($result !== 'updated' && $result !== 'unchanged') {
                        // New misses get a daily retry. Older unresolved games get a weekly retry.
                        // Key by match and kickoff so new misses never wait for the rest of a season.
                        $days = $fixture->kick_off->lt(now('UTC')->subWeek()) ? 7 : 1;
                        Cache::put($this->key($fixture), true, now()->addDays($days)->subHour());
                        Log::warning('Unresolved overdue fixture', compact('league', 'season', 'id', 'result'));
                    }
                }
                Log::info('League fixture recovery', compact('league', 'season', 'counts'));
                $this->line("$league/$season ".json_encode($counts));
                if (! empty($counts['updated'])) {
                    app(LeagueStandingsSync::class)->refreshAfterRecovery($league, $season);
                }
            } catch (ApiFootballBlocked $e) {
                $this->warn('Recovery deferred by provider quota or circuit guard.');
                Log::warning('League fixture recovery deferred', compact('league', 'season'));

                return self::FAILURE;
            } catch (\Throwable $e) {
                $failed = true;
                Cache::put('league-recovery:last:'.$key, now()->timestamp, now()->addMonth());
                Log::error('League fixture recovery failed', compact('league', 'season') + ['exception' => $e::class]);
                $this->error("$league/$season failed. Inspect the recovery log.");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function key(Fixture $fixture): string
    {
        return 'league-recovery:'.$fixture->api_fixture_id.':'.$fixture->kick_off->timestamp;
    }
}
