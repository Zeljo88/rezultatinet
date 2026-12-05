<?php

namespace Tests\Feature;

use App\Contracts\ApiFootballQuotaStore;
use App\Models\Fixture;
use App\Services\LeagueFixtureRecoveryWriter;
use App\Services\StaleFixturePolicy;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\IsolatedSchemaTestCase;

class LeagueFixtureRecoveryWriterTest extends IsolatedSchemaTestCase
{
    private LeagueFixtureRecoveryWriter $writer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 12, 5)->startOfDay());
        $this->writer = new LeagueFixtureRecoveryWriter();
        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER UNIQUE)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, api_team_id INTEGER UNIQUE, name TEXT, slug TEXT UNIQUE, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, api_fixture_id INTEGER UNIQUE, league_id INTEGER, season INTEGER, round TEXT, home_team_id INTEGER, away_team_id INTEGER, kick_off TEXT, status_short TEXT, status_long TEXT, elapsed_minute INTEGER, elapsed_extra INTEGER, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE fixture_scores (id INTEGER PRIMARY KEY, fixture_id INTEGER UNIQUE, updated_at TEXT, '.implode(' INTEGER, ', StaleFixturePolicy::SCORE_FIELDS).' INTEGER)');
        DB::table('leagues')->insert(['id' => 1, 'api_league_id' => 317]);
        DB::table('teams')->insert([
            ['id' => 1, 'api_team_id' => 101, 'name' => 'Leotar', 'slug' => 'leotar'],
            ['id' => 2, 'api_team_id' => 102, 'name' => 'Omarska', 'slug' => 'omarska'],
        ]);
    }

    private function row(string $status = 'FT', string $date = '2026-11-21 12:00:00'): array
    {
        $time = \Carbon\CarbonImmutable::parse($date, 'UTC');
        $empty = ['home' => null, 'away' => null];
        $goals = $status === 'FT' ? ['home' => 2, 'away' => 0] : $empty;

        return [
            'league' => ['id' => 317, 'season' => 2026, 'round' => 'RS - 17'],
            'fixture' => ['id' => 123, 'date' => $time->toIso8601String(), 'timestamp' => $time->timestamp,
                'status' => ['short' => $status, 'long' => $status, 'elapsed' => $status === 'FT' ? 90 : null]],
            'teams' => ['home' => ['id' => 101, 'name' => 'Alternative spelling'], 'away' => ['id' => 102, 'name' => 'Omarska']],
            'goals' => $goals,
            'score' => ['halftime' => $status === 'FT' ? ['home' => 1, 'away' => 0] : $empty,
                'fulltime' => $goals, 'extratime' => $empty, 'penalty' => $empty],
        ];
    }

    private function pending(string $status = 'NS', int $apiId = 123): void
    {
        DB::table('fixtures')->insert(['id' => 17, 'api_fixture_id' => $apiId, 'league_id' => 1, 'season' => 2026,
            'round' => 'RS - 17', 'home_team_id' => 1, 'away_team_id' => 2, 'kick_off' => '2026-11-21 12:00:00',
            'status_short' => $status]);
        DB::table('fixture_scores')->insert(['id' => 19, 'fixture_id' => 17]);
    }

    public function test_daily_command_recovers_the_pending_match_without_bootstrapping_unrelated_games(): void
    {
        DB::statement('CREATE TABLE standings (league_id INTEGER, season INTEGER)');
        $this->pending();
        $other = $this->row('FT', '2026-11-14 12:00:00');
        $other['fixture']['id'] = 999;
        $other['league']['round'] = 'RS - 16';
        $quota = $this->mock(ApiFootballQuotaStore::class);
        $quota->expects('reserve')->once()->with('fixture_repair', 'LeagueFixtureRecovery')->andReturn(['allowed' => true]);
        $quota->allows('record');
        Http::preventStrayRequests();
        Http::fake(['*/fixtures*' => Http::response([
            'errors' => [], 'paging' => ['current' => 1, 'total' => 1], 'results' => 2,
            'response' => [$this->row(), $other],
        ])]);

        $this->artisan('fixtures:recover-overdue --apply')->assertSuccessful();
        $this->artisan('fixtures:recover-overdue --apply')->assertSuccessful();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => (int) $request['league'] === 317 && (int) $request['season'] === 2026);
        $this->assertDatabaseHas('fixtures', ['id' => 17, 'api_fixture_id' => 123, 'status_short' => 'FT']);
        $this->assertDatabaseHas('fixture_scores', ['fixture_id' => 17, 'home_halftime' => 1, 'home_fulltime' => 2, 'away_fulltime' => 0]);
        $this->assertDatabaseMissing('fixtures', ['api_fixture_id' => 999]);
    }

    public function test_dry_run_then_final_preserves_ids_half_time_zero_scores_and_replay(): void
    {
        $this->pending('TBD');
        Cache::put('recent_results:1', 'old');
        $row = $this->row();
        $this->assertSame('updated', $this->writer->write($row, false, false));
        $this->assertDatabaseHas('fixtures', ['id' => 17, 'status_short' => 'TBD']);
        $this->assertSame('old', Cache::get('recent_results:1'));
        $this->assertSame('updated', $this->writer->write($row, false, true));
        $this->assertNull(Cache::get('recent_results:1'));
        $this->assertDatabaseHas('fixtures', ['id' => 17, 'api_fixture_id' => 123, 'status_short' => 'FT']);
        $this->assertDatabaseHas('fixture_scores', ['id' => 19, 'fixture_id' => 17, 'home_halftime' => 1,
            'away_halftime' => 0, 'home_fulltime' => 2, 'away_fulltime' => 0, 'goals_home' => 2, 'goals_away' => 0]);
        $before = Fixture::with('score')->sole()->toArray();
        $this->travel(1)->day();
        $this->assertSame('unchanged', $this->writer->write($row, false, true));
        $this->assertSame($before, Fixture::with('score')->sole()->toArray());
        $row['score']['fulltime']['home'] = $row['goals']['home'] = 3;
        $this->assertSame('conflict', $this->writer->write($row, false, true));
        $this->assertSame($before, Fixture::with('score')->sole()->toArray());
    }

    public function test_bootstrap_only_creates_missing_rows_and_keeps_unknown_half_time_null(): void
    {
        $row = $this->row();
        $row['teams']['away'] = ['id' => 103, 'name' => 'New club'];
        $row['score']['halftime'] = ['home' => null, 'away' => null];
        $this->assertSame('skipped', $this->writer->write($row, false, true));
        $this->assertSame('inserted', $this->writer->write($row, true, false));
        $this->assertDatabaseCount('teams', 2);
        $this->assertDatabaseCount('fixtures', 0);
        $this->assertSame('inserted', $this->writer->write($row, true, true));
        $this->assertDatabaseHas('teams', ['api_team_id' => 101, 'name' => 'Leotar', 'slug' => 'leotar']);
        $this->assertDatabaseHas('teams', ['api_team_id' => 103, 'slug' => 'new-club-103']);
        $this->assertDatabaseHas('fixture_scores', ['home_halftime' => null, 'away_halftime' => null]);
        $future = $this->row('NS', '2027-03-01 14:00');
        $future['fixture']['id'] = 124;
        $this->assertSame('inserted', $this->writer->write($future, true, true));
        $this->assertSame('unchanged', $this->writer->write($future, true, true));
        $missing = $this->row('PST', '2027-03-01');
        $missing['fixture']['id'] = 125;
        $this->assertSame('skipped', $this->writer->write($missing, true, true));
    }

    public function test_rechecks_progress_and_overdue_boundary_at_write_time(): void
    {
        $this->pending();
        $this->assertSame('updated', $this->writer->write($this->row(), false, false));
        DB::table('fixtures')->update(['status_short' => '2H']);
        $this->assertSame('skipped', $this->writer->write($this->row(), false, true));
        DB::table('fixtures')->update(['status_short' => 'NS', 'kick_off' => now()->subDay()]);
        $this->assertSame('skipped', $this->writer->write($this->row(), false, true));
        DB::table('fixtures')->update(['kick_off' => '2026-11-21 12:00:00']);
        DB::table('fixture_scores')->update(['goals_home' => 0]);
        $this->assertSame('conflict', $this->writer->write($this->row(), false, true));
        $this->assertDatabaseHas('fixtures', ['status_short' => 'NS']);
    }

    public function test_refuses_inconsistent_scores_or_identities_and_allows_explicit_postponement(): void
    {
        $this->pending();
        foreach (['teams.home.id' => 103, 'league.season' => 2025, 'league.round' => 'RS - 18',
            'fixture.id' => 999, 'fixture.timestamp' => 1, 'score.halftime.home' => 3,
            'score.fulltime.home' => null, 'goals.home' => 4, 'fixture.status.short' => 'AWD'] as $key => $value) {
            $row = $this->row();
            data_set($row, $key, $value);
            $this->assertSame('conflict', $this->writer->write($row, true, true), $key);
        }
        $this->assertSame('updated', $this->writer->write($this->row('PST'), false, true));
        $this->assertDatabaseHas('fixtures', ['status_short' => 'PST']);
        $this->assertSame('skipped', $this->writer->write($this->row(), true, true));
    }

    public function test_date_moves_require_a_verified_alias_and_keep_the_original_id(): void
    {
        $this->pending();
        $row = $this->row('NS', '2027-03-01 13:00');
        DB::table('fixtures')->update(['kick_off' => '2026-11-20 12:00:00']);
        $this->assertSame('conflict', $this->writer->write($row, false, true));
        DB::table('fixtures')->update(['api_fixture_id' => 1609968, 'kick_off' => '2026-11-21 12:00:00']);
        $row['fixture']['id'] = 1609968;
        $this->assertSame('updated', $this->writer->write($row, false, true));
        $this->assertDatabaseHas('fixtures', ['id' => 17, 'kick_off' => '2027-03-01 13:00:00', 'status_short' => 'NS']);
    }

    public function test_reviewed_award_requires_the_exact_id_and_score_and_does_not_invent_played_periods(): void
    {
        $this->pending();
        $row = $this->row('AWD');
        $row['goals'] = ['home' => 3, 'away' => 0];
        $writer = new LeagueFixtureRecoveryWriter([123 => [3, 0]]);
        $this->assertSame('conflict', $this->writer->write($row, true, true));
        $this->assertSame('conflict', $writer->write($row, false, true));
        $this->assertSame('updated', $writer->write($row, true, true));
        $this->assertDatabaseHas('fixtures', ['status_short' => 'AWD', 'elapsed_minute' => null]);
        $this->assertDatabaseHas('fixture_scores', ['goals_home' => 3, 'away_fulltime' => 0, 'home_halftime' => null]);
        $this->assertSame('unchanged', $writer->write($row, true, true));
    }

    public function test_unexpected_score_failure_rolls_back_new_team_and_fixture(): void
    {
        DB::statement("CREATE TRIGGER reject_score BEFORE INSERT ON fixture_scores BEGIN SELECT RAISE(ABORT, 'failure'); END");
        $row = $this->row();
        $row['teams']['home'] = ['id' => 900, 'name' => 'Another club'];
        try {
            $this->writer->write($row, true, true);
            $this->fail('The database failure must reach the caller.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('failure', $e->getMessage());
        }
        $this->assertDatabaseCount('teams', 2);
        $this->assertDatabaseCount('fixtures', 0);
    }
}
