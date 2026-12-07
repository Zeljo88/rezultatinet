<?php

namespace Tests\Feature;

use App\Contracts\ApiFootballQuotaStore;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedSchemaTestCase;

class LeagueStandingsSyncTest extends IsolatedSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2027-01-07 12:00 UTC'));
        config(['app.key' => str_repeat('a', 32), 'api_football.max_attempts' => 1]);
        Http::preventStrayRequests();
        $quota = $this->mock(ApiFootballQuotaStore::class);
        $quota->shouldReceive('reserve')->with('standings', 'SyncStandings')->andReturn(['allowed' => true]);
        $quota->shouldReceive('record')->andReturnNull();

        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER, name TEXT, country TEXT)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, api_team_id INTEGER UNIQUE, name TEXT, slug TEXT)');
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, league_id INTEGER, season INTEGER, home_team_id INTEGER, away_team_id INTEGER, kick_off TEXT, status_short TEXT, status_long TEXT, round TEXT)');
        DB::statement('CREATE TABLE fixture_scores (id INTEGER PRIMARY KEY, fixture_id INTEGER, home_fulltime INTEGER, away_fulltime INTEGER)');
        DB::statement('CREATE TABLE player_stats (id INTEGER PRIMARY KEY, league_id INTEGER, season TEXT, goals INTEGER)');
        Schema::create('standings', function (Blueprint $t) {
            $t->id();
            foreach (['league_id', 'season', 'team_id', 'rank', 'points', 'goal_diff'] as $field) {
                $t->integer($field)->default(0);
            }
            foreach (['', 'home_', 'away_'] as $prefix) {
                foreach (['played', 'win', 'draw', 'lose', 'goals_for', 'goals_against'] as $field) {
                    $t->integer($prefix.$field)->default(0);
                }
            }
            $t->string('form')->nullable();
            $t->string('description')->nullable();
            $t->timestamps();
            $t->unique(['league_id', 'season', 'team_id']);
        });
        DB::table('leagues')->insert(['id' => 6, 'api_league_id' => 315, 'name' => 'Premijer liga BiH']);
        foreach (range(1, 10) as $id) {
            DB::table('teams')->insert(['id' => $id, 'api_team_id' => 200 + $id, 'name' => "Klub {$id}", 'slug' => "klub-{$id}"]);
            DB::table('standings')->insert(['league_id' => 6, 'season' => 2025, 'team_id' => $id, 'points' => 80 - $id]);
        }
        foreach ([2025 => '2026-05-20', 2026 => '2026-12-12', 2027 => '2027-08-20'] as $season => $date) {
            foreach (range(1, 5) as $id) {
                DB::table('fixtures')->insert(['league_id' => 6, 'season' => $season, 'home_team_id' => $id,
                    'away_team_id' => 5 + $id, 'kick_off' => $date, 'status_short' => $season === 2027 ? 'NS' : 'FT']);
            }
        }
        DB::table('standings')->insert(['league_id' => 60, 'season' => 2026, 'team_id' => 1, 'points' => 42]);
    }

    // Each home side wins once. Keep zero-valued venue statistics in the envelope.
    private function response(int $league = 315, int $clubs = 10): array
    {
        $zero = ['played' => 0, 'win' => 0, 'draw' => 0, 'lose' => 0, 'goals' => ['for' => 0, 'against' => 0]];
        $rows = [];
        foreach (range(1, $clubs) as $id) {
            $home = $id <= intdiv($clubs, 2);
            $stats = ['played' => 1, 'win' => (int) $home, 'draw' => 0, 'lose' => (int) ! $home,
                'goals' => ['for' => (int) $home, 'against' => (int) ! $home]];
            $rows[] = ['team' => ['id' => 200 + $id], 'rank' => $id, 'points' => $home ? 3 : 0,
                'goalsDiff' => $home ? 1 : -1, 'all' => $stats, 'home' => $home ? $stats : $zero, 'away' => $home ? $zero : $stats];
        }

        return ['get' => 'standings', 'parameters' => ['league' => (string) $league, 'season' => '2026'], 'errors' => [],
            'results' => 1, 'paging' => ['current' => 1, 'total' => 1],
            'response' => [['league' => ['id' => $league, 'season' => 2026, 'standings' => [$rows]]]]];
    }

    public static function pilotClubs(): array
    {
        return [
            [548, 'real-sociedad', 140, 'la-liga', 'La Liga', 20],
            [727, 'osasuna', 140, 'la-liga', 'La Liga', 20],
            [160, 'sc-freiburg', 78, 'bundesliga', 'Bundesliga', 18],
        ];
    }

    #[DataProvider('pilotClubs')]
    public function test_club_page_shows_only_the_complete_current_domestic_table(
        int $club, string $slug, int $league, string $hub, string $name, int $count
    ): void {
        DB::table('leagues')->where('id', 6)->update(['api_league_id' => $league, 'name' => $name]);
        DB::table('leagues')->insert(['id' => 60, 'api_league_id' => 3, 'name' => 'Europa League']);
        DB::table('teams')->where('id', 1)->update(['api_team_id' => $club, 'slug' => $slug]);
        foreach (range(1, $count) as $id) {
            if ($id > 10) {
                DB::table('teams')->insert(['id' => $id, 'api_team_id' => 900 + $id, 'name' => "Team $id"]);
            }
            foreach ([2025, 2026, 2027] as $season) {
                DB::table('standings')->updateOrInsert(
                    ['league_id' => 6, 'team_id' => $id, 'season' => $season],
                    ['rank' => $id, 'points' => $season === 2026 ? 34 - $id : 0, 'played' => 14],
                );
            }
        }

        $this->get('/tim/'.$slug)->assertOk()->assertSeeText($name.' 2026/27')
            ->assertSee('rezultati, raspored i poredak | '.$name.' 2026/27')
            ->assertSeeText('1. mjesto · Bodovi 33 · Odigrano 14')
            ->assertSee('href="'.url('/liga/'.$hub).'#tablica"', false)
            ->assertDontSee('Sljedeća utakmica HNL-a');
        \Livewire\Livewire::flushState();
        $this->get('/tim/klub-2')->assertOk()->assertSee('id="liga-klub"', false)
            ->assertSeeText('2. mjesto · Bodovi 32 · Odigrano 14')
            ->assertSee('href="'.url('/liga/'.$hub.'/raspored').'"', false)
            ->assertDontSee('data-club-venues', false);

        DB::table('standings')->where(['league_id' => 6, 'season' => 2026, 'team_id' => 2])->delete();
        \Livewire\Livewire::flushState();
        $this->get('/tim/'.$slug)->assertOk()->assertDontSee('id="liga-klub"', false);
        Http::assertNothingSent();
    }

    public function test_domestic_summary_reconciles_venue_records_and_links_known_club_scorers(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        foreach (range(1, 10) as $id) {
            DB::table('standings')->insert(['league_id' => 6, 'team_id' => $id, 'season' => 2026,
                'rank' => $id, 'points' => 4, 'played' => 2, 'win' => 1, 'draw' => 1,
                'goals_for' => 3, 'goals_against' => 1]);
        }
        $home = DB::table('fixtures')->where(['league_id' => 6, 'season' => 2026, 'home_team_id' => 1])->value('id');
        $away = DB::table('fixtures')->insertGetId(['league_id' => 6, 'season' => 2026, 'home_team_id' => 2,
            'away_team_id' => 1, 'kick_off' => '2026-12-20 15:00:00', 'status_short' => 'FT']);
        DB::table('fixture_scores')->insert([
            ['fixture_id' => $home, 'home_fulltime' => 2, 'away_fulltime' => 0],
            ['fixture_id' => $away, 'home_fulltime' => 1, 'away_fulltime' => 1],
        ]);
        foreach (['TBD' => 9, 'PST' => 10, 'NS' => 11] as $status => $day) {
            DB::table('fixtures')->insert(['league_id' => 6, 'season' => 2026, 'home_team_id' => 2, 'away_team_id' => 1,
                'kick_off' => '2027-01-'.sprintf('%02d', $day).' 14:00:00', 'status_short' => $status]);
        }
        \Illuminate\Support\Facades\Storage::disk('local')->put('scorer-boards/2026/premijer-liga-bih-goals.json', json_encode([
            'fetched' => '2027-01-06T12:00:00Z',
            'rows' => [
                ['rank' => 1, 'club' => 'Klub 10', 'name' => 'Drugi igrač', 'value' => 9],
                ['rank' => 2, 'club' => 'Klub 1', 'name' => 'Naš igrač', 'value' => 7],
            ],
        ]));
        $response = $this->get('/tim/klub-1')->assertOk()
            ->assertSee('data-club-league="premijer-liga-bih"', false)
            ->assertSee('2027-01-11T15:00:00+01:00')
            ->assertSeeInOrder(['>1–1<', '>2–0<'], false)
            ->assertSee('data-club-venues', false)->assertSee('Naš igrač (7)')->assertDontSee('Drugi igrač')
            ->assertSee('href="'.url('/liga/premijer-liga-bih/strijelci').'"', false);
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $cells = (new \DOMXPath($document))->query('//table[@data-club-venues]/tbody/tr/td');
        $this->assertSame(['1', '1', '0', '0', '2–0', '1', '0', '1', '0', '1–1'],
            array_map(fn ($cell) => $cell->textContent, iterator_to_array($cells, false)));

        $standing = DB::table('standings')->where(['league_id' => 6, 'season' => 2026, 'team_id' => 1]);
        $standing->update(['played' => 3]);
        DB::table('teams')->insert(['id' => 21, 'name' => 'Klub 1', 'slug' => 'other', 'api_team_id' => 991]);
        \Livewire\Livewire::flushState();
        $this->get('/tim/klub-1')->assertOk()->assertSee('data-club-league', false)
            ->assertDontSee('data-club-venues', false)->assertDontSee('data-club-scorers', false);

        // Stored venue totals still work if the fixture history is incomplete.
        $standing->update([
            'lose' => 1, 'goals_against' => 2, 'home_played' => 1, 'home_win' => 1, 'home_goals_for' => 2,
            'away_played' => 2, 'away_draw' => 1, 'away_lose' => 1, 'away_goals_for' => 1, 'away_goals_against' => 2,
        ]);
        \Livewire\Livewire::flushState();
        $this->get('/tim/klub-1')->assertOk()->assertSee('data-club-venues', false);

        // Two possible domestic memberships cannot identify the club's current table.
        DB::table('leagues')->insert(['id' => 60, 'api_league_id' => 140, 'name' => 'La Liga']);
        \Livewire\Livewire::flushState();
        $this->get('/tim/klub-1')->assertOk()->assertDontSee('data-club-league', false);
        Http::assertNothingSent();
    }

    private function snapshot(): array
    {
        return DB::table('standings')->orderBy('id')->get()->all();
    }

    public static function newlyValidatedCompetitions(): array
    {
        return [
            [2, 36, false], [3, 36, false], [848, 36, false], [135, 20, false],
            [211, 16, false], [316, 16, false], [317, 14, true], [946, 16, true],
            [355, 10, true], [371, 10, true], [664, 10, true],
        ];
    }

    #[DataProvider('newlyValidatedCompetitions')]
    public function test_scheduled_refresh_uses_one_verified_season_and_preserves_the_archive(int $league, int $count, bool $optIn): void
    {
        DB::table('leagues')->where('id', 6)->update(['api_league_id' => $league]);
        DB::table('fixtures')->where('season', 2026)->delete();
        $uefa = in_array($league, [2, 3, 848], true);
        foreach (range(11, $count + 1) as $id) {
            DB::table('teams')->insert(['id' => $id, 'api_team_id' => 200 + $id, 'name' => "Klub {$id}"]);
        }
        foreach (range(1, intdiv($count, 2)) as $home) {
            DB::table('fixtures')->insert([
                'league_id' => 6, 'season' => 2026, 'kick_off' => '2026-12-12',
                'home_team_id' => $home, 'away_team_id' => $home + intdiv($count, 2),
                'round' => $uefa ? 'League Stage - 1' : 'Regular Season - 1',
                'status_short' => in_array($league, [316, 317], true) ? 'NS' : 'FT',
            ]);
        }
        if ($uefa) {
            foreach (['Qualification - 1', 'Knockout Round Play-offs', 'League Stage - 9'] as $round) {
                DB::table('fixtures')->insert([
                    'league_id' => 6, 'season' => 2026, 'kick_off' => '2026-12-13',
                    'home_team_id' => 1, 'away_team_id' => $count + 1, 'round' => $round, 'status_short' => 'FT',
                ]);
            }
        }
        $before = $this->snapshot();
        $valid = $this->response($league, $count);
        $season = 2026;
        if (in_array($league, [316, 317], true)) {
            // Exercise provider rollover beyond the federation-reviewed 2026/27 season.
            $season = 2027;
            $this->travelTo(Carbon::parse('2028-01-07 12:00 UTC'));
            DB::table('fixtures')->where('season', 2027)->update(['season' => 2028, 'kick_off' => '2028-08-20']);
            DB::table('fixtures')->where('season', 2026)->update(['season' => $season, 'kick_off' => '2027-12-12']);
            $valid['parameters']['season'] = (string) $season;
            $valid['response'][0]['league']['season'] = $season;
        }
        $bad = $valid;
        if ($uefa) {
            $bad['response'][0]['league']['standings'][] = [];
        } elseif (in_array($league, [316, 317], true)) {
            foreach ($bad['response'][0]['league']['standings'][0] as &$entry) {
                $entry['all'] = $entry['home'] = $entry['away'] = $valid['response'][0]['league']['standings'][0][0]['away'];
                $entry['goalsDiff'] = $entry['points'] = 0;
            }
            unset($entry);
        } else {
            array_pop($bad['response'][0]['league']['standings'][0]);
        }
        Http::fakeSequence()->push($bad)->push($valid)->push($valid);
        config(['api_football.expanded_standings' => false]);
        if ($optIn) {
            $this->artisan('sync:standings')->assertSuccessful();
            Http::assertNothingSent();
            config(['api_football.expanded_standings' => true]);
        }
        Cache::put('standings:league-page:v2:6', ['old']);
        $this->artisan('sync:standings')->assertFailed();
        $this->assertEquals($before, $this->snapshot());
        $this->assertSame(['old'], Cache::get('standings:league-page:v2:6'));
        $this->artisan('sync:standings')->assertSuccessful();
        $this->assertNull(Cache::get('standings:league-page:v2:6'));
        $after = $this->snapshot();
        $this->assertCount(count($before) + $count, $after);
        $this->assertEquals($before, array_slice($after, 0, count($before)));
        $this->travel(1)->hour();
        $this->artisan("sync:standings --league={$league}")->assertSuccessful();
        $this->assertEquals($after, $this->snapshot());
        Http::assertSentCount(3);
        foreach (Http::recorded() as [$request]) {
            $this->assertSame([$league, $season], [(int) $request['league'], (int) $request['season']]);
        }
    }

    public function test_uefa_qualifiers_alone_do_not_trigger_a_request(): void
    {
        DB::table('leagues')->where('id', 6)->update(['api_league_id' => 2]);
        DB::table('fixtures')->update(['round' => 'Qualification - 1']);
        $this->artisan('sync:standings --league=2')->assertFailed();
        Http::assertNothingSent();
    }

    public static function leaguesWithPlayoffs(): array
    {
        return ['Bundesliga' => [78, 'Bundesliga'], 'Ligue 1' => [61, 'Ligue 1']];
    }

    #[DataProvider('leaguesWithPlayoffs')]
    public function test_only_the_regular_season_roster_is_imported_and_the_archive_is_preserved(int $providerId, string $name): void
    {
        DB::table('leagues')->insert(['id' => 8, 'api_league_id' => $providerId, 'name' => $name]);
        foreach (range(11, 19) as $id) {
            DB::table('teams')->insert(['id' => $id, 'api_team_id' => 200 + $id, 'name' => "Klub {$id}"]);
        }
        foreach (range(1, 9) as $home) {
            DB::table('fixtures')->insert(['league_id' => 8, 'season' => 2026, 'round' => 'Regular Season - 1',
                'home_team_id' => $home, 'away_team_id' => $home + 9, 'kick_off' => '2026-12-12', 'status_short' => 'FT']);
        }
        DB::table('fixtures')->insert(['league_id' => 8, 'season' => 2026, 'round' => 'Relegation Round',
            'home_team_id' => 1, 'away_team_id' => 19, 'kick_off' => '2026-12-13', 'status_short' => 'FT']);
        DB::table('standings')->insert(['league_id' => 8, 'season' => 2025, 'team_id' => 1, 'points' => 89]);
        $before = $this->snapshot();
        $valid = $this->response($providerId, 18);
        $incomplete = $valid;
        array_pop($incomplete['response'][0]['league']['standings'][0]);
        Http::fakeSequence()->push($incomplete)->push($valid);
        $this->artisan("sync:standings --league={$providerId}")->assertFailed();
        $this->assertEquals($before, $this->snapshot());
        $this->artisan("sync:standings --league={$providerId}")->assertSuccessful();
        $this->assertEquals($before, array_slice($this->snapshot(), 0, count($before)));
        $this->assertSame(18, DB::table('standings')->where(['league_id' => 8, 'season' => 2026])->count());
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->url() === "https://v3.football.api-sports.io/standings?league={$providerId}&season=2026");
    }

    public function test_january_refresh_updates_page_keeps_archives_and_an_identical_retry_preserves_timestamps(): void
    {
        $archive = $this->snapshot();
        $payload = $this->response();
        $payload['response'][0]['league']['standings'][0] = array_reverse($payload['response'][0]['league']['standings'][0]);
        Http::fake(fn () => Http::response($payload));
        $this->get('/liga/premijer-liga-bih')->assertOk()->assertSee('Prikazan je arhivski poredak.');
        $this->artisan('sync:standings')->assertSuccessful();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://v3.football.api-sports.io/standings?league=315&season=2026');
        Http::assertSentCount(1);
        $first = $this->snapshot();
        $this->assertCount(21, $first);
        $this->assertEquals($archive, array_slice($first, 0, count($archive)));
        $this->get('/liga/premijer-liga-bih')->assertOk()->assertSee('Poredak klubova Premijer lige BiH za sezonu 2026/27')
            ->assertDontSee('Prikazan je arhivski poredak.');
        $this->travel(1)->day();
        $this->artisan('sync:standings --league=315')->assertSuccessful();
        $this->assertEquals($first, $this->snapshot());
    }

    public function test_slovenian_rearrangement_becomes_a_result_and_the_complete_table_can_be_replayed(): void
    {
        DB::table('leagues')->where('id', 6)->update(['api_league_id' => 373, 'country' => 'Slovenia']);
        DB::table('fixtures')->where('season', 2026)->update(['round' => 'Regular Season - 17']);
        $rescheduled = DB::table('fixtures')->insertGetId(['league_id' => 6, 'season' => 2026, 'home_team_id' => 1,
            'away_team_id' => 2, 'round' => 'Regular Season - 6', 'kick_off' => '2027-01-08 16:30:00', 'status_short' => 'NS']);
        DB::table('fixtures')->insert(['league_id' => 6, 'season' => 2026, 'home_team_id' => 3,
            'away_team_id' => 4, 'round' => 'Regular Season - 18', 'kick_off' => '2027-01-09 14:00:00', 'status_short' => 'NS']);
        $before = $this->response(373);
        $after = $before;
        foreach ([0 => 'home', 1 => 'away'] as $i => $venue) {
            $row = &$after['response'][0]['league']['standings'][0][$i];
            foreach (['all', $venue] as $scope) {
                $row[$scope]['played']++;
                $row[$scope]['draw']++;
            }
            $row['points']++;
            unset($row);
        }
        Http::fakeSequence()->push($before)->push($before)->push($after)->push($after);
        $this->artisan('sync:standings --league=373')->assertSuccessful();
        foreach (['/liga/snl', '/liga/snl/raspored'] as $path) {
            $this->get($path)->assertOk()->assertSee('Zaostala utakmica 6. kola')->assertSee('18. kolo');
        }
        $this->get('/liga/snl/raspored')->assertSee('?kolo=6')->assertDontSee('klub-1-vs-klub-2-08-01-2027');
        $this->get('/liga/snl/raspored?kolo=6')->assertOk()->assertSee('klub-1-vs-klub-2-08-01-2027');
        $this->travelTo(Carbon::parse('2027-01-08 19:00 UTC'));
        DB::table('fixtures')->where('id', $rescheduled)->update(['status_short' => 'FT']);
        DB::table('fixture_scores')->insert(['fixture_id' => $rescheduled, 'home_fulltime' => 0, 'away_fulltime' => 0]);
        $this->get('/liga/snl/raspored')->assertOk()->assertDontSee('Zaostala utakmica 6. kola')->assertSee('18. kolo')
            ->assertDontSee('klub-1-vs-klub-2-08-01-2027');
        $this->get('/liga/snl/raspored?prikaz=rezultati&kolo=6')->assertOk()->assertSee('klub-1-vs-klub-2-08-01-2027');
        $this->artisan('sync:standings --league=373')->assertFailed();
        $this->artisan('sync:standings --league=373')->assertSuccessful();
        $this->assertDatabaseHas('standings', ['league_id' => 6, 'season' => 2026, 'team_id' => 1, 'played' => 2, 'points' => 4]);
        $this->get('/liga/snl')->assertOk()->assertSee('Poredak klubova Prve lige Slovenije za sezonu 2026/27');
        $saved = $this->snapshot();
        $this->travel(1)->hour();
        $this->artisan('sync:standings --league=373')->assertSuccessful();
        $this->assertEquals($saved, $this->snapshot());
    }

    public function test_prva_refresh_preserves_archive_and_keeps_rearranged_games_visible(): void
    {
        DB::table('leagues')->insert(['id' => 8, 'api_league_id' => 287, 'name' => 'Prva Liga', 'country' => 'Serbia']);
        foreach (range(11, 16) as $id) {
            DB::table('teams')->insert(['id' => $id, 'api_team_id' => 200 + $id, 'name' => "Klub {$id}", 'slug' => "klub-{$id}"]);
        }
        foreach (range(1, 10) as $rank) {
            DB::table('standings')->insert(['league_id' => 8, 'season' => 2025, 'team_id' => $rank, 'rank' => $rank]);
        }
        foreach (range(1, 8) as $id) {
            DB::table('fixtures')->insert(['league_id' => 8, 'season' => 2026, 'home_team_id' => $id, 'away_team_id' => $id + 8,
                'kick_off' => '2026-12-12 14:00:00', 'round' => 'Regular Season - 19', 'status_short' => 'FT']);
        }
        foreach ([20 => '2027-01-10', 21 => '2027-01-08'] as $round => $date) {
            DB::table('fixtures')->insert(['league_id' => 8, 'season' => 2026, 'home_team_id' => 1, 'away_team_id' => $round - 10,
                'kick_off' => $date.' 12:00:00', 'round' => 'Regular Season - '.$round, 'status_short' => 'NS']);
        }
        $table = $this->response(287, 16);
        Http::fakeSequence()->push($table)->push($table);
        $this->artisan('sync:standings --league=287')->assertSuccessful();
        $saved = $this->snapshot();
        $this->artisan('sync:standings --league=287')->assertSuccessful();
        $this->assertEquals($saved, $this->snapshot());
        foreach (['', '/raspored'] as $suffix) {
            $this->get('/liga/prva-liga-srbija'.$suffix)->assertOk()->assertSee('21. kolo · 2026/27')
                ->assertSee('Zaostala utakmica 20. kola')->assertSee('10.01.2027. 13:00');
        }
        $this->get('/liga/prva-liga-srbija?sezona=2025')->assertOk()->assertSee('Dostupni arhivski poredak (10 klubova)');
    }

    public function test_serbian_refresh_keeps_the_championship_archive_and_hands_over_to_the_next_round(): void
    {
        DB::table('leagues')->insert(['id' => 8, 'api_league_id' => 286, 'name' => 'Super Liga', 'country' => 'Serbia']);
        foreach (range(11, 14) as $id) {
            DB::table('teams')->insert(['id' => $id, 'api_team_id' => 200 + $id, 'name' => "Klub {$id}", 'slug' => "klub-{$id}"]);
        }
        foreach (range(1, 8) as $rank) {
            DB::table('standings')->insert(['league_id' => 8, 'season' => 2025, 'team_id' => $rank, 'rank' => $rank, 'points' => 80 - $rank]);
        }
        foreach (range(1, 7) as $id) {
            DB::table('fixtures')->insert(['league_id' => 8, 'season' => 2026, 'home_team_id' => $id, 'away_team_id' => $id + 7,
                'kick_off' => '2026-12-12 14:00:00', 'round' => 'Regular Season - 17', 'status_short' => 'FT']);
        }
        $game = DB::table('fixtures')->insertGetId(['league_id' => 8, 'season' => 2026, 'home_team_id' => 1, 'away_team_id' => 8,
            'kick_off' => '2027-01-08 14:00:00', 'round' => 'Regular Season - 18', 'status_short' => 'NS']);
        DB::table('fixtures')->insert(['league_id' => 8, 'season' => 2026, 'home_team_id' => 2, 'away_team_id' => 9,
            'kick_off' => '2027-01-16 14:00:00', 'round' => 'Regular Season - 19', 'status_short' => 'NS']);
        $before = $this->response(286, 14);
        $after = $before;
        foreach ([0 => 'home', 7 => 'away'] as $index => $venue) {
            $row = &$after['response'][0]['league']['standings'][0][$index];
            foreach (['all', $venue] as $scope) {
                $row[$scope]['played']++;
                $row[$scope]['draw']++;
            }
            $row['points']++;
            unset($row);
        }
        $archive = fn () => DB::table('standings')->where(['league_id' => 8, 'season' => 2025])->orderBy('rank')->get()->all();
        $savedArchive = $archive();
        Http::fakeSequence()->push($before)->push($before)->push($after)->push($after);
        $this->artisan('sync:standings --league=286')->assertSuccessful();
        $this->get('/liga/superliga-srbija')->assertOk()->assertSee('18. kolo')->assertSee('Poredak klubova Super lige Srbije za sezonu 2026/27');
        $this->get('/liga/superliga-srbija?sezona=2025')->assertOk()->assertSee('Konačni poredak skupine za prvaka (8 klubova)')->assertDontSee('18. kolo');
        $this->travelTo(Carbon::parse('2027-01-08 18:00 UTC'));
        DB::table('fixtures')->where('id', $game)->update(['status_short' => 'FT']);
        DB::table('fixture_scores')->insert(['fixture_id' => $game, 'home_fulltime' => 0, 'away_fulltime' => 0]);
        $this->get('/liga/superliga-srbija/raspored')->assertOk()->assertSee('19. kolo')->assertDontSee('klub-1-vs-klub-8-08-01-2027');
        $this->get('/liga/superliga-srbija/raspored?prikaz=rezultati&kolo=18')->assertOk()->assertSee('klub-1-vs-klub-8-08-01-2027');
        $this->artisan('sync:standings --league=286')->assertFailed();
        $this->artisan('sync:standings --league=286')->assertSuccessful();
        $this->assertDatabaseHas('standings', ['league_id' => 8, 'season' => 2026, 'team_id' => 8, 'points' => 1, 'played' => 2]);
        $snapshot = $this->snapshot();
        $this->travel(1)->hour();
        $this->artisan('sync:standings --league=286')->assertSuccessful();
        $this->assertEquals($snapshot, $this->snapshot());
        $this->assertEquals($savedArchive, $archive());
    }

    public function test_la_liga_requires_twenty_current_clubs_and_keeps_the_public_archive(): void
    {
        DB::table('leagues')->insert(['id' => 8, 'api_league_id' => 140, 'name' => 'La Liga']);
        foreach (range(11, 20) as $id) {
            DB::table('teams')->insert(['id' => $id, 'api_team_id' => 200 + $id, 'name' => "Klub {$id}", 'slug' => "klub-{$id}"]);
        }
        foreach (range(1, 20) as $id) {
            DB::table('standings')->insert(['league_id' => 8, 'season' => 2025, 'team_id' => $id, 'rank' => $id, 'points' => 90 - $id]);
        }
        foreach ([2025 => '2026-05-20', 2026 => '2026-12-12'] as $season => $date) {
            foreach (range(1, 10) as $id) {
                DB::table('fixtures')->insert(['league_id' => 8, 'season' => $season, 'home_team_id' => $id,
                    'away_team_id' => 10 + $id, 'kick_off' => $date, 'status_short' => 'FT']);
            }
        }
        $before = $this->snapshot();
        $payload = $this->response(140, 20);
        $partial = $payload;
        array_pop($partial['response'][0]['league']['standings'][0]);
        Http::fakeSequence()->push($partial)->push($payload)->push($payload);

        $this->get('/liga/la-liga')->assertOk()->assertSee('Prikazan je arhivski poredak.');
        $this->artisan('sync:standings --league=140')->assertFailed();
        $this->assertEquals($before, $this->snapshot());
        $this->artisan('sync:standings --league=140')->assertSuccessful();
        $after = $this->snapshot();
        $this->assertCount(count($before) + 20, $after);
        $this->assertEquals($before, array_slice($after, 0, count($before)));

        $this->get('/liga/la-liga')->assertOk()->assertSee('Poredak klubova La Lige za sezonu 2026/27')->assertDontSee('Prikazan je arhivski poredak.');
        $this->get('/liga/la-liga?sezona=2025')->assertOk()->assertSee('Poredak klubova La Lige za sezonu 2025/26')->assertSee('Konačni poredak');
        $this->get('/liga/la-liga/tablica')->assertStatus(301)->assertRedirect('/liga/la-liga');
        $this->get('/tablica/la-liga')->assertStatus(301)->assertRedirect('/liga/la-liga');

        $this->travel(1)->day();
        $this->artisan('sync:standings --league=140')->assertSuccessful();
        $this->assertEquals($after, $this->snapshot());
        Http::assertSentCount(3);
        Http::assertNotSent(fn (Request $r) => $r->url() !== 'https://v3.football.api-sports.io/standings?league=140&season=2026');
    }

    public function test_premier_league_promotes_a_complete_current_table_and_keeps_the_archive_and_redirects(): void
    {
        DB::table('leagues')->insert(['id' => 39, 'api_league_id' => 39, 'name' => 'Premier League']);
        foreach (range(11, 20) as $id) {
            DB::table('teams')->insert(['id' => $id, 'api_team_id' => 200 + $id, 'name' => "Klub {$id}"]);
        }
        foreach (range(1, 20) as $id) {
            DB::table('standings')->insert(['league_id' => 39, 'season' => 2025, 'team_id' => $id,
                'rank' => $id, 'played' => 38, 'points' => 80 - $id]);
        }
        foreach (range(1, 10) as $id) {
            DB::table('fixtures')->insert(['league_id' => 39, 'season' => 2026, 'home_team_id' => $id,
                'away_team_id' => 10 + $id, 'kick_off' => '2026-12-12', 'status_short' => 'FT']);
        }
        DB::table('fixtures')->insert(['league_id' => 39, 'season' => 2025, 'home_team_id' => 1,
            'away_team_id' => 11, 'kick_off' => '2026-05-24', 'status_short' => 'FT']);

        DB::table('standings')->insert(['league_id' => 39, 'season' => 2026, 'team_id' => 1, 'rank' => 1, 'points' => 99]);
        $archive = DB::table('standings')->where(['league_id' => 39, 'season' => 2025])->orderBy('id')->get()->all();
        $before = $this->snapshot();
        $valid = $this->response(39, 20);
        $incomplete = $valid;
        array_pop($incomplete['response'][0]['league']['standings'][0]);
        Http::fakeSequence()->push($incomplete)->push($valid)->push($valid);

        $this->get('/liga/premier-league')->assertOk()
            ->assertSee('Poredak klubova Premier lige za sezonu 2025/26')->assertSee('Prikazan je arhivski poredak.');
        $this->artisan('sync:standings --league=39')->assertFailed();
        $this->assertEquals($before, $this->snapshot());
        $this->artisan('sync:standings --league=39')->assertSuccessful();
        $this->assertSame(20, DB::table('standings')->where(['league_id' => 39, 'season' => 2026])->count());

        $this->get('/liga/premier-league')->assertOk()
            ->assertSee('Poredak klubova Premier lige za sezonu 2026/27')->assertSee('Konačna tablica 2025/26')
            ->assertDontSee('Prikazan je arhivski poredak.');
        $this->get('/liga/premier-league?sezona=2025')->assertOk()
            ->assertSee('Poredak klubova Premier lige za sezonu 2025/26')->assertSee('Konačni poredak')
            ->assertSee('<link rel="canonical" href="'.url('/liga/premier-league').'?sezona=2025">', false);
        foreach (['/tablica/premier-league', '/liga/premier-league/tablica'] as $legacy) {
            $this->get($legacy)->assertStatus(301)->assertRedirect('/liga/premier-league');
        }

        $first = $this->snapshot();
        $this->travel(1)->day();
        $this->artisan('sync:standings --league=39')->assertSuccessful();
        $this->assertEquals($first, $this->snapshot());
        $this->assertEquals($archive, DB::table('standings')->where(['league_id' => 39, 'season' => 2025])->orderBy('id')->get()->all());
        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://v3.football.api-sports.io/standings?league=39&season=2026');
    }

    public static function invalidResponses(): array
    {
        return [
            'wrong competition' => ['response.0.league.id', 210], 'wrong season' => ['response.0.league.season', 2025],
            'wrong parameters' => ['parameters.season', '2027'], 'partial response' => ['paging.total', 2],
            'wrong roster' => ['response.0.league.standings.0.8.team.id', 211],
            'duplicate club' => ['response.0.league.standings.0.8.team.id', 210],
            'duplicate rank' => ['response.0.league.standings.0.8.rank', 10], 'empty table' => ['response.0.league.standings', [[]]],
            'missing club' => ['response.0.league.standings.0.9', null],
            'missing venue stats' => ['response.0.league.standings.0.8.home.goals', null],
        ];
    }

    #[DataProvider('invalidResponses')]
    public function test_bad_response_preserves_last_table_and_archive(string $key, mixed $value): void
    {
        $payload = $this->response();
        if ($value === null) {
            Arr::forget($payload, $key);
        } else {
            data_set($payload, $key, $value);
        }
        DB::table('standings')->insert(['league_id' => 6, 'season' => 2026, 'team_id' => 10, 'points' => 20]);
        $before = $this->snapshot();
        Http::fake(fn () => Http::response($payload));
        $this->artisan('sync:standings --league=315')->assertFailed();
        Http::assertSentCount(1);
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_late_database_error_rolls_back_every_change(): void
    {
        DB::statement("CREATE TRIGGER fail_write BEFORE INSERT ON standings WHEN NEW.team_id = 10 BEGIN SELECT RAISE(ABORT, 'test'); END");
        $before = $this->snapshot();
        Http::fake(fn () => Http::response($this->response()));
        $this->artisan('sync:standings --league=315')->assertFailed();
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_older_table_cannot_reverse_games_already_recorded(): void
    {
        DB::table('standings')->insert(['league_id' => 6, 'season' => 2026, 'team_id' => 10, 'played' => 2]);
        $before = $this->snapshot();
        Http::fake(fn () => Http::response($this->response()));
        $this->artisan('sync:standings --league=315')->assertFailed();
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_provider_failure_preserves_standings_without_probing_an_older_season(): void
    {
        $before = $this->snapshot();
        Http::fake(fn () => Http::response([], 503));
        $this->artisan('sync:standings --league=315')->assertFailed();
        Http::assertSentCount(1);
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_provider_must_cover_the_locally_completed_games_even_on_first_import(): void
    {
        DB::table('fixtures')->insert(['league_id' => 6, 'season' => 2026, 'home_team_id' => 9,
            'away_team_id' => 10, 'kick_off' => '2027-01-06', 'status_short' => 'FT']);
        $before = $this->snapshot();
        Http::fake(fn () => Http::response($this->response()));
        $this->artisan('sync:standings --league=315')->assertFailed();
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_unbalanced_table_is_rejected_even_when_each_row_is_consistent(): void
    {
        $payload = $this->response();
        $team = &$payload['response'][0]['league']['standings'][0][9];
        $team['all']['goals']['against'] = $team['away']['goals']['against'] = 2;
        $team['goalsDiff'] = -2;
        $before = $this->snapshot();
        Http::fake(fn () => Http::response($payload));
        $this->artisan('sync:standings --league=315')->assertFailed();
        $this->assertEquals($before, $this->snapshot());
    }

    public function test_incomplete_local_roster_spends_no_provider_requests(): void
    {
        DB::table('fixtures')->where('season', 2026)->where('home_team_id', 2)->delete();
        $this->artisan('sync:standings --league=315')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_an_upcoming_season_alone_does_not_trigger_a_refresh(): void
    {
        DB::table('fixtures')->where('season', 2026)->delete();
        $this->artisan('sync:standings --league=315')->assertFailed();
        Http::assertNothingSent();
    }

    public function test_the_existing_hnl_pause_still_applies(): void
    {
        $before = $this->snapshot();
        $this->artisan('sync:standings --league=210')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertEquals($before, $this->snapshot());
    }
}
