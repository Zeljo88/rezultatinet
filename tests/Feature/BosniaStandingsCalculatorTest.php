<?php

namespace Tests\Feature;

use App\Models\League;
use App\Services\BosniaStandingsCalculator;
use App\Services\LeagueStandingsSync;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use UnexpectedValueException;

final class BosniaStandingsCalculatorTest extends TestCase
{
    use DatabaseTransactions;

    private array $official;

    private array $teams = [];

    private array $leagues = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 12, 5)->startOfDay());
        Http::preventStrayRequests();
        Http::fake();
        // MariaDB CI has the full production schema. Local SQLite starts empty.
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER, name TEXT)');
            DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, api_team_id INTEGER, name TEXT)');
            DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, api_fixture_id INTEGER, league_id INTEGER, season INTEGER, round TEXT, kick_off TEXT, home_team_id INTEGER, away_team_id INTEGER, status_short TEXT)');
            DB::statement('CREATE TABLE fixture_scores (fixture_id INTEGER, goals_home INTEGER, goals_away INTEGER, home_fulltime INTEGER, away_fulltime INTEGER)');
            $stats = [];
            foreach (['', 'home_', 'away_'] as $prefix) {
                foreach (['played', 'win', 'draw', 'lose', 'goals_for', 'goals_against'] as $field) {
                    $stats[] = $prefix.$field.' INTEGER';
                }
            }
            DB::statement('CREATE TABLE standings (id INTEGER PRIMARY KEY, league_id INTEGER, team_id INTEGER, season INTEGER, rank INTEGER, form TEXT, description TEXT, points INTEGER, goal_diff INTEGER, created_at TEXT, updated_at TEXT, '.implode(', ', $stats).')');
        }

        $this->official = json_decode(file_get_contents(resource_path('data/bosnia-standings-2026.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($this->official as $league => $clubs) {
            $this->leagues[$league] = DB::table('leagues')->insertGetId(['api_league_id' => $league, 'name' => "League $league"]);
            foreach ($clubs as $club) {
                $api = $club['api_team_id'];
                $this->teams[$api] = DB::table('teams')->insertGetId(['api_team_id' => $api, 'name' => "Team $api"]);
            }
            DB::table('standings')->insert(['league_id' => $this->leagues[$league], 'season' => 2025, 'rank' => 1, 'team_id' => $this->teams[$api], 'points' => 61]);
        }
        foreach (array_slice(file(base_path('tests/Fixtures/bosnia-results-2026.csv')), 1) as $line) {
            [$league, $api, $round, $date, $home, $away, $status, $hg, $ag] = explode(',', trim($line));
            $fixture = DB::table('fixtures')->insertGetId(['api_fixture_id' => $api, 'league_id' => $this->leagues[$league], 'season' => 2026,
                'round' => $round, 'kick_off' => $date, 'home_team_id' => $this->teams[$home], 'away_team_id' => $this->teams[$away], 'status_short' => $status]);
            DB::table('fixture_scores')->insert(['fixture_id' => $fixture, 'goals_home' => $hg, 'goals_away' => $ag, 'home_fulltime' => $hg, 'away_fulltime' => $ag]);
        }
    }

    private function checksum(?int $season = null): string
    {
        return hash('sha256', DB::table('standings')->when($season, fn ($q) => $q->where('season', $season))->orderBy('id')->get()->toJson());
    }

    public function test_winter_replay_preserves_both_archives_and_reproduces_every_official_row(): void
    {
        $archive = $this->checksum(2025);
        foreach ($this->official as $league => $clubs) {
            $this->artisan("sync:standings --league=$league")->assertSuccessful();
            $rows = DB::table('standings')->where('league_id', $this->leagues[$league])->where('season', 2026)->orderBy('rank')->get();
            $this->assertCount(count($clubs), $rows);
            foreach ($clubs as $index => $club) {
                $row = $rows[$index];
                $this->assertSame($this->teams[$club['api_team_id']], $row->team_id);
                unset($club['api_team_id']);
                foreach ($club as $field => $value) {
                    $this->assertSame($value, $row->$field);
                }
                foreach (['played', 'win', 'draw', 'lose', 'goals_for', 'goals_against'] as $field) {
                    $this->assertSame($row->$field, $row->{'home_'.$field} + $row->{'away_'.$field});
                }
                $this->assertNull($row->description);
                $this->assertMatchesRegularExpression('/^[WDL]{5}$/', $row->form);
            }
        }
        $this->assertDatabaseHas('standings', ['team_id' => $this->teams[4278], 'points' => 12, 'rank' => 13, 'form' => 'LDDLL']);
        $this->assertDatabaseHas('standings', ['team_id' => $this->teams[3356], 'home_win' => 5, 'home_goals_against' => 5, 'away_goals_for' => 9]);
        $before = $this->checksum();
        $this->travelTo(now()->setDate(2027, 2, 10));
        foreach ([316, 317] as $league) {
            $this->artisan("sync:standings --league=$league")->assertSuccessful();
        }
        $this->assertSame($before, $this->checksum());
        $this->assertSame($archive, $this->checksum(2025));
        Http::assertNothingSent();
    }

    public function test_later_final_requires_complete_round_then_refreshes_adjusted_points_and_caches(): void
    {
        $this->artisan('sync:standings --league=316')->assertSuccessful();
        $before = $this->checksum();
        $archive = $this->checksum(2025);
        $this->travelTo(now()->setDate(2027, 3, 6));
        $league = $this->leagues[316];
        // Simulate the second leg by reversing round one. Only Posušje–Bratstvo has finished.
        $games = DB::table('fixtures')->where('round', 'FBiH - 1')->orderBy('kick_off')->get();
        foreach ($games as $index => $game) {
            $fixture = DB::table('fixtures')->insertGetId(['league_id' => $league, 'season' => 2026, 'api_fixture_id' => 9000000 + $index,
                'home_team_id' => $game->away_team_id, 'away_team_id' => $game->home_team_id, 'round' => 'FBiH - 16',
                'kick_off' => $index ? '2027-03-07 13:00:00' : '2027-03-05 13:00:00', 'status_short' => $index ? 'NS' : 'FT']);
            if (! $index) {
                DB::table('fixture_scores')->insert(['fixture_id' => $fixture, 'goals_home' => 0, 'goals_away' => 1]);
                $this->artisan('sync:standings --league=316')->assertFailed();
                $this->assertSame($before, $this->checksum());
            }
        }
        $keys = ["standings:league-page:v2:$league", "standings:league-table:$league", "standings:table-page:$league"];
        foreach ($keys as $key) {
            Cache::put($key, 'old');
        }
        app(LeagueStandingsSync::class)->refreshAfterRecovery(316, 2026);
        foreach ($keys as $key) {
            $this->assertFalse(Cache::has($key));
        }
        $this->assertDatabaseHas('standings', ['team_id' => $this->teams[4278], 'played' => 16, 'points' => 15, 'win' => 4, 'form' => 'WLDDL']);
        $rows = DB::table('standings')->where('season', 2026)->orderBy('rank')->get();
        $this->assertSame(range(1, 16), $rows->pluck('rank')->all());
        $this->assertSame(['Privremeni poredak'], $rows->pluck('description')->unique()->values()->all());
        $this->assertSame($rows->pluck('points')->sortDesc()->values()->all(), $rows->pluck('points')->all());
        $this->assertSame($archive, $this->checksum(2025));
        Http::assertNothingSent();
    }

    public function test_corrupt_scores_missing_results_and_lost_awards_leave_existing_rows_untouched(): void
    {
        $this->artisan('sync:standings --league=317')->assertSuccessful();
        $before = $this->checksum();
        $award = DB::table('fixtures')->where('api_fixture_id', 1609912);
        foreach (['FT', 'NS', 'WO'] as $status) {
            $award->update(['status_short' => $status]);
            $this->artisan('sync:standings --league=317')->assertFailed();
            $this->assertSame($before, $this->checksum());
        }
        $award->update(['status_short' => 'AWD']);
        DB::table('fixture_scores')->where('fixture_id', $award->value('id'))->update(['goals_home' => null]);
        $this->artisan('sync:standings --league=317')->assertFailed();
        $this->assertSame($before, $this->checksum());
        Http::assertNothingSent();
    }

    public function test_arbitrary_points_deductions_cannot_be_inferred_from_a_mismatched_table(): void
    {
        $official = $this->official[316];
        $official[15]['points']--;
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Federation mismatch');
        app(BosniaStandingsCalculator::class)->calculate(League::findOrFail($this->leagues[316]), 2026, $official);
    }
}
