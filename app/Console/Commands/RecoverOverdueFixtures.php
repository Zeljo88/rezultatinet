<?php

namespace App\Console\Commands;

use App\Exceptions\ApiFootballBlocked;
use App\Models\Fixture;
use App\Models\League;
use App\Services\ApiFootball\ApiFootballGateway;
use App\Services\LeagueFixtureCoverage;
use App\Services\LeagueFixtureRecoveryWriter;
use App\Services\LeagueStandingsSync;
use App\Support\FootballFixtureStatus;
use App\Support\LeagueRoute;
use App\Support\SitemapLeaguePolicy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

final class RecoverOverdueFixtures extends Command
{
    protected $signature = 'fixtures:recover-overdue {--apply : Fetch only batches with eligible overdue fixtures or a verified coverage gap}';

    protected $description = 'Audit featured league coverage offline, or reconcile results in league and season batches';

    public function handle(ApiFootballGateway $api, LeagueFixtureRecoveryWriter $writer, LeagueFixtureCoverage $coverage): int
    {
        $ids = array_map(LeagueRoute::id(...), SitemapLeaguePolicy::SLUGS);
        $leagues = League::whereIn('api_league_id', $ids)->get()->keyBy('api_league_id');
        $pending = Fixture::query()->join('leagues as l', 'l.id', '=', 'fixtures.league_id')
            ->whereIn('l.api_league_id', $ids)
            ->whereIn('fixtures.status_short', [...FootballFixtureStatus::PENDING, ...LeagueFixtureRecoveryWriter::REVISIT])
            ->where('fixtures.kick_off', '<', now('UTC')->subDay())
            ->where(fn ($q) => $q->whereNull('fixtures.updated_at')->orWhere('fixtures.updated_at', '<=', now('UTC')->subHours(2)))
            ->orderByDesc('fixtures.kick_off')
            ->get(['l.api_league_id', 'fixtures.api_fixture_id', 'fixtures.season', 'fixtures.kick_off']);
        $this->info("Overdue fixtures: {$pending->count()}");
        $groups = $pending->filter(fn ($f) => ! Cache::has($this->key($f)))
            ->groupBy(fn ($f) => $f->api_league_id.':'.$f->season);
        // All featured competitions run autumn to spring. Never backfill an old
        // archive just because the new table has not arrived yet.
        $current = now('Europe/Zagreb')->subMonthsNoOverflow(6)->year;
        $gaps = [];
        foreach ($ids as $id) {
            $key = $id.':'.$current;
            $report = isset($leagues[$id]) ? $coverage->inspect($leagues[$id], $current) : ['status' => 'unavailable'];
            $this->line("Coverage $key ".json_encode($report));
            if ($this->option('apply')) {
                Log::info('Featured league fixture coverage', ['league' => $id, 'season' => $current] + $report);
            }
            if ($report['status'] === 'gap') {
                $recent = Fixture::where('league_id', $leagues[$id]->id)->where('season', $current)
                    ->whereIn('status_short', FootballFixtureStatus::PENDING)
                    ->whereBetween('kick_off', [now('UTC')->subDay(), now('UTC')->subHours(2)])
                    ->pluck('api_fixture_id')->all();
                $this->line("Recent pending candidates $key ".json_encode($recent));
                $gaps[$key] = 'league-recovery:gap:'.$key.':'.hash('sha256', json_encode($report));
                if (! Cache::has($gaps[$key]) && ! $groups->has($key)) {
                    $groups->put($key, collect());
                }
            }
        }
        $groups = $groups->reject(fn ($group, $key) => Cache::has('league-recovery:failed:'.$key));
        $this->info('Eligible batches: '.$groups->count());
        if (! $this->option('apply')) {
            return self::SUCCESS;
        }

        $failed = false;
        // Rotate batches when the shared budget cannot cover every season.
        $groups = $groups->sortBy(fn ($group, $key) => Cache::get('league-recovery:last:'.$key, 0));
        foreach ($groups as $key => $group) {
            [$league,$season] = array_map('intval', explode(':', $key));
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
                    $result = isset($byId[$id]) ? $writer->recover($byId[$id]) : 'missing';
                    $counts[$result] = ($counts[$result] ?? 0) + 1;
                    if ($result === 'updated') {
                        Log::info('Recovered overdue fixture', compact('league', 'season', 'id') + [
                            'previous_kickoff' => $fixture->kick_off->toIso8601String(),
                            'status' => $byId[$id]['fixture']['status']['short'],
                        ]);
                    }
                    if ($result !== 'updated' || in_array(data_get($byId[$id] ?? [], 'fixture.status.short'), ['PST'], true)) {
                        // New misses get a daily retry. Older unresolved games get a weekly retry.
                        // Key by match and kickoff so new misses never wait for the rest of a season.
                        $days = $fixture->kick_off->lt(now('UTC')->subWeek()) ? 7 : 1;
                        Cache::put($this->key($fixture), true, now()->addDays($days)->subHour());
                        Log::warning('Unresolved overdue fixture', compact('league', 'season', 'id', 'result'));
                    }
                }
                if (isset($gaps[$key])) {
                    $local = $leagues[$league];
                    $unlabelled = DB::table('fixtures')->where('league_id', $local->id)->where('season', $season)
                        ->where('status_short', 'FT')->where(fn ($q) => $q->whereNull('round')->orWhere('round', ''))->pluck('api_fixture_id');
                    foreach ($unlabelled as $id) {
                        if (isset($byId[$id])) {
                            $outcome = 'round_'.$writer->fillRound($byId[$id], true);
                            $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;
                        }
                    }
                    try {
                        $counts += $coverage->reconcile($local, $season, $byId, $writer);
                        $after = $coverage->inspect($local, $season);
                        $this->line("Coverage after $key ".json_encode($after));
                        if ($after['status'] !== 'complete') {
                            throw new UnexpectedValueException('Coverage needs review');
                        }
                    } catch (UnexpectedValueException $e) {
                        $failed = true;
                        Cache::put($gaps[$key], true, now()->addDays(7)->subHour());
                        Log::warning('Fixture coverage held for review', compact('league', 'season') + ['reason' => $e->getMessage()]);
                        $this->warn("$league/$season coverage held for review.");
                    }
                }
                Log::info('League fixture recovery', compact('league', 'season', 'counts'));
                $this->line("$league/$season ".json_encode($counts));
                if (! empty($counts['updated']) || ! empty($counts['inserted']) || ! empty($counts['round_updated']) || ! empty($counts['pending_finals'])) {
                    app(LeagueStandingsSync::class)->refreshAfterRecovery($league, $season);
                }
            } catch (ApiFootballBlocked $e) {
                $this->warn('Recovery deferred by provider quota or circuit guard.');
                Log::warning('League fixture recovery deferred', compact('league', 'season'));

                return self::FAILURE;
            } catch (\Throwable $e) {
                $failed = true;
                Cache::put('league-recovery:failed:'.$key, true, now()->addHours(23));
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
