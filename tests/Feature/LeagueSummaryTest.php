<?php

namespace Tests\Feature;

use App\Support\LeagueRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\IsolatedSchemaTestCase;

class LeagueSummaryTest extends IsolatedSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutExceptionHandling();
        $this->travelTo(Carbon::parse('2026-12-04 12:00 UTC'));
        config(['app.key' => str_repeat('a', 32)]);
        Http::preventStrayRequests();
        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER, name TEXT, country TEXT, current_season INTEGER)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, api_team_id INTEGER, name TEXT, slug TEXT)');
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, league_id INTEGER, season INTEGER, kick_off TEXT, round TEXT, status_short TEXT, status_long TEXT, home_team_id INTEGER, away_team_id INTEGER)');
        DB::statement('CREATE TABLE fixture_scores (fixture_id INTEGER, goals_home INTEGER, goals_away INTEGER, home_fulltime INTEGER, away_fulltime INTEGER, home_penalties INTEGER, away_penalties INTEGER)');
        DB::statement('CREATE TABLE standings (id INTEGER PRIMARY KEY, league_id INTEGER, season INTEGER, team_id INTEGER, rank INTEGER, points INTEGER, played INTEGER, win INTEGER, draw INTEGER, lose INTEGER, goals_for INTEGER, goals_against INTEGER, goal_diff INTEGER, description TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE player_stats (id INTEGER PRIMARY KEY, league_id INTEGER, season TEXT, goals INTEGER, assists INTEGER)');
    }

    public static function competitions(): iterable
    {
        foreach ([
            'superliga-srbija' => 14, 'prva-liga-srbija' => 16, 'first-nl-hrvatska' => 16,
            'hnl-2' => 16, 'prva-liga-fbih' => 16, 'prva-liga-rs' => 14,
            'champions-liga' => 36, 'europa-liga' => 36, 'konferencijska-liga' => 36,
            'premier-league' => 20, 'la-liga' => 20, 'serie-a' => 20,
            'bundesliga' => 18, 'ligue-1' => 18, 'snl' => 10,
            'prva-liga-crne-gore' => 10, 'superliga-kosova' => 10, 'prva-liga-makedonije' => 10,
        ] as $slug => $count) {
            yield $slug => [$slug, $count];
        }
    }

    private function seedLeague(string $slug, int $count): void
    {
        DB::table('leagues')->insert(['id' => 1, 'api_league_id' => LeagueRoute::id($slug),
            'country' => LeagueRoute::regional($slug)['country'] ?? 'Test', 'name' => 'Liga', 'current_season' => 2025]);
        foreach (range(1, $count) as $id) {
            DB::table('teams')->insert(['id' => $id, 'api_team_id' => $id === 1 ? 2646 : 60000 + $id,
                'name' => 'Klub '.$id, 'slug' => 'klub-'.$id]);
            DB::table('standings')->insert(['league_id' => 1, 'season' => 2026, 'team_id' => $id,
                'rank' => $id, 'points' => 40 - $id, 'played' => 15]);
        }
        foreach ([
            [1, 2026, '2026-12-02 19:00:00', 'FT'], [2, 2026, '2026-12-05 16:30:00', 'NS'],
            [3, 2027, '2026-12-04 13:00:00', 'NS'], [4, 2026, '2026-12-04 14:00:00', 'TBD'],
        ] as [$id, $season, $kickoff, $status]) {
            DB::table('fixtures')->insert(['id' => $id, 'league_id' => 1, 'season' => $season,
                'round' => ($count === 36 ? 'League Stage' : 'Regular Season').' - 5',
                'home_team_id' => 1, 'away_team_id' => 2, 'kick_off' => $kickoff, 'status_short' => $status]);
        }
        DB::table('fixture_scores')->insert(['fixture_id' => 1, 'goals_home' => 0, 'goals_away' => 1]);
    }

    public function test_reviewed_club_routes_respect_stored_ownership_without_changing_match_identity(): void
    {
        $aliases = \App\Support\ClubRoute::FALLBACK;
        $this->assertCount(count($aliases), array_unique($aliases));
        $this->seedLeague('superliga-kosova', 10);
        $team = DB::table('teams')->where('id', 1);
        $team->update(['api_team_id' => 4132, 'name' => 'Club alternate spelling', 'slug' => null]);
        $fixture = \App\Models\Fixture::findOrFail(1);
        $this->assertSame('club-alternate-spelling-vs-klub-2-02-12-2026', \App\Support\MatchRoute::slugFor($fixture));
        $url = url('/tim/feronikeli');
        $this->get('/liga/superliga-kosova')->assertOk()->assertSee('href="'.$url.'"', false);
        Livewire::flushState();
        $this->get('/tim/feronikeli')->assertOk()
            ->assertSee('rel="canonical" href="'.$url.'"', false)
            ->assertSee('"item": "'.$url.'"', false)->assertSeeText('Club alternate spelling');
        $this->assertNull($team->value('slug'));
        DB::table('teams')->insert(['id' => 88, 'api_team_id' => 90002, 'name' => 'Former club', 'slug' => 'former-club']);
        DB::table('fixtures')->insert(['league_id' => $fixture->league_id, 'season' => 2025,
            'home_team_id' => 88, 'away_team_id' => 2, 'kick_off' => '2025-12-02 18:00:00', 'status_short' => 'FT']);
        $this->get('/sitemap-teams.xml')->assertOk()->assertSee('<loc>'.$url.'</loc>', false)->assertDontSee('/tim/former-club');
        $this->view('livewire.partials.match-header', [
            'fixture' => $fixture, 'hasScore' => false, 'isLive' => false, 'isHT' => false, 'isFT' => true,
        ])->assertSee('href="'.$url.'"', false);

        $team->update(['slug' => 'club-permanent']);
        Livewire::flushState();
        $this->get('/tim/feronikeli')->assertStatus(301)->assertRedirect('/tim/club-permanent');
        $this->get('/sitemap-teams.xml')->assertOk()->assertDontSee($url)->assertSee('/tim/club-permanent');

        // An existing club at that path always wins, even outside the displayed competition.
        $team->update(['slug' => null]);
        DB::table('teams')->insert(['id' => 99, 'api_team_id' => 90001, 'name' => 'Original owner', 'slug' => 'feronikeli']);
        Livewire::flushState();
        $this->get('/tim/feronikeli')->assertOk()->assertSeeText('Original owner');
        Livewire::flushState();
        $this->get('/liga/superliga-kosova')->assertOk()->assertDontSee('href="'.$url.'"', false);
        $this->get('/sitemap-teams.xml')->assertOk()->assertDontSee($url);
    }

    public function test_cached_standings_use_current_club_urls(): void
    {
        $this->seedLeague('bundesliga', 18);
        $team = DB::table('teams')->where('id', 1);
        $team->update(['api_team_id' => 174, 'slug' => null]);
        $this->get('/liga/bundesliga')->assertOk()->assertSee('/tim/fc-schalke-04');
        $team->update(['slug' => 'schalke-permanent']);
        Livewire::flushState();
        $this->get('/liga/bundesliga')->assertOk()->assertSee('/tim/schalke-permanent')->assertDontSee('/tim/fc-schalke-04');
    }

    private function summary(string $slug): string
    {
        Livewire::flushState();
        $html = $this->get('/liga/'.$slug)->assertOk()->getContent();
        preg_match('~<section aria-label="Pregled lige".*?</section>~s', $html, $match);

        return $match[0] ?? '';
    }

    #[DataProvider('competitions')]
    public function test_initial_html_uses_the_full_current_table_and_links_confirmed_matches(string $slug, int $count): void
    {
        $this->seedLeague($slug, $count);
        $summary = $this->summary($slug);
        foreach (['vodi na tablici', 'jedan bod', '0–1', '5. kolo', '05.12. 17:30',
            '/utakmica/klub-1-vs-klub-2-02-12-2026', '/utakmica/klub-1-vs-klub-2-05-12-2026'] as $expected) {
            $this->assertStringContainsString($expected, $summary);
        }
        if ($count === 36) {
            $this->assertStringContainsString('ligaške faze', $summary);
        }
        if ($slug === 'prva-liga-srbija') {
            $this->assertStringContainsString('Beograd', $summary);
            $this->assertStringContainsString('TSC 0–1', $summary);
            $this->assertStringNotContainsString('>Klub 1<', $summary);
        }
        Http::assertNothingSent();
    }

    public function test_incomplete_uefa_table_and_shootout_do_not_imply_a_leader_or_regulation_win(): void
    {
        $this->seedLeague('champions-liga', 35);
        DB::table('fixtures')->where('id', 1)->update(['status_short' => 'PEN']);
        DB::table('fixture_scores')->update(['goals_away' => 0, 'home_penalties' => 4, 'away_penalties' => 3]);
        $summary = $this->summary('champions-liga');
        $this->assertStringNotContainsString('vodi na tablici', $summary);
        $this->assertStringContainsString('4–3 Klub 2 (rezultat raspucavanja)', $summary);
    }

    private function seedFederationTable(string $slug, array $names): array
    {
        $tables = json_decode(file_get_contents(resource_path('data/bosnia-standings-2026.json')), true, flags: JSON_THROW_ON_ERROR);
        $rows = $tables[LeagueRoute::id($slug)];
        $this->seedLeague($slug, count($rows));
        $expected = [];
        foreach ($rows as $row) {
            $rank = $row['rank'];
            // Store the two leaders in reverse order to test the federation tie-break.
            $team = match ($rank) { 1 => 2, 2 => 1, default => $rank };
            $name = $names[$rank] ?? 'Klub '.$team;
            DB::table('teams')->where('id', $team)->update(['name' => $name, 'api_team_id' => $row['api_team_id']]);
            unset($row['api_team_id']);
            DB::table('standings')->where('team_id', $team)->update($row);
            $expected[] = array_map('strval', [$rank, $name, $row['played'], $row['win'], $row['draw'], $row['lose'],
                $row['goals_for'].':'.$row['goals_against'], ($row['goal_diff'] > 0 ? '+' : '').$row['goal_diff'], $row['points']]);
        }

        return $expected;
    }

    private function assertRenderedRows(array $expected, string $html): void
    {
        $doc = new \DOMDocument();
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($doc);
        $actual = [];
        foreach ($xpath->query('//section[@id="tablica"]//tbody/tr') as $row) {
            $actual[] = array_map(fn ($cell) => trim($cell->textContent), iterator_to_array($xpath->query('./td | ./th', $row)));
        }
        $this->assertSame($expected, $actual);
    }

    public function test_fbih_uses_stored_adjusted_points_and_keeps_the_archive_separate(): void
    {
        $expected = $this->seedFederationTable('prva-liga-fbih', [1 => 'Sloboda', 2 => 'Travnik', 13 => 'Bratstvo Gračanica']);
        $path = '/liga/prva-liga-fbih';
        $archive = url($path).'?sezona=2025';
        DB::table('standings')->insert(['league_id' => 1, 'season' => 2025, 'rank' => 1, 'team_id' => 1, 'played' => 30, 'points' => 71]);
        $note = 'Bratstvo Gračanica u prikazanoj tablici ima 12 bodova. Samo prema pobjedama i remijima zbroj bi bio 15 bodova.';
        $response = $this->get($path)->assertOk()->assertSee($note)->assertSee('vodi na tablici')
            ->assertSee('href="'.$archive.'"', false)->assertSee('https://www.nsfbih.ba/takmicenja/wwin-prva-liga-fbih')
            ->assertSee('rel="canonical" href="'.url($path).'"', false);
        $this->assertRenderedRows($expected, $response->getContent());
        Livewire::flushState();
        $this->get($archive)->assertOk()->assertSee('Tablica 2025/26')->assertSee('>71</td>', false)
            ->assertSee('rel="canonical" href="'.$archive.'"', false)
            ->assertDontSee('Bratstvo Gračanica')->assertDontSee('vodi na tablici');
        DB::table('standings')->where('rank', 13)->update(['win' => 2, 'lose' => 7]);
        Cache::forget('standings:league-page:v2:1');
        Livewire::flushState();
        $this->get($path)->assertOk()->assertDontSee('Samo prema pobjedama')->assertSee('vodi na tablici');
    }

    public function test_rs_preserves_tied_order_and_flags_later_results_and_provisional_tables(): void
    {
        $expected = $this->seedFederationTable('prva-liga-rs', [1 => 'Laktaši', 2 => 'Leotar']);
        $path = '/liga/prva-liga-rs';
        foreach ([$path.'/tablica', '/tablica/prva-liga-rs'] as $legacy) {
            $this->get($legacy)->assertStatus(301)->assertRedirect($path);
        }
        $response = $this->get($path)->assertOk()->assertSeeInOrder(['Laktaši', 'vodi na tablici', '43 boda', 'Leotar', 'bodovno izjednačeni'])
            ->assertSee('https://fsrs.org/prva-liga?prikaz=tabela')->assertDontSee('?sezona=2025');
        $this->assertRenderedRows($expected, $response->getContent());
        // One club passes the stored game count even though the league aggregate stays lower.
        foreach (range(1, 17) as $i) {
            DB::table('fixtures')->insert(['league_id' => 1, 'season' => 2026, 'home_team_id' => 3,
                'away_team_id' => 2, 'status_short' => $i === 17 ? 'AWD' : 'FT', 'kick_off' => '2026-10-01 12:00:00']);
        }
        Livewire::flushState();
        $this->get($path)->assertOk()->assertSee('Tablica još ne uključuje sve zabilježene rezultate.')
            ->assertDontSee('vodi na tablici')->assertSee('Posljednji rezultat');
        DB::table('standings')->update(['played' => 18, 'description' => 'Privremeni poredak']);
        Cache::forget('standings:league-page:v2:1');
        Livewire::flushState();
        $this->get($path)->assertOk()->assertDontSee('Tablica još ne uključuje')->assertDontSee('vodi na tablici')
            ->assertSee('Službeni redoslijed može se razlikovati.')->assertSee('Sljedeća utakmica');
        Http::assertNothingSent();
    }

    public function test_old_results_are_dated_and_a_future_only_season_cannot_supply_the_leaders(): void
    {
        $this->seedLeague('serie-a', 20);
        DB::table('fixtures')->where('id', 1)->update(['season' => 2025, 'kick_off' => '2026-05-24 17:00:00']);
        $summary = $this->summary('serie-a');
        $this->assertStringContainsString('2025/26', $summary);
        $this->assertStringContainsString('24.05.2026.', $summary);
        $this->assertStringNotContainsString('vodi na tablici', $summary);
        $this->assertStringNotContainsString('Sljedeća utakmica', $summary);
        DB::table('standings')->insert(['league_id' => 1, 'season' => 2025, 'team_id' => 1, 'rank' => 1, 'points' => 70, 'played' => 38]);
        $this->assertSame('', $this->summary('serie-a?sezona=2025'));
    }
}
