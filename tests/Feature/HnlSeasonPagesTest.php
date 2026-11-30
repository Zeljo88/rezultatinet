<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\IsolatedSchemaTestCase;

class HnlSeasonPagesTest extends IsolatedSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutExceptionHandling();
        $this->travelTo(Carbon::parse('2026-11-30 13:00 UTC'));
        config(['app.key' => str_repeat('a', 32)]);
        Http::preventStrayRequests();
        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER, name TEXT, current_season INTEGER)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, name TEXT, slug TEXT)');
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, league_id INTEGER, home_team_id INTEGER, away_team_id INTEGER, kick_off TEXT, status_short TEXT, season INTEGER)');
        DB::statement('CREATE TABLE fixture_scores (id INTEGER PRIMARY KEY, fixture_id INTEGER)');
        DB::statement('CREATE TABLE player_stats (id INTEGER PRIMARY KEY, league_id INTEGER, season TEXT, goals INTEGER, assists INTEGER)');
        DB::table('leagues')->insert(['id' => 835, 'api_league_id' => 210, 'name' => 'HNL', 'current_season' => 2025]);
        DB::table('teams')->insert([['id' => 1, 'name' => 'Rijeka', 'slug' => 'rijeka'], ['id' => 2, 'name' => 'Dinamo', 'slug' => 'dinamo']]);
        DB::table('player_stats')->insert(['league_id' => 835, 'season' => '2025', 'goals' => 99]);
    }

    private function fixture(int $season, string $date, string $status): int
    {
        return DB::table('fixtures')->insertGetId(['league_id' => 835, 'home_team_id' => 1, 'away_team_id' => 2,
            'season' => $season, 'kick_off' => $date, 'status_short' => $status]);
    }

    public function test_current_schedule_and_scorers_follow_the_hub_season(): void
    {
        $this->fixture(2025, '2026-05-01 12:00:00', 'FT');
        $this->fixture(2026, '2026-11-29 17:00:00', 'FT');
        $next = $this->fixture(2026, '2026-12-03 17:00:00', 'NS');
        $this->fixture(2027, '2027-08-01 12:00:00', 'NS');

        $this->get('/liga/hnl/raspored')->assertOk()->assertSee('Raspored 2026/27')
            ->assertSee('03.12.2026')->assertSee('18:00')->assertSee('29.11.2026')
            ->assertSee('href="/utakmica/'.$next.'"', false)->assertDontSee('01.05.2026')->assertDontSee('01.08.2027');
        DB::table('fixtures')->where('id', $next)->update(['kick_off' => '2026-12-04 18:00:00']);
        $this->get('/liga/hnl/raspored')->assertOk()->assertSee('04.12.2026')->assertSee('19:00')
            ->assertSee('href="/utakmica/'.$next.'"', false);
        $this->get('/liga/hnl/strijelci')->assertOk()->assertSee('Strijelci 2026/27')
            ->assertSee('Još nemamo potvrđene podatke')->assertSee('https://hnl.hr/statistika/strijelci/');
        Http::assertNothingSent();
    }

    public function test_unstarted_season_suppresses_archived_and_future_records(): void
    {
        $this->fixture(2025, '2026-05-01 12:00:00', 'FT');
        $this->fixture(2026, '2026-12-03 17:00:00', 'NS');
        $this->get('/liga/hnl/raspored')->assertOk()->assertSee('Aktuelna sezona')
            ->assertDontSee('03.12.2026')->assertDontSee('01.05.2026');
        $this->get('/liga/hnl/strijelci')->assertOk()->assertSee('Još nemamo potvrđene podatke')
            ->assertDontSee('2025/26');
        Http::assertNothingSent();
    }
}
