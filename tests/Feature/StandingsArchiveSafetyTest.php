<?php

namespace Tests\Feature;

use App\Contracts\ApiFootballQuotaStore;
use App\Livewire\LeaguePage;
use App\Livewire\LeagueTable;
use App\Livewire\TablePage;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedSchemaTestCase;

class StandingsArchiveSafetyTest extends IsolatedSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-11-30 15:00 UTC'));
        config(['app.key' => str_repeat('a', 32), 'api_football.max_attempts' => 1]);
        Http::preventStrayRequests();
        $quota = $this->mock(ApiFootballQuotaStore::class);
        $quota->shouldReceive('reserve')->with('standings', 'SyncStandings')->andReturn(['allowed' => true]);
        $quota->shouldReceive('record')->andReturnNull();

        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER, name TEXT, current_season INTEGER)');
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, league_id INTEGER, season INTEGER, kick_off TEXT, status_short TEXT, status_long TEXT)');
        DB::statement('CREATE TABLE player_stats (id INTEGER PRIMARY KEY, league_id INTEGER, goals INTEGER)');
        Schema::create('teams', function (Blueprint $table): void {
            $table->id();
            $table->integer('api_team_id')->unique();
            $table->string('name');
            $table->string('logo_url')->nullable();
            $table->string('slug')->nullable();
            $table->timestamps();
        });
        Schema::create('standings', function (Blueprint $table): void {
            $table->id();
            foreach (['league_id', 'team_id', 'season', 'rank', 'points', 'goal_diff'] as $field) {
                $table->integer($field)->default(0);
            }
            foreach (['', 'home_', 'away_'] as $prefix) {
                foreach (['played', 'win', 'draw', 'lose', 'goals_for', 'goals_against'] as $field) {
                    $table->integer($prefix.$field)->default(0);
                }
            }
            $table->string('form')->nullable();
            $table->string('description')->nullable();
            $table->timestamps();
            $table->unique(['league_id', 'team_id', 'season']);
        });
        DB::table('leagues')->insert([
            ['id' => 1, 'api_league_id' => 99999, 'name' => 'Legacy manual league', 'current_season' => 2025],
            ['id' => 2, 'api_league_id' => 140, 'name' => 'La Liga', 'current_season' => 2025],
        ]);
        DB::table('teams')->insert([
            ['id' => 1, 'api_team_id' => 100, 'name' => 'Shared Club', 'logo_url' => 'shared.png'],
            ['id' => 2, 'api_team_id' => 101, 'name' => 'Archive Club', 'logo_url' => null],
        ]);
        DB::table('standings')->insert([
            ['league_id' => 1, 'team_id' => 1, 'season' => 2024, 'rank' => 1, 'points' => 84],
            ['league_id' => 1, 'team_id' => 2, 'season' => 2025, 'rank' => 1, 'points' => 80],
            ['league_id' => 2, 'team_id' => 1, 'season' => 2026, 'rank' => 1, 'points' => 70],
        ]);
    }

    private function table(int $season, int $leagueId = 99999): array
    {
        $all = ['played' => 1, 'win' => 1, 'draw' => 0, 'lose' => 0, 'goals' => ['for' => 1, 'against' => 0]];
        $rows = [
            ['team' => ['id' => 100, 'name' => 'Another name', 'logo' => 'other.png'], 'rank' => 1, 'points' => 3, 'goalsDiff' => 1, 'all' => $all, 'home' => $all],
            ['team' => ['id' => 102, 'name' => 'New Club'], 'rank' => 2, 'points' => 0, 'goalsDiff' => -1, 'all' => [
                'played' => 1, 'win' => 0, 'draw' => 0, 'lose' => 1, 'goals' => ['for' => 0, 'against' => 1],
            ]],
        ];

        return ['response' => [['league' => ['id' => $leagueId, 'season' => $season, 'standings' => [$rows]]]]];
    }

    private function checksum(?int $exceptSeason = null): string
    {
        $query = DB::table('standings');
        if ($exceptSeason !== null) {
            $query->where(fn ($query) => $query->where('league_id', '!=', 1)->orWhere('season', '!=', $exceptSeason));
        }

        return hash('sha256', $query->orderBy('id')->get()->toJson(JSON_THROW_ON_ERROR));
    }

    public static function availableSeasons(): array
    {
        return ['archive first' => [2025, [2025]], 'current fallback' => [2026, [2025, 2024, 2026]]];
    }

    #[DataProvider('availableSeasons')]
    public function test_refresh_and_identical_replay_preserve_all_other_seasons_and_competitions(int $season, array $attempts): void
    {
        DB::table('standings')->insert(['league_id' => 1, 'team_id' => 1, 'season' => 2026, 'rank' => 8, 'points' => 1]);
        $archive = $this->checksum($season);
        $team = DB::table('teams')->find(1);
        Http::fake(fn (Request $request) => Http::response((int) $request['season'] === $season ? $this->table($season) : ['response' => []]));

        $this->artisan('sync:standings --league=99999')->assertSuccessful();
        $this->assertSame($archive, $this->checksum($season));
        $this->assertEquals($team, DB::table('teams')->find(1));
        $this->assertDatabaseHas('standings', ['league_id' => 1, 'season' => $season, 'team_id' => 1, 'points' => 3, 'home_win' => 1]);
        $this->assertDatabaseHas('teams', ['api_team_id' => 102, 'name' => 'New Club']);
        $after = $this->checksum();

        $this->travel(1)->day();
        $this->artisan('sync:standings --league=99999')->assertSuccessful();
        $this->assertSame($after, $this->checksum());
        $this->assertSame([...$attempts, ...$attempts], Http::recorded()->map(fn (array $pair) => (int) $pair[0]['season'])->all());
    }

    public function test_wrong_competition_wrong_season_and_empty_responses_preserve_the_table(): void
    {
        $before = $this->checksum();
        Http::fakeSequence()->push($this->table(2025, 140))->push($this->table(2026))->whenEmpty(Http::response(['response' => []]));
        $this->artisan('sync:standings --league=99999')->assertFailed();
        $this->assertSame($before, $this->checksum());
        $this->artisan('sync:standings --league=99999')->assertFailed();
        $this->assertSame($before, $this->checksum());
        $this->artisan('sync:standings --league=99999')->expectsOutput('No standings found for Legacy manual league')->assertSuccessful();
        $this->assertSame($before, $this->checksum());
        Http::assertSentCount(5);
    }

    public function test_a_late_database_failure_rolls_back_the_target_season_and_new_team(): void
    {
        $before = $this->checksum();
        DB::statement("CREATE TRIGGER fail_late BEFORE INSERT ON standings WHEN NEW.team_id = 3 BEGIN SELECT RAISE(ABORT, 'late standings failure'); END");
        Http::fake(fn () => Http::response($this->table(2025)));
        try {
            $this->artisan('sync:standings --league=99999')->run();
            $this->fail('Expected the second row to fail during the import.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('late standings failure', $exception->getMessage());
        }

        $this->assertSame($before, $this->checksum());
        $this->assertDatabaseMissing('teams', ['api_team_id' => 102]);
        Http::assertSentCount(1);
    }

    public function test_generic_readers_show_one_stored_season_and_bypass_the_old_cache(): void
    {
        DB::table('leagues')->where('id', 1)->update(['api_league_id' => 135, 'name' => 'Serie A']);
        Cache::put('standings:1', [['team_name' => 'Mixed cache']]);
        DB::table('standings')->insert(['league_id' => 1, 'team_id' => 1, 'season' => 2026, 'rank' => 1, 'points' => 29, 'home_win' => 5]);
        Livewire::test(LeaguePage::class, ['slug' => 'serie-a'])->call('setView', 'standings')
            ->assertSee('Tablica 2026/27')->assertSee('Shared Club')->assertDontSee('Archive Club')->assertDontSee('Mixed cache');
        Livewire::flushState();
        $this->get('/liga/serie-a?sezona=2025')->assertOk()
            ->assertSee('Tablica 2025/26')->assertSee('Archive Club')->assertDontSee('Shared Club')
            ->assertSee('href="'.url('/liga/serie-a?sezona=2025').'"', false)
            ->assertDontSee('aria-label="Pregled lige"', false);
        Livewire::flushState();
        $this->get('/liga/serie-a')->assertOk()->assertSee('Shared Club')->assertDontSee('Archive Club');
        Livewire::test(LeagueTable::class, ['slug' => 'serie-a'])
            ->assertSee('2026/27')->assertSet('standings.0.points', 29)->assertDontSee('Archive Club');
        Livewire::test(TablePage::class, ['leagueSlug' => 'serie-a'])->call('switchTab', 'home')
            ->assertSee('2026/27')->assertSet('standings.0.home_points', 15)->assertDontSee('Archive Club');
        Http::assertNothingSent();
    }
}
