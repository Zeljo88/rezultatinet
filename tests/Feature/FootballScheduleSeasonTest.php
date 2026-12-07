<?php

namespace Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\IsolatedSchemaTestCase;

class FootballScheduleSeasonTest extends IsolatedSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(Carbon::parse('2026-11-30 13:00 UTC'));
        config(['app.key' => str_repeat('a', 32)]);
        Http::preventStrayRequests();

        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER, name TEXT, current_season INTEGER)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, name TEXT, slug TEXT)');
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, league_id INTEGER, season INTEGER, round TEXT, kick_off TEXT, status_short TEXT, status_long TEXT, home_team_id INTEGER, away_team_id INTEGER)');
        DB::statement('CREATE TABLE fixture_scores (id INTEGER PRIMARY KEY, fixture_id INTEGER, home_fulltime INTEGER, away_fulltime INTEGER)');
        DB::statement('CREATE TABLE player_stats (id INTEGER PRIMARY KEY, league_id INTEGER, season TEXT, goals INTEGER)');
        DB::table('leagues')->insert([
            ['id' => 1, 'api_league_id' => 39, 'name' => 'Premier League', 'current_season' => 2025],
            ['id' => 2, 'api_league_id' => 316, 'name' => 'Prva Liga FBiH', 'current_season' => 2025],
        ]);
        DB::table('teams')->insert([
            ['id' => 1, 'name' => 'Domaći klub', 'slug' => 'domaci-klub'],
            ['id' => 2, 'name' => 'Gostujući klub', 'slug' => 'gostujuci-klub'],
        ]);
    }

    public function test_future_only_rows_do_not_establish_a_season(): void
    {
        $this->fixture(1, 2026, '2026-12-01 17:00:00', 'NS');
        $this->fixture(1, 2026, '2026-12-02 17:00:00', 'TBD');

        $this->get('/liga/premier-league/raspored')->assertOk()
            ->assertSee('<title>Premier League Raspored — Dostupnost podataka | rezultati.net</title>', false)
            ->assertSee('Podaci za aktualnu sezonu još nisu potvrđeni.')
            ->assertDontSee('2025/26')->assertDontSee('2026/27')->assertDontSee('/utakmica/', false);
        Http::assertNothingSent();
    }

    public function test_current_results_replace_the_old_pointer_and_scope_both_lists_to_one_season(): void
    {
        $this->fixture(1, 2025, '2026-11-30 11:00:00', 'FT');
        $played = $this->fixture(1, 2026, '2026-11-29 17:00:00', 'FT');
        $this->fixture(1, 2026, '2026-12-01 17:00:00', 'NS');
        $this->fixture(1, 2025, '2026-12-04 17:00:00', 'NS');
        $this->fixture(1, 2027, '2026-12-06 17:00:00', 'NS');
        $this->fixture(1, 2027, '2026-11-25 17:00:00', 'NS');
        DB::table('fixture_scores')->insert(['fixture_id' => $played, 'home_fulltime' => 3, 'away_fulltime' => 2]);

        $response = $this->get('/liga/premier-league/raspored')->assertOk()
            ->assertSee('Premier League Raspored 2026/27')
            ->assertSee('<title>Premier League 2026/27 Raspored', false)
            ->assertSee('name="description" content="Premier League 2026/27.', false)
            ->assertSee('/utakmica/domaci-klub-vs-gostujuci-klub-29-11-2026', false)
            ->assertSee('/utakmica/domaci-klub-vs-gostujuci-klub-01-12-2026', false)
            ->assertDontSee('2025/26')->assertDontSee('2027/28')->assertDontSee('Arhivski rezultati');
        $this->assertSame(2, substr_count($response->getContent(), 'href="/utakmica/'));
        Http::assertNothingSent();
    }

    public function test_archived_results_remain_accessible_without_promoting_a_future_season(): void
    {
        $this->fixture(2, 2024, '2025-05-21 10:00:00', 'FT');
        $this->fixture(2, 2025, '2026-05-22 10:00:00', 'FT');
        $this->fixture(2, 2026, '2026-12-01 17:00:00', 'NS');

        $this->get('/liga/prva-liga-fbih/raspored')->assertOk()
            ->assertSee('Raspored 2025/26')->assertSee('Arhivski rezultati')
            ->assertSee('<title>Prva liga FBiH 2025/26 Raspored — Arhiva rezultata', false)
            ->assertSee('name="description" content="Prva liga FBiH 2025/26. Dostupni arhivski rezultati', false)
            ->assertSee('<h1>Prva liga FBiH Raspored 2025/26</h1>', false)
            ->assertSee('/utakmica/domaci-klub-vs-gostujuci-klub-22-05-2026', false)
            ->assertDontSee('21.05.2025')->assertDontSee('01.12.2026')->assertDontSee('Sljedeće utakmice');
        Http::assertNothingSent();
    }

    public function test_long_schedule_keeps_every_match_link_in_chronological_month_groups(): void
    {
        $this->fixture(1, 2026, '2026-11-28 14:00:00', 'FT');
        foreach (range(1, 22) as $day) {
            $this->fixture(1, 2026, now()->addDays($day * 2)->toDateTimeString(), 'NS');
        }
        $page = $this->get('/liga/premier-league/raspored')->assertOk()
            ->assertSeeInOrder(['12.2026.', '01.2027.'], false)->assertDontSee('13-01-2027');
        $next = $this->get('/liga/premier-league/raspored?kolo=mjesec-2027-01')->assertOk()
            ->assertSee('/utakmica/domaci-klub-vs-gostujuci-klub-13-01-2027', false);
        // Both unnumbered month pages keep a separate preview of the single final.
        $links = [];
        foreach ([$page, $next] as $response) {
            $doc = new \DOMDocument();
            $doc->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
            foreach ((new \DOMXPath($doc))->query('//section[1]//a[@class="league-match"]') as $link) {
                $links[] = $link->getAttribute('href');
            }
        }
        $this->assertCount(22, $links);
        $this->assertCount(22, array_unique($links));
        Http::assertNothingSent();
    }

    public function test_round_fragments_match_direct_pages_without_layout_or_shared_cache(): void
    {
        $base = '/liga/premier-league/raspored';
        foreach ([12, 13, 14, 15] as $round) {
            $date = now()->addDays($round - 13)->subHour();
            $id = $this->fixture(1, 2026, $date->toDateTimeString(), $round < 14 ? 'FT' : 'NS');
            DB::table('fixtures')->where('id', $id)->update(['round' => 'Regular Season - '.$round]);
        }
        foreach (['', '?kolo=15', '?prikaz=rezultati', '?prikaz=rezultati&kolo=12'] as $query) {
            $url = $base.$query;
            $fragment = $url.($query ? '&' : '?').'_round=1';
            $direct = $this->get($url)->assertOk()->assertSee('data-round-schema', false)->getContent();
            $response = $this->getJson($fragment)->assertOk()->assertHeader('X-Robots-Tag', 'noindex');
            $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
            $this->assertStringContainsString('Accept', $response->headers->get('Vary'));
            $data = $response->json();
            $this->assertStringContainsString(trim($data['html']), $direct);
            $this->assertStringNotContainsString('<html', $data['html']);
            $this->assertStringNotContainsString('_round=', $data['html']);
            $this->assertSame(url($url), $data['meta']['canonicalUrl']);
            $this->assertStringContainsString('<title>'.e($data['meta']['metaTitle']).'</title>', $direct);
            $this->assertSame(url($url), json_decode($data['meta']['schemaBlocks'][0], true)['itemListElement'][2]['item']);
            $this->get($fragment)->assertRedirect($url);
        }
        $this->getJson($base.'?kolo=999&_round=1')->assertNotFound();
        $this->get($base)->assertDontSee('data-round-page wire:id=', false)
            ->assertSee('href="'.$base.'?kolo=15"', false);
        $this->getJson($base.'?kolo=12&_round=1')->assertRedirect($base.'?prikaz=rezultati&kolo=12');
        $this->getJson($base.'?_round=1')->assertJsonPath('meta.canonicalUrl', url($base));
        Http::assertNothingSent();
    }

    public function test_schedule_pages_follow_pending_rounds_and_finished_bookmarks_lead_to_results(): void
    {
        $path = '/liga/premier-league/raspored';
        $add = function ($round, $kickoff, $status) {
            $id = $this->fixture(1, 2026, $kickoff, $status);
            DB::table('fixtures')->where('id', $id)->update(['round' => 'Regular Season - '.$round]);
            return $id;
        };
        $add(14, '2026-11-27 12:00:00', 'FT');
        $add(14, '2026-11-28 12:00:00', 'PST');
        $live = $add(14, '2026-11-30 12:00:00', '2H');
        DB::table('fixture_scores')->insert(['fixture_id' => $live, 'home_fulltime' => 2, 'away_fulltime' => 1]);
        $add(8, '2026-12-02 12:00:00', 'NS');
        $add(15, '2026-12-05 12:00:00', 'NS');
        $add(16, '2026-12-12 12:00:00', 'TBD');
        $add(4, '2026-11-01 12:00:00', 'NS');
        $this->get($path)->assertOk()->assertSee('<summary>14. kolo</summary>', false)
            ->assertSeeInOrder(['Utakmice kola', 'U tijeku', 'Kraj', 'Odgođeno'])->assertSee('<b>2</b>', false)
            ->assertSee('?kolo=8')->assertSee('?kolo=15')->assertDontSee('?kolo=4')->assertDontSee('05.12.2026');
        $this->get($path.'?kolo=15')->assertOk()->assertSee('Raspored 2026/27 · 15. kolo')
            ->assertSee('rel="canonical" href="'.url($path.'?kolo=15').'"', false)
            ->assertSee('05.12.2026')->assertDontSee('U tijeku')->assertDontSee('02.12.2026');
        $this->get($path.'?kolo=16')->assertOk()->assertSee('Satnica nije potvrđena');
        foreach (['999', '', '15&stranica=1'] as $invalid) {
            $this->get($path.'?kolo='.$invalid)->assertNotFound();
        }
        DB::table('fixtures')->where('id', $live)->update(['status_short' => 'FT']);
        $this->get($path)->assertOk()->assertSee('<summary>8. kolo</summary>', false)->assertDontSee('?kolo=14');
        $this->get($path.'?kolo=14')->assertRedirect($path.'?prikaz=rezultati&kolo=14');
        $this->get($path.'?prikaz=rezultati&kolo=14')->assertOk()->assertSee('27.11.2026');
        Http::assertNothingSent();
    }

    public function test_results_show_one_whole_round_with_stable_links_and_a_sensible_default(): void
    {
        $path = '/liga/premier-league/raspored?prikaz=rezultati';
        $add = function ($round, $date, $status = 'FT') {
            $id = $this->fixture(1, 2026, $date.' 14:00:00', $status);
            DB::table('fixtures')->where('id', $id)->update(['round' => $round]);
        };
        $add('Regular Season - 14', '2026-11-26');
        $add('Regular Season - 14', '2026-11-27', 'PEN');
        $add('Regular Season - 14', '2026-11-28', 'NS');
        $add('Regular Season - 23', '2026-10-10');
        $add('Regular Season - 2', '2026-08-10');
        $add('Regular Season - 2', '2026-11-29');
        foreach (range(1, 31) as $i) {
            $add('Regular Season - 13', '2026-11-18');
        }
        $add('League Stage - 2', '2026-08-02');
        $add(null, '2026-08-01');
        $first = $this->get($path)->assertOk()->assertSee('<summary>14. kolo</summary>', false)
            ->assertSee('26.11.2026')->assertSee('Penali')->assertDontSee('29.11.2026')
            ->assertSee('kolo=13')->assertSee('kolo=23')->assertSee('Ligaška faza · 2. kolo');
        $this->assertSame(2, substr_count($first->getContent(), 'class="league-match"'));
        $older = $this->get($path.'&kolo=13')->assertOk()->assertSee('Rezultati 2026/27 · 13. kolo')
            ->assertSee('prikaz=rezultati&amp;kolo=13', false)->assertDontSee('26.11.2026');
        $this->assertSame(31, substr_count($older->getContent(), 'class="league-match"'));
        $this->get($path.'&kolo=2')->assertOk()->assertSee('10.08.2026')->assertSee('29.11.2026')->assertDontSee('02.08.2026');
        $this->get($path.'&kolo=faza-League%20Stage-2')->assertOk()->assertSee('02.08.2026')->assertDontSee('10.08.2026');
        $this->get($path.'&kolo=ostalo-1')->assertOk()->assertSee('01.08.2026');
        $this->get($path.'&stranica=2')->assertOk();
        foreach (['', '999', '14&stranica=2'] as $invalid) {
            $this->get($path.'&kolo='.$invalid)->assertNotFound();
        }
        Http::assertNothingSent();
    }

    public function test_results_navigation_pages_through_one_season_without_scheduled_matches(): void
    {
        $base = '/liga/premier-league/raspored';
        $results = $base.'?prikaz=rezultati';
        foreach (range(0, 30) as $day) {
            $this->fixture(1, 2026, now()->subDays($day + 1)->toDateTimeString(), ['FT', 'AET', 'PEN'][$day % 3]);
        }
        $this->fixture(1, 2025, '2026-11-30 10:00:00', 'FT');
        $this->fixture(1, 2026, '2026-12-01 17:00:00', 'NS');
        $this->get($base)->assertOk()->assertSee('href="'.$results.'"', false)->assertSee('Sljedeće utakmice');
        $first = $this->get($results)->assertOk()->assertSee('Stariji rezultati')
            ->assertSee('Produžeci')->assertSee('Penali')->assertDontSee('Sljedeće utakmice')
            ->assertDontSee('30.11.2026')->assertDontSee('29.10.2026')->assertDontSee('30.10.2026');
        $second = $this->get($results.'&stranica=2')->assertOk()->assertSee('Noviji rezultati')
            ->assertSee('<h1>Premier League Rezultati 2026/27 · Stranica 2</h1>', false)
            ->assertSee('30.10.2026')->assertDontSee('Stariji rezultati')
            ->assertSee('prikaz=rezultati&amp;stranica=2', false);
        $this->assertSame(30, substr_count($first->getContent(), 'class="league-match"'));
        $this->assertSame(1, substr_count($second->getContent(), 'class="league-match"'));
        foreach (['0', '3', '999999999999999999999'] as $invalid) {
            $this->get($results.'&stranica='.$invalid)->assertNotFound();
        }
        Http::assertNothingSent();
    }

    public function test_empty_schedule_keeps_a_short_sample_and_links_to_all_results_until_games_resume(): void
    {
        foreach (range(1, 8) as $day) {
            $this->fixture(1, 2026, now()->subDays($day)->toDateTimeString(), 'FT');
        }
        $path = '/liga/premier-league/raspored';
        $sample = $this->get($path)->assertOk()->assertSee('Svi dostupni rezultati')
            ->assertSee('href="'.$path.'?prikaz=rezultati"', false);
        $this->assertSame(5, substr_count($sample->getContent(), 'class="league-match"'));
        $full = $this->get($path.'?prikaz=rezultati')->assertOk()->assertDontSee('Svi dostupni rezultati');
        $this->assertSame(8, substr_count($full->getContent(), 'class="league-match"'));
        $this->fixture(1, 2026, now()->addDay()->toDateTimeString(), 'NS');
        $active = $this->get($path)->assertOk()->assertSee('Svi dostupni rezultati');
        $this->assertSame(6, substr_count($active->getContent(), 'class="league-match"'));
    }

    private function fixture(int $leagueId, int $season, string $kickoff, string $status): int
    {
        return DB::table('fixtures')->insertGetId([
            'league_id' => $leagueId, 'season' => $season, 'kick_off' => $kickoff, 'status_short' => $status,
            'home_team_id' => 1, 'away_team_id' => 2,
        ]);
    }
}
