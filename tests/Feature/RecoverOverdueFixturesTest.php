<?php

namespace Tests\Feature;

use App\Contracts\ApiFootballQuotaStore;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\IsolatedSchemaTestCase;

class RecoverOverdueFixturesTest extends IsolatedSchemaTestCase
{
    private $quota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 12, 5)->setTime(8, 0));
        config(['api_football.enabled_sports' => ['football'], 'api_football.max_attempts' => 2]);
        Http::preventStrayRequests();
        $this->quota = $this->mock(ApiFootballQuotaStore::class);
        $this->quota->allows('record');
        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER)');
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, league_id INTEGER, api_fixture_id INTEGER, season INTEGER, kick_off TEXT, status_short TEXT, updated_at TEXT, round TEXT, home_team_id INTEGER, away_team_id INTEGER)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, api_team_id INTEGER)');
        DB::statement('CREATE TABLE standings (league_id INTEGER, team_id INTEGER, season INTEGER)');
        DB::statement('CREATE TABLE fixture_scores (fixture_id INTEGER, goals_home INTEGER, goals_away INTEGER)');
        DB::table('leagues')->insert([['id' => 1, 'api_league_id' => 317], ['id' => 2, 'api_league_id' => 99999]]);
        foreach (['NS', 'TBD', 'PST', 'FT', 'NS', 'NS'] as $i => $status) {
            DB::table('fixtures')->insert(['league_id' => $i === 4 ? 2 : 1, 'api_fixture_id' => $i + 1,
                'season' => 2026, 'kick_off' => $i === 5 ? now()->subDay() : now()->subDays(10), 'status_short' => $status]);
        }
    }

    private function envelope(): array
    {
        return ['errors' => [], 'paging' => ['current' => 1, 'total' => 1], 'results' => 1,
            'response' => [['fixture' => ['id' => 99], 'league' => ['id' => 317, 'season' => 2026]]]];
    }

    public function test_only_due_featured_matches_are_batched_and_unresolved_games_back_off(): void
    {
        $this->artisan('fixtures:recover-overdue')->expectsOutput('Overdue fixtures: 3')->assertSuccessful();
        Http::assertNothingSent();
        $this->quota->expects('reserve')->twice()->with('fixture_repair', 'LeagueFixtureRecovery')->andReturn(['allowed' => true]);
        Http::fake(['*/fixtures*' => Http::response($this->envelope())]);
        $this->artisan('fixtures:recover-overdue --apply')->expectsOutput('317/2026 {"missing":3}')->assertSuccessful();
        $this->artisan('fixtures:recover-overdue --apply')->assertSuccessful();
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => $r['league'] == 317 && $r['season'] == 2026);
        DB::table('fixtures')->where('api_fixture_id', 5)->update(['league_id' => 1]);
        $this->artisan('fixtures:recover-overdue --apply')->expectsOutput('317/2026 {"missing":1}')->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertSame(6, DB::table('fixtures')->count());
    }

    public function test_quota_denial_stops_before_http(): void
    {
        $this->quota->expects('reserve')->once()->andReturn(['allowed' => false, 'reason' => 'recovery_daily_limit']);
        $this->artisan('fixtures:recover-overdue --apply')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_rotation_prefers_an_unserved_batch_and_stops_when_the_shared_cap_is_reached(): void
    {
        DB::table('leagues')->where('id', 2)->update(['api_league_id' => 316]);
        Cache::put('league-recovery:last:317:2026', now()->timestamp);
        $this->quota->expects('reserve')->twice()->andReturn(['allowed' => true], ['allowed' => false, 'reason' => 'recovery_daily_limit']);
        $response = $this->envelope();
        $response['response'][0]['league']['id'] = 316;
        Http::fake(['*' => Http::response($response)]);
        $this->artisan('fixtures:recover-overdue --apply')->assertFailed();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => (int) $request['league'] === 316);
    }

    public function test_transport_failure_does_not_retry_or_modify_matches(): void
    {
        $this->quota->expects('reserve')->once()->andReturn(['allowed' => true]);
        Http::fake(['*' => Http::response([], 503)]);
        $this->artisan('fixtures:recover-overdue --apply')->assertFailed();
        $this->artisan('fixtures:recover-overdue --apply')->expectsOutput('Eligible batches: 0')->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertSame('NS', DB::table('fixtures')->value('status_short'));
    }

    public function test_ambiguous_and_partial_batches_fail_closed(): void
    {
        $this->quota->expects('reserve')->times(3)->andReturn(['allowed' => true]);
        $partial = $wrong = $duplicate = $this->envelope();
        $partial['paging']['total'] = 2;
        $wrong['response'][0]['league']['id'] = 316;
        $duplicate['response'][] = $duplicate['response'][0];
        $duplicate['results'] = 2;
        Http::fake(['*' => Http::sequence()->push($partial)->push($wrong)->push($duplicate)]);
        foreach (range(1, 3) as $_) {
            $this->artisan('fixtures:recover-overdue --apply')->assertFailed();
            $this->travel(1)->day();
        }
        $this->assertSame(6, DB::table('fixtures')->count());
    }
}
