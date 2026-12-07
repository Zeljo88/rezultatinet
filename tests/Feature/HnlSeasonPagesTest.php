<?php

namespace Tests\Feature;

use App\Livewire\TeamPage;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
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
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, league_id INTEGER, home_team_id INTEGER, away_team_id INTEGER, kick_off TEXT, round TEXT, status_short TEXT, status_long TEXT, season INTEGER)');
        DB::statement('CREATE TABLE fixture_scores (id INTEGER PRIMARY KEY, fixture_id INTEGER, home_fulltime INTEGER, away_fulltime INTEGER, goals_home INTEGER, goals_away INTEGER)');
        DB::statement('CREATE TABLE standings (id INTEGER PRIMARY KEY, league_id INTEGER, team_id INTEGER, season INTEGER, rank INTEGER, played INTEGER, win INTEGER, draw INTEGER, lose INTEGER, goals_for INTEGER, goals_against INTEGER, goal_diff INTEGER, points INTEGER, updated_at TEXT)');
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

    private function score(int $fixture, int $home, int $away): void
    {
        DB::table('fixture_scores')->insert(['fixture_id' => $fixture, 'home_fulltime' => $home, 'away_fulltime' => $away]);
    }

    private function standing(int $season, int $team, array $values): void
    {
        DB::table('standings')->insert(['league_id' => 835, 'team_id' => $team, 'season' => $season] + array_combine(
            ['rank', 'played', 'win', 'draw', 'lose', 'goals_for', 'goals_against', 'goal_diff', 'points'], $values,
        ));
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument;
        @$doc->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($doc);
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

    public function test_result_sitemap_matches_rendered_season_and_omits_empty_pages(): void
    {
        $path = '/liga/hnl/raspored?prikaz=rezultati';
        $this->fixture(2026, '2026-11-29 12:00:00', 'NS');
        $this->fixture(2027, '2027-08-01 12:00:00', 'FT');
        $this->get($path)->assertOk()->assertSee('noindex, follow');
        $this->get('/sitemap-leagues.xml')->assertOk()->assertDontSee($path, false);
        $this->fixture(2026, '2026-11-28 12:00:00', 'PEN');
        $this->get($path)->assertOk()->assertSee('<h1>SuperSport HNL Rezultati 2026/27</h1>', false)
            ->assertDontSee('noindex, follow');
        $xml = $this->get('/sitemap-leagues.xml')->assertOk()->assertDontSee('stranica=')->getContent();
        $this->assertSame(1, substr_count($xml, $path));
        Http::assertNothingSent();
    }

    public function test_winter_results_and_sitemap_survive_until_a_new_season_has_a_finished_game(): void
    {
        DB::statement('ALTER TABLE leagues ADD COLUMN country TEXT');
        DB::table('leagues')->insert(['id' => 373, 'api_league_id' => 373, 'name' => '1. SNL', 'country' => 'Slovenia']);
        foreach (['hnl' => 835, 'snl' => 373] as $slug => $league) {
            $path = "/liga/{$slug}/raspored?prikaz=rezultati";
            $game = ['league_id' => $league, 'home_team_id' => 1, 'away_team_id' => 2];
            DB::table('fixtures')->insert($game + ['season' => 2026, 'kick_off' => '2026-12-06 14:00:00', 'status_short' => 'FT']);
            DB::table('fixtures')->insert($game + ['season' => 2026, 'kick_off' => '2027-01-30 14:00:00', 'status_short' => 'NS']);
            $next = DB::table('fixtures')->insertGetId($game + ['season' => 2027, 'kick_off' => '2027-08-01 14:00:00', 'status_short' => 'NS']);
            foreach (['2027-01-20', '2027-01-29', '2027-08-02'] as $day) {
                $this->travelTo(Carbon::parse($day.' 12:00 UTC'));
                Livewire::flushState();
                $this->get($path)->assertOk()->assertSee('Rezultati 2026/27')->assertSee('06.12.2026')
                    ->assertDontSee('Rezultati 2027/28')->assertDontSee('noindex, follow')
                    ->assertSee('rel="canonical" href="'.url($path).'"', false);
                $this->assertSame(1, substr_count($this->get('/sitemap-leagues.xml')->assertOk()->getContent(), $path));
            }
            DB::table('fixtures')->where('id', $next)->update(['status_short' => 'AET']);
            Livewire::flushState();
            $this->get($path)->assertOk()->assertSee('Rezultati 2027/28')->assertDontSee('06.12.2026');
            $this->get('/sitemap-leagues.xml')->assertOk()->assertSee($path, false);
        }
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

    public function test_additional_rankings_preserve_the_original_deadline_and_hide_missing_metrics(): void
    {
        $disk = \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Sleep::fake();
        DB::statement('ALTER TABLE leagues ADD COLUMN country TEXT');
        $maps = ['prva-liga-srbija' => 287, 'first-nl-hrvatska' => 211, 'hnl-2' => 946,
            'prva-liga-fbih' => 316, 'prva-liga-rs' => 317, 'konferencijska-liga' => 848,
            'snl' => 373, 'prva-liga-crne-gore' => 355, 'superliga-kosova' => 664, 'prva-liga-makedonije' => 371];
        $this->assertEqualsCanonicalizing(\App\Support\SitemapLeaguePolicy::SLUGS, \App\Support\ScorerBoards::SLUGS);
        foreach ($maps as $slug => $id) {
            $this->assertSame($id, \App\Support\LeagueRoute::id($slug));
            DB::table('leagues')->insert(['api_league_id' => $id, 'name' => $slug,
                'country' => \App\Support\LeagueRoute::regional($slug)['country'] ?? 'World']);
        }
        DB::table('leagues')->where('api_league_id', 373)->update(['country' => 'Bulgaria']);
        $this->assertArrayNotHasKey('snl', \App\Support\ScorerBoards::leagues());
        DB::table('leagues')->where('api_league_id', 373)->update(['country' => 'Slovenia']);
        $deadline = (string) now()->addHours(70)->timestamp;
        $disk->put('scorer-boards/next-run', $deadline);
        $quota = $this->mock(\App\Contracts\ApiFootballQuotaStore::class);
        $quota->shouldReceive('reserve')->with('scorers', 'SyncTopScorers')->andReturn(['allowed' => true]);
        $quota->shouldReceive('record');
        Http::fake(function ($request) {
            $id = (int) $request['league'];
            $assists = str_contains($request->url(), 'topassists');
            $rows = $id === 316 || ($id === 317 && $assists) ? [] : [[
                'player' => ['id' => 1, 'name' => "Player $id"],
                'statistics' => [['league' => ['id' => $id, 'season' => 2026],
                    'team' => ['name' => "Club $id"], 'goals' => ['total' => 7, 'assists' => 4]]],
            ]];
            return Http::response(['parameters' => ['league' => $id, 'season' => 2026],
                'errors' => [], 'results' => count($rows), 'response' => $rows]);
        });
        config(['api_football.budgets.scorers' => 20]);
        $this->artisan('sync:top-scorers')->assertSuccessful();
        Http::assertNothingSent();
        config(['api_football.budgets.scorers' => 40]);
        $this->artisan('sync:top-scorers')->assertSuccessful();
        Http::assertSentCount(20);
        $this->assertSame($deadline, $disk->get('scorer-boards/next-run'));
        $this->assertSame((string) now()->addHours(72)->timestamp, $disk->get('scorer-boards/next-run-additional'));
        $this->get('/strijelci?liga=snl&prikaz=assists')->assertOk()->assertSee('Player 373')->assertSee('Asistencije')
            ->assertDontSee('liga=prva-liga-fbih');
        $this->get('/liga/snl/strijelci')->assertOk()->assertSee('Player 373')->assertSee('prikaz=assists');
        $short = $this->get('/liga/prva-liga-rs/strijelci')->assertOk()->assertSee('Player 317')
            ->assertSee('Podaci su djelomični')->assertDontSee('prikaz=assists');
        $this->assertCount(3, $this->xpath($short->getContent())->query('//main//thead/tr/th'));
        $this->get('/strijelci?liga=prva-liga-rs')->assertSee('Podaci su djelomični');
        $this->assertFalse(\App\Support\ScorerBoards::isPartial(['rows' => array_fill(0, 20, [])]));
        $this->get('/sitemap-leagues.xml')->assertSee('/liga/snl/strijelci')->assertDontSee('/liga/prva-liga-fbih/strijelci');
        $this->travel(70)->hours();
        $this->artisan('sync:top-scorers')->assertSuccessful();
        Http::assertSentCount(22);
        $this->travel(2)->hours();
        $this->artisan('sync:top-scorers')->assertSuccessful();
        Http::assertSentCount(42);
    }

    public function test_scorer_overview_and_capped_refresh(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Sleep::fake();
        $this->travelTo(Carbon::parse('2026-12-03 15:15 UTC'));
        $this->get('/strijelci')->assertOk()->assertSee('noindex, follow')->assertDontSee('06:00');
        $this->fixture(2026, '2026-11-29 17:00:00', 'FT');
        $this->get('/strijelci')->assertSee('noindex, follow')->assertDontSee('Dion Drena Beljo');
        $this->get('/sitemap-leagues.xml')->assertDontSee('/liga/hnl/strijelci');
        DB::table('leagues')->insert(['id' => 806, 'api_league_id' => 39, 'name' => 'Premier League', 'current_season' => 2025]);
        $quota = $this->mock(\App\Contracts\ApiFootballQuotaStore::class);
        $quota->shouldReceive('reserve')->with('scorers', 'SyncTopScorers')->andReturn(['allowed' => true]);
        $quota->shouldReceive('record');
        $item = static fn ($id, $player) => ['player' => ['id' => $player, 'name' => 'Player '.$player],
            'statistics' => [['league' => ['id' => $id, 'season' => 2026], 'team' => ['name' => 'Team '.$id],
                'goals' => ['total' => 4, 'assists' => 2]]]];
        $response = static fn ($id) => ['parameters' => ['league' => $id, 'season' => 2026], 'errors' => [],
            'results' => 2, 'response' => [$item($id, 1), $item($id, 2)]];
        Http::fakeSequence()->push($response(210))->push($response(39))->push($response(210))->push($response(39))
            ->push([], 503)->push($response(210))->push($response(39));
        config(['api_football.budgets.scorers' => 0, 'api_football.retry_base_ms' => 0]);
        $this->artisan('sync:top-scorers')->assertSuccessful();
        Http::assertNothingSent();
        config(['api_football.budgets.scorers' => 20]);
        $this->artisan('sync:top-scorers')->assertSuccessful();
        Http::assertSentCount(4);
        $this->get('/strijelci')->assertSee('Player 1')->assertSee('Team 210')->assertSee('liga=premier-league')
            ->assertDontSee('prikaz=verified')->assertDontSee('Cijela lista HNS-a')->assertDontSee('Dion Drena Beljo');
        $this->get('/strijelci?liga=hnl&prikaz=verified')->assertSee('Player 1')->assertDontSee('Dion Drena Beljo');
        $this->get('/strijelci?liga=premier-league&prikaz=assists')->assertSee('Player 1')->assertSee('Team 39')
            ->assertSee('Asistencije')->assertDontSee('Dion Drena Beljo')
            ->assertDontSee('API-Football')->assertDontSee('Preuzeto')->assertDontSee('Broj prikazanih igrača');
        $this->get('/strijelci?liga=hnl&prikaz=goals')->assertSee('Strijelci')->assertDontSee('API-Football');
        $this->get('/liga/premier-league/strijelci')->assertOk()->assertSee('2026/27')->assertSee('Player 2')
            ->assertDontSee('API-Football')->assertDontSee('Preuzeto')->assertDontSee('Broj prikazanih igrača');
        $this->get('/sitemap-leagues.xml')->assertSee('/liga/premier-league/strijelci')->assertSee('/strijelci</loc>', false);
        foreach (['/liga/hnl', '/liga/hnl/raspored'] as $path) {
            $this->get($path)->assertOk()->assertSee('/liga/hnl/strijelci');
        }
        $this->get('/sitemap-leagues.xml')->assertSee('/liga/hnl/strijelci');
        $page = $this->get('/liga/hnl/strijelci')->assertOk()->assertSee('Player 2')->assertDontSee('Dion Drena Beljo');
        $this->assertCount(2, $this->xpath($page->getContent())->query('//main//tbody/tr'));
        $class = \App\Support\ScorerBoards::class;
        $before = $class::read('premier-league', 2026);
        $this->assertSame([1, 1], array_column($before['rows'], 'rank'));
        foreach ([[], [$item(39, 1)], [$item(210, 1)], [$item(39, 1), $item(39, 1)]] as $invalid) {
            $this->assertFalse($class::publish('premier-league', 2026, 'goals', $invalid));
        }
        $this->assertFalse($class::publish('premier-league', 2025, 'goals', [$item(39, 1)]));
        $this->travel(71)->hours();
        $this->artisan('sync:top-scorers')->assertSuccessful();
        Http::assertSentCount(4);
        $this->travel(1)->hours();
        config(['api_football.budgets.scorers' => 2]);
        $this->artisan('sync:top-scorers')->assertFailed();
        Http::assertSentCount(6);
        $this->assertSame($before, $class::read('premier-league', 2026));
        $this->travelTo(Carbon::parse('2027-01-25 12:00 UTC'));
        $this->get('/strijelci')->assertSee('Player 1');
        $this->travelTo(Carbon::parse('2027-08-01 12:00 UTC'));
        $this->get('/strijelci')->assertSee('noindex, follow')->assertDontSee('Player 1')->assertDontSee('Dion Drena Beljo');
    }

    public function test_hnl_goals_between_rankings_are_recomputed_only_from_reconciled_later_finals(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        DB::statement('CREATE TABLE fixture_events (id INTEGER PRIMARY KEY, fixture_id INTEGER, team_id INTEGER, player_name TEXT, type TEXT, detail TEXT)');
        DB::table('teams')->where('id', 2)->update(['name' => 'Dinamo Zagreb']);
        $boards = \App\Support\ScorerBoards::class;
        $path = $boards::path('2026/hnl-goals.json');
        \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($path));
        $base = ['fetched' => '2026-11-29T16:15:02Z', 'rows' => [
            ['rank' => 1, 'name' => 'Other', 'club' => 'Rijeka', 'value' => 15],
            ['rank' => 2, 'name' => 'D. Beljo', 'club' => 'Dinamo Zagreb', 'value' => 14],
        ]];
        file_put_contents($path, json_encode($base));
        foreach ([['28', 'FT'], ['29', 'FT'], ['30', 'LIVE']] as [$day, $status]) {
            $id = $this->fixture(2026, "2026-11-$day 17:00:00", $status);
            DB::table('fixture_scores')->insert(['fixture_id' => $id, 'goals_home' => 0, 'goals_away' => 3]);
            foreach (['Normal Goal', 'Penalty', 'Own Goal', 'Missed Penalty'] as $detail) {
                DB::table('fixture_events')->insert(['fixture_id' => $id, 'team_id' => 2,
                    'player_name' => 'Dion Drena Beljo', 'type' => 'Goal', 'detail' => $detail]);
            }
        }
        foreach (['/liga/hnl/strijelci', '/strijelci'] as $url) {
            $this->get($url)->assertOk()->assertSee('Privremeni pregled')->assertSeeInOrder(['D. Beljo', '>16<', 'Other'], false);
        }
        $this->assertSame($base, $boards::read('hnl', 2026));
        DB::table('fixture_scores')->update(['goals_away' => 4]);
        $pending = $boards::displayGoals('hnl', 2026);
        $this->assertTrue($pending['pendingGoals']);
        $this->assertSame(14, $pending['rows'][1]['value']);
        DB::table('fixture_scores')->update(['goals_away' => 3]);
        $base['fetched'] = '2026-11-30T12:00:00Z';
        $base['rows'][1]['value'] = 16;
        file_put_contents($path, json_encode($base));
        $this->assertSame($base, $boards::displayGoals('hnl', 2026));
    }

    public function test_club_summary_uses_confirmed_current_hnl_fixtures_and_keeps_all_competitions(): void
    {
        $this->standing(2026, 2, [2, 14, 10, 1, 3, 26, 14, 12, 31]);
        $this->standing(2026, 1, [3, 14, 8, 2, 4, 22, 10, 12, 26]);
        foreach (range(20, 25) as $day) {
            $this->score($this->fixture(2026, "2026-11-$day 17:00:00", 'FT'), 0, $day - 20);
        }
        $this->score($this->fixture(2025, '2026-05-01 12:00:00', 'FT'), 9, 9);
        $this->fixture(2026, '2026-11-26 17:00:00', 'NS');
        $this->fixture(2026, '2026-11-27 17:00:00', 'TBD');
        $this->fixture(2026, '2026-11-28 17:00:00', 'FT'); // Score still missing.
        $this->fixture(2026, '2026-12-01 17:00:00', 'TBD');
        $this->fixture(2026, '2026-12-02 17:00:00', 'PST');
        $next = $this->fixture(2026, '2026-12-03 17:00:00', 'NS');
        DB::table('leagues')->insert(['id' => 6, 'api_league_id' => 212, 'name' => 'Kup Hrvatske']);
        $cup = $this->fixture(2026, '2026-11-29 17:00:00', 'FT');
        DB::table('fixtures')->where('id', $cup)->update(['league_id' => 6]);
        $this->score($cup, 2, 3);

        $html = $this->get('/tim/dinamo')->assertOk()->assertSee('Kup Hrvatske')->getContent();
        $x = $this->xpath($html);
        $summary = '//section[@aria-labelledby="hnl-klub"]';
        $this->assertStringContainsString('2. mjesto · Bodovi 31 · Odigrano 14', $x->evaluate("string($summary)"));
        $this->assertSame(url('/utakmica/'.$next), $x->evaluate("string($summary//a[contains(@href, '/utakmica/$next')]/@href)"));
        $this->assertSame('2026-12-03T18:00:00+01:00', $x->evaluate("string($summary//time/@datetime)"));
        $this->assertSame(url('/liga/hnl').'#tablica-2026-27', $x->evaluate("string($summary//a[contains(@href, 'tablica-')]/@href)"));
        $scores = iterator_to_array($x->query("$summary//li//strong"), false);
        $this->assertSame(['0–5', '0–4', '0–3', '0–2', '0–1'], array_map(fn ($node) => $node->textContent, $scores));
        $this->assertCount(5, $x->query("$summary//li/a[starts-with(@href, '/utakmica/')]"));

        DB::table('fixtures')->where('id', $next)->update(['status_short' => 'FT', 'kick_off' => '2026-11-30 12:00:00']);
        $this->score($next, 1, 2);
        Livewire::flushState();
        $this->get('/tim/dinamo')->assertOk()->assertSee('Trenutačno nema potvrđene sljedeće utakmice HNL-a.');
        $schedule = Livewire::test(TeamPage::class, ['slug' => 'dinamo'])->call('setTab', 'upcoming')->get('upcoming');
        $this->assertSame(['TBD'], array_column($schedule, 'status_short'));
        Http::assertNothingSent();
    }

    public function test_hnl_venue_views_and_archive_render_from_the_stored_season(): void
    {
        $this->score($this->fixture(2026, '2026-11-28 17:00:00', 'FT'), 2, 0);
        $this->score($this->fixture(2026, '2026-11-29 17:00:00', 'FT'), 0, 1);
        $this->fixture(2026, '2026-12-03 17:00:00', 'NS');
        $this->standing(2026, 1, [1, 2, 1, 0, 1, 2, 1, 1, 3]);
        $this->standing(2026, 2, [2, 2, 1, 0, 1, 1, 2, -1, 3]);
        $this->standing(2025, 2, [1, 36, 25, 5, 6, 60, 20, 40, 80]);

        foreach ([
            ['', '2026-27', 'Rijeka', '2', '3'],
            ['?poredak=domaci', '2026-27', 'Rijeka', '2', '3'],
            ['?poredak=gosti', '2026-27', 'Dinamo', '2', '3'],
            ['?sezona=2025', '2025-26', 'Dinamo', '36', '80'],
        ] as [$query, $section, $first, $played, $points]) {
            Livewire::flushState();
            $html = $this->get('/liga/hnl'.$query)->assertOk()->getContent();
            $x = $this->xpath($html);
            $summary = "//section[@aria-label='Pregled lige']";
            $this->assertSame($query === '' ? 1 : 0, $x->query($summary)->length);
            if ($query === '') {
                $this->assertStringContainsString('0–1', $x->evaluate("string($summary)"));
                $this->assertStringContainsString('03.12. 18:00', $x->evaluate("string($summary)"));
                $this->assertStringNotContainsString('vodi na tablici', $x->evaluate("string($summary)"));
            }
            $row = "(//section[@id='tablica-$section']//tbody/tr)[1]";
            $this->assertSame($first, trim($x->evaluate("string($row/th)")));
            $this->assertSame($played, trim($x->evaluate("string($row/td[2])")));
            $this->assertSame($points, trim($x->evaluate("string($row/td[6])")));
            $this->assertSame(url('/liga/hnl'.($section === '2025-26' ? $query : '')), $x->evaluate('string(//link[@rel="canonical"]/@href)'));
        }

        Livewire::flushState();
        $this->get('/liga/hnl')->assertOk()->assertSee('?sezona=2025#tablica-2025-26', false);
        $this->fixture(2026, '2026-11-30 18:00:00', 'NS');
        $archive = $this->get('/liga/hnl?sezona=2025')->assertOk()
            ->assertSee('<h1>SuperSport HNL Tablica 2025/26</h1>', false)
            ->assertSee('name="description" content="SuperSport HNL 2025/26', false)
            ->assertDontSee('SportsEvent')->getContent();
        $json = $this->xpath($archive)->evaluate('string(//script[@type="application/ld+json" and contains(., "BreadcrumbList")])');
        $crumb = json_decode($json, true, 512, JSON_THROW_ON_ERROR)['itemListElement'][2];
        $this->assertSame('Arhiva 2025/26', $crumb['name']);
        $this->assertSame(url('/liga/hnl?sezona=2025'), $crumb['item']);
        DB::table('fixture_scores')->where('away_fulltime', 1)->delete();
        Livewire::flushState();
        $this->get('/liga/hnl?poredak=gosti')->assertOk()->assertSee('dok se rezultati ne usklade s ukupnom tablicom');
        Http::assertNothingSent();
    }
}
