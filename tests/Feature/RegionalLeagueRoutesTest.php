<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedSchemaTestCase;

class RegionalLeagueRoutesTest extends IsolatedSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-11-30 14:30 UTC'));
        config(['app.key' => str_repeat('a', 32)]);
        Http::preventStrayRequests();

        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER, name TEXT, country TEXT, current_season INTEGER)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, name TEXT, slug TEXT)');
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, api_fixture_id INTEGER, league_id INTEGER, season INTEGER, kick_off TEXT, round TEXT, status_short TEXT, status_long TEXT, home_team_id INTEGER, away_team_id INTEGER)');
        DB::statement('CREATE TABLE fixture_scores (id INTEGER PRIMARY KEY, fixture_id INTEGER, goals_home INTEGER, goals_away INTEGER, home_fulltime INTEGER, away_fulltime INTEGER)');
        DB::statement('CREATE TABLE fixture_events (id INTEGER PRIMARY KEY, fixture_id INTEGER)');
        DB::statement('CREATE TABLE fixture_lineups (id INTEGER PRIMARY KEY, fixture_id INTEGER, team_side TEXT)');
        DB::statement('CREATE TABLE fixture_polls (id INTEGER PRIMARY KEY, fixture_id INTEGER, vote TEXT, voter_ip TEXT)');
        DB::statement('CREATE TABLE standings (id INTEGER PRIMARY KEY, league_id INTEGER, season INTEGER, team_id INTEGER, rank INTEGER)');
        DB::statement('CREATE TABLE player_stats (id INTEGER PRIMARY KEY, league_id INTEGER, season TEXT, goals INTEGER, assists INTEGER)');
    }

    public static function cases(): array
    {
        return [
            'Kosovo' => ['superliga-kosova', 664, 'Kosovo', 'Superliga Kosova', 351, 'Czech-Republic', 'Gjilani', 'Drita', 'Tempo Praha', 'Karlovy Vary'],
            'North Macedonia' => ['prva-liga-makedonije', 371, 'Macedonia', 'Prva liga Sjeverne Makedonije', 183, 'Scotland', 'Bregalnica Štip', 'Sileks', 'Montrose', 'Alloa Athletic'],
            'Montenegro' => ['prva-liga-crne-gore', 355, 'Montenegro', 'Prva liga Crne Gore', 394, 'Moldova', 'Arsenal Tivat', 'Petrovac', 'Petrocub', 'Politehnica UTM'],
            'Slovenia' => ['snl', 373, 'Slovenia', 'Prva liga Slovenije (1. SNL)', 172, 'Bulgaria', 'Koper', 'Celje', 'Arda Kardzhali', 'CSKA 1948'],
        ];
    }

    #[DataProvider('cases')]
    public function test_competition_routes_use_the_correct_country_and_current_season(
        string $slug, int $api, string $country, string $title, int $oldApi, string $oldCountry,
        string $home, string $away, string $wrongHome, string $wrongAway,
    ): void {
        DB::table('leagues')->insert([
            ['id' => 1, 'api_league_id' => $api, 'name' => 'First League', 'country' => $country, 'current_season' => 2025],
            ['id' => 2, 'api_league_id' => $oldApi, 'name' => 'Wrong league', 'country' => $oldCountry, 'current_season' => 2025],
        ]);
        foreach ([$home, $away, $wrongHome, $wrongAway, 'Arhivski domaćin', 'Arhivski gost'] as $index => $name) {
            DB::table('teams')->insert(['id' => $index + 1, 'name' => $name, 'slug' => 'klub-'.($index + 1)]);
        }
        $this->fixture(91, 1, 2026, '2026-11-29 14:00:00', 'FT', 1, 2);
        $this->fixture(92, 2, 2026, '2026-11-29 16:00:00', 'FT', 3, 4);
        $this->fixture(93, 1, 2025, '2026-11-29 12:00:00', 'FT', 5, 6);
        $this->fixture(94, 1, 2026, '2026-12-01 12:00:00', 'TBD', 2, 1);
        DB::table('fixture_scores')->insert(['fixture_id' => 91, 'home_fulltime' => 2, 'away_fulltime' => 0]);
        DB::table('standings')->insert(['league_id' => 2, 'season' => 2026, 'team_id' => 3, 'rank' => 1]);
        DB::table('player_stats')->insert([
            ['league_id' => 2, 'season' => '2026', 'goals' => 99],
            ['league_id' => 1, 'season' => '2025', 'goals' => 98],
        ]);

        $hub = '/liga/'.$slug;
        $missing = 'Trenutačno nemamo potvrđene termine sljedećih utakmica.';
        foreach ([$hub, $hub.'/raspored'] as $path) {
            Livewire::flushState();
            $this->get($path)->assertOk()->assertSee($title)->assertSee('2026/27')->assertSee($home)->assertSee($away)
                ->assertSee('href="/utakmica/klub-1-vs-klub-2-29-11-2026"', false)->assertSee($missing)
                ->assertDontSee($wrongHome)->assertDontSee($wrongAway)->assertDontSee('Arhivski domaćin');
        }
        Livewire::flushState();
        $this->get($hub)->assertOk()->assertSee('Tablica za sezonu 2026/27 još nije dostupna.');
        if ($slug === 'snl') {
            $this->get($hub.'?sezona=2025')->assertOk()->assertSee('Tablica za sezonu 2025/26 još nije dostupna.')
                ->assertSee('Arhivski domaćin')->assertDontSee('Sezona 2026/27');
        }
        $this->get($hub.'/tablica')->assertStatus(301)->assertRedirect($hub);
        $this->get('/tablica/'.$slug)->assertStatus(301)->assertRedirect($hub);
        $this->get($hub.'/strijelci')->assertOk()->assertSee($title)->assertSee('2026/27')
            ->assertSee('Nema dostupnih podataka o strijelcima za ovu sezonu.');

        DB::table('fixtures')->where('id', 94)->update(['status_short' => 'NS']);
        foreach ([$hub, $hub.'/raspored'] as $path) {
            Livewire::flushState();
            $this->get($path)->assertOk()->assertSee('href="/utakmica/klub-2-vs-klub-1-01-12-2026"', false)->assertDontSee($missing);
        }

        foreach ([92 => 'klub-3-vs-klub-4-29-11-2026', 93 => 'klub-5-vs-klub-6-29-11-2026'] as $id => $path) {
            Livewire::flushState();
            $this->get('/utakmica/'.$id)->assertStatus(301)->assertRedirect('/utakmica/'.$path);
            Livewire::flushState();
            $this->get('/utakmica/'.$path)->assertOk();
        }
        Http::assertNothingSent();
    }

    public function test_nzs_confirmed_kickoff_survives_a_provider_replay_and_accepts_a_later_reschedule(): void
    {
        $this->fixture(40, 1, 2026, '2026-12-04 14:00:00', 'NS', 1, 2);
        DB::table('fixtures')->where('id', 40)->update(['api_fixture_id' => 1558054]);
        $fixture = \App\Models\Fixture::findOrFail(40);
        $fixture->timestamps = false;
        foreach (['16:30' => '14:00', '18:00' => '18:00'] as $incoming => $expected) {
            $fixture->kick_off = '2026-12-04 '.$incoming.':00';
            $fixture->save();
            $this->assertSame($expected, $fixture->refresh()->kick_off->format('H:i'));
        }
    }

    public function test_spanish_placeholder_cannot_undo_a_subsequent_kickoff_change(): void
    {
        $this->fixture(40, 1, 2026, '2026-12-11 20:00:00', 'NS', 1, 2);
        DB::table('fixtures')->where('id', 40)->update(['api_fixture_id' => 1570486]);
        $fixture = \App\Models\Fixture::findOrFail(40);
        $fixture->timestamps = false;
        $placeholder = '2026-12-13 16:00:00';
        $moved = '2026-12-12 19:30:00';
        foreach ([[$placeholder, '2026-12-11 20:00:00'], [$moved, $moved], [$placeholder, $moved]] as [$incoming, $expected]) {
            $fixture->kick_off = $incoming;
            $fixture->save();
            $this->assertSame($expected, $fixture->refresh()->kick_off->toDateTimeString());
        }
    }

    public function test_uefa_celje_correction_is_specific_and_allows_a_new_kickoff(): void
    {
        foreach ([40 => 1636240, 41 => 1636241] as $id => $providerId) {
            $this->fixture($id, 1, 2026, '2026-12-10 17:45:00', 'NS', 1, 2);
            DB::table('fixtures')->where('id', $id)->update(['api_fixture_id' => $providerId]);
            $fixture = \App\Models\Fixture::findOrFail($id);
            $fixture->timestamps = false;
            $fixture->kick_off = '2026-12-10 20:00:00';
            $fixture->save();
            $this->assertSame($id === 40 ? '17:45' : '20:00', $fixture->refresh()->kick_off->format('H:i'));
            $fixture->kick_off = '2026-12-11 16:00:00';
            $fixture->save();
            $this->assertSame('2026-12-11 16:00', $fixture->refresh()->kick_off->format('Y-m-d H:i'));
        }
    }

    private function fixture(int $id, int $league, int $season, string $kickoff, string $status, int $home, int $away): void
    {
        DB::table('fixtures')->insert(['id' => $id, 'api_fixture_id' => 300 + $id, 'league_id' => $league, 'season' => $season,
            'kick_off' => $kickoff, 'status_short' => $status, 'home_team_id' => $home, 'away_team_id' => $away]);
    }
}
