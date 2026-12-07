<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Support\MatchRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\IsolatedSchemaTestCase;

class RecoveredFixturePagesTest extends IsolatedSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutExceptionHandling();
        $this->travelTo(Carbon::parse('2026-12-05 10:00 UTC'));
        config(['app.key' => str_repeat('a', 32)]);
        Http::preventStrayRequests();
        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER, name TEXT, country TEXT, current_season INTEGER)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, api_team_id INTEGER, name TEXT, slug TEXT)');
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, api_fixture_id INTEGER, league_id INTEGER, season INTEGER, kick_off TEXT, round TEXT, status_short TEXT, status_long TEXT, home_team_id INTEGER, away_team_id INTEGER, updated_at TEXT)');
        DB::statement('CREATE TABLE fixture_scores (id INTEGER PRIMARY KEY, fixture_id INTEGER, goals_home INTEGER, goals_away INTEGER, home_fulltime INTEGER, away_fulltime INTEGER)');
        DB::statement('CREATE TABLE fixture_events (id INTEGER PRIMARY KEY, fixture_id INTEGER)');
        DB::statement('CREATE TABLE fixture_lineups (id INTEGER PRIMARY KEY, fixture_id INTEGER, team_side TEXT)');
        DB::statement('CREATE TABLE fixture_polls (id INTEGER PRIMARY KEY, fixture_id INTEGER, vote TEXT, voter_ip TEXT)');
        DB::statement('CREATE TABLE standings (id INTEGER PRIMARY KEY, league_id INTEGER, season INTEGER, team_id INTEGER, rank INTEGER, points INTEGER, played INTEGER, updated_at TEXT)');
        DB::statement('CREATE TABLE player_stats (id INTEGER PRIMARY KEY, league_id INTEGER, season TEXT, goals INTEGER, assists INTEGER)');
        foreach ([316, 317] as $id) {
            DB::table('leagues')->insert(['id' => $id, 'api_league_id' => $id, 'name' => 'Liga '.$id, 'current_season' => 2025]);
        }
        foreach (['leotar', 'omarska', 'bratstvo', 'posusje'] as $i => $slug) {
            DB::table('teams')->insert(['id' => $i + 1, 'name' => ucfirst($slug), 'slug' => $slug]);
        }
    }

    private function fixture(int $id, int $league, string $kickoff, string $status = 'NS', int $season = 2026): int
    {
        return DB::table('fixtures')->insertGetId([
            'api_fixture_id' => $id, 'league_id' => $league, 'season' => $season, 'kick_off' => $kickoff,
            'round' => $league === 317 ? 'RS - 17' : 'FBiH - 1', 'status_short' => $status,
            'home_team_id' => $league === 317 ? 1 : 3, 'away_team_id' => $league === 317 ? 2 : 4,
            'updated_at' => now(),
        ]);
    }

    public function test_match_context_links_the_exact_round_and_only_verified_current_competition_data(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $board = \App\Support\ScorerBoards::path('2026/prva-liga-rs-goals.json');
        \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($board));
        file_put_contents($board, json_encode(['fetched' => now()->toIso8601String(), 'rows' => [
            ['club' => 'Leotar', 'name' => 'Verified scorer', 'value' => 8],
            ['club' => 'Other', 'name' => 'Unrelated scorer', 'value' => 5],
        ]]));
        foreach (range(1, 14) as $i) {
            DB::table('standings')->insert(['league_id' => 317, 'season' => 2026,
                'team_id' => $i, 'rank' => $i, 'points' => 33 - $i, 'played' => 17]);
        }
        $old = $this->fixture(210, 317, '2025-11-01 15:00:00', 'FT', 2025);
        $previous = $this->fixture(211, 317, '2026-11-20 15:00:00', 'FT');
        DB::table('fixtures')->where('id', $previous)->update(['home_team_id' => 2, 'away_team_id' => 1]);
        $match = $this->fixture(212, 317, '2026-11-27 15:00:00', 'FT');
        $later = $this->fixture(213, 317, '2026-12-02 15:00:00', 'FT');
        $this->fixture(214, 317, '2026-12-03 15:00:00', 'FT'); // Missing scores.
        $this->fixture(215, 317, '2026-12-06 15:00:00', 'PST');
        $next = $this->fixture(216, 317, '2026-12-07 15:00:00');
        DB::table('fixtures')->where('id', $next)->update(['round' => 'RS - 18']);
        foreach ([$old, $previous, $match, $later] as $id) {
            DB::table('fixture_scores')->insert(['fixture_id' => $id, 'goals_home' => 0, 'goals_away' => 2]);
        }

        $path = '/utakmica/leotar-vs-omarska-27-11-2026';
        $this->get($path)->assertOk()
            ->assertSee('prikaz=rezultati&amp;kolo=17', false)
            ->assertSee('1. mjesto · Bodovi 32 · Odigrano 17')
            ->assertSee('Verified scorer')->assertDontSee('Unrelated scorer')
            ->assertSee('data-match-previous href="/utakmica/omarska-vs-leotar-20-11-2026"', false)
            ->assertSee('data-match-next href="/utakmica/leotar-vs-omarska-07-12-2026"', false)
            ->assertDontSee('data-match-form href="/utakmica/leotar-vs-omarska-03-12-2026"', false);
        Livewire::test(\App\Livewire\MatchDetail::class, ['slug' => basename($path)])
            ->assertSet('h2h.0.id', $previous)->assertSet('h2h.0.same_home', false)
            ->assertSet('h2h.1.id', $old)->call('setTab', 'h2h')->assertSee('Omarska');
        $this->get('/utakmica/leotar-vs-omarska-01-11-2025')->assertOk()
            ->assertDontSee('data-match-round')->assertDontSee('data-match-standing')->assertDontSee('Verified scorer');

        DB::table('standings')->where('rank', 14)->delete();
        DB::table('teams')->insert(['id' => 99, 'name' => 'Leotar', 'slug' => 'other-leotar']);
        $this->get('/utakmica/leotar-vs-omarska-07-12-2026')->assertOk()
            ->assertSee('/raspored?kolo=18')->assertSee('16:00 po zagrebačkom vremenu')
            ->assertDontSee('data-match-standing')->assertDontSee('Verified scorer')->assertDontSee('data-match-next');
        Http::assertNothingSent();
    }

    public function test_date_only_matches_show_the_day_without_a_placeholder_clock_and_keep_old_links(): void
    {
        DB::table('leagues')->insert(['id'=>287,'api_league_id'=>287,'name'=>'Prva liga Srbije','current_season'=>2026]);
        DB::table('teams')->where('id',3)->update(['slug'=>'loznica']);
        DB::table('teams')->where('id',4)->update(['slug'=>'metalac-gm']);
        $this->fixture(123,287,'2026-12-02 12:00:00','FT');
        $id = $this->fixture(1554241,287,'2026-12-14 00:00:00','TBD');
        DB::table('fixtures')->where('id',$id)->update(['status_long'=>\App\Support\ReviewedFixtures::DATE_ONLY]);
        $this->fixture(124,287,'2026-12-15 00:00:00','TBD');
        $old = '/utakmica/loznica-vs-metalac-gm-05-12-2026';
        $new = '/utakmica/loznica-vs-metalac-gm-14-12-2026';
        $this->get($old)->assertStatus(302)->assertRedirect($new);
        $this->get('/utakmica/'.$id)->assertStatus(302)->assertRedirect($new);
        $this->get($new)->assertOk()->assertSee('14.12.2026. Vrijeme početka još nije potvrđeno.')
            ->assertSee('"startDate": "2026-12-14"', false)->assertDontSee('01:00');
        $this->travelTo(Carbon::parse('2026-12-14 15:00 UTC'));
        $this->assertSame([$id], \App\Support\ReviewedFixtures::upcoming(Fixture::query(), true, now())->pluck('id')->all());
        $this->get('/liga/prva-liga-srbija/raspored')->assertOk()->assertSee($new,false)
            ->assertSee('Satnica nije potvrđena')->assertSee('datetime="2026-12-14"', false)
            ->assertDontSee('2026-12-14T01:00', false)->assertDontSee('>01:00<', false);
        DB::table('fixtures')->where('id',$id)->update(['status_short'=>'FT']);
        $this->get($old)->assertStatus(301)->assertRedirect($new);
    }

    public function test_both_second_tiers_link_every_future_round_in_initial_html_and_offer_official_tables(): void
    {
        foreach ([
            [316, 'fbih', 15, 8, 'https://www.nsfbih.ba/takmicenja/wwin-prva-liga-fbih'],
            [317, 'rs', 9, 7, 'https://fsrs.org/prva-liga?prikaz=tabela'],
        ] as [$league, $slug, $rounds, $size, $official]) {
            $base = '/liga/prva-liga-'.$slug;
            $this->fixture($league, $league, '2026-11-20 12:00:00', 'FT');
            for ($round = 1; $round <= $rounds; $round++) {
                $date = Carbon::parse('2027-03-01 13:00 UTC')->addWeeks($round)->toDateTimeString();
                for ($match = 0; $match < $size; $match++) {
                    $id = $this->fixture($league * 1000 + $round * 10 + $match, $league, $date);
                    DB::table('fixtures')->where('id', $id)->update(['round' => 'Regular Season - '.$round]);
                }
            }
            Livewire::flushState();
            $this->get($base)->assertOk()->assertSee('href="'.$official.'"', false);
            Livewire::flushState();
            $html = $this->get($base.'/raspored')->assertOk()->assertSee('Termini budućih utakmica mogu se promijeniti.')->getContent();
            $doc = new \DOMDocument();
            $doc->loadHTML($html, LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new \DOMXPath($doc);
            $choices = $xpath->query('//nav[@class="result-rounds"]//details//a');
            $this->assertCount($rounds, $choices);
            $links = [];
            foreach ($choices as $choice) {
                $path = $choice->getAttribute('href');
                $page = $this->get($path)->assertOk()->assertSee('rel="canonical" href="'.url($path).'"', false);
                $roundDoc = new \DOMDocument();
                $roundDoc->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
                $matches = (new \DOMXPath($roundDoc))->query('//a[@class="league-match"]');
                $this->assertCount($size, $matches);
                foreach ($matches as $link) {
                    $links[] = $link->getAttribute('href');
                }
            }
            // Identical synthetic pairings at each kickoff exercise the unique numeric fallback.
            $this->assertCount($rounds * $size, array_unique($links));
            $this->assertContains('/utakmica/'.$id, $links);
        }
        Http::assertNothingSent();
    }

    public function test_rs_date_correction_preserves_both_links_and_only_lists_the_corrected_url(): void
    {
        $id = $this->fixture(1609968, 317, '2026-11-21 12:00:00');
        $old = '/utakmica/leotar-vs-omarska-21-11-2026';
        $new = '/utakmica/leotar-vs-omarska-20-11-2026';
        $results = '/liga/prva-liga-rs/raspored?prikaz=rezultati';
        $this->assertTrue(MatchRoute::hasRescheduleAlias(Fixture::findOrFail($id)));
        $this->get($old)->assertOk()->assertSee('Rezultat utakmice još nije potvrđen.');
        $this->get('/utakmica/'.$id)->assertStatus(302)->assertRedirect($old);
        $this->get('/sitemap-matches.xml')->assertDontSee($old)->assertDontSee($new);
        $this->get('/sitemap-leagues.xml')->assertDontSee($results, false);

        DB::table('fixtures')->where('id', $id)->update(['kick_off' => '2026-11-20 12:00:00', 'status_short' => 'FT']);
        DB::table('fixture_scores')->insert(['fixture_id' => $id, 'goals_home' => 4, 'goals_away' => 0]);
        $this->assertFalse(MatchRoute::hasRescheduleAlias(Fixture::findOrFail($id)));
        $this->get($old)->assertStatus(301)->assertRedirect($new);
        $this->get('/utakmica/'.$id)->assertStatus(301)->assertRedirect($new);
        $this->get($new)->assertOk()->assertSee('Leotar 4–0 Omarska')->assertSee('rel="canonical" href="'.url($new).'"', false);
        $this->get('/sitemap-matches.xml')->assertSee($new)->assertDontSee($old);
        $this->get('/sitemap-leagues.xml')->assertSee($results, false);
        foreach (['/liga/prva-liga-rs', '/liga/prva-liga-rs/raspored', $results] as $path) {
            Livewire::flushState();
            $this->get($path)->assertOk()->assertSee('href="'.$new.'"', false)->assertDontSee($old, false);
        }

        // A new fixture on the previous date must retain its own numeric identity.
        $other = $this->fixture(90001, 317, '2026-11-21 13:00:00');
        $this->assertFalse(MatchRoute::hasRescheduleAlias(Fixture::findOrFail($other)));
        $this->get('/utakmica/'.$other)->assertOk()->assertSee('rel="canonical" href="'.url('/utakmica/'.$other).'"', false);
        $this->get($old)->assertRedirect($new);
    }

    public function test_award_and_same_season_return_remain_visible_through_winter_without_promoting_future_only_season(): void
    {
        $id = $this->fixture(90002, 316, '2026-08-14 15:00:00', 'AWD');
        DB::table('fixture_scores')->insert(['fixture_id' => $id, 'home_fulltime' => 0, 'away_fulltime' => 3]);
        $this->fixture(90003, 316, '2027-03-06 14:00:00');
        $this->fixture(90004, 316, '2027-02-01 17:00:00', 'NS', 2027);
        $past = '/utakmica/bratstvo-vs-posusje-14-08-2026';
        $future = '/utakmica/bratstvo-vs-posusje-06-03-2027';
        $hub = '/liga/prva-liga-fbih';
        $schedule = $hub.'/raspored';
        $results = $schedule.'?prikaz=rezultati';
        $this->travelTo(Carbon::parse('2027-01-28 12:00 UTC'));
        $this->get('/utakmica/'.$id)->assertStatus(301)->assertRedirect($past);
        $this->get($past)->assertOk()->assertSee('Bratstvo 0–3 Posusje')->assertSee('Službeni rezultat')
            ->assertSee('EventCompleted')->assertDontSee('Kraj utakmice')->assertDontSee('Poluvrijeme:');
        foreach ([$hub, $schedule] as $path) {
            Livewire::flushState();
            $this->get($path)->assertOk()->assertSee('2026/27')->assertSee($past, false)->assertSee($future, false)
                ->assertSee('Termini budućih utakmica mogu se promijeniti.')->assertDontSee('01-02-2027');
        }
        $this->get($results)->assertOk()->assertSee('Službeno')->assertSee($past, false)->assertDontSee($future, false)
            ->assertDontSee('Termini budućih utakmica mogu se promijeniti.')->assertSee('index, follow');
        $this->get('/sitemap-leagues.xml')->assertSee($results, false);
        $this->get('/sitemap-matches.xml')->assertDontSee($past)->assertDontSee($future);
        $this->travelTo(Carbon::parse('2027-03-04 12:00 UTC'));
        $this->get('/sitemap-matches.xml')->assertSee($future)->assertDontSee($past);
        Http::assertNothingSent();
    }
}
