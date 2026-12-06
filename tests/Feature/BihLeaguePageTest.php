<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\IsolatedSchemaTestCase;

class BihLeaguePageTest extends IsolatedSchemaTestCase
{
    private const HUB = '/liga/premijer-liga-bih';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->withoutExceptionHandling();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-27 12:00:00 UTC'));
        config(['app.key' => str_repeat('a', 32)]);
        Http::preventStrayRequests();

        // This repository's baseline schema dump is MariaDB-specific.
        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER, name TEXT, current_season INTEGER)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, name TEXT, slug TEXT)');
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, league_id INTEGER, season INTEGER, kick_off TEXT, status_short TEXT, status_long TEXT, round TEXT, home_team_id INTEGER, away_team_id INTEGER)');
        DB::statement('CREATE TABLE fixture_scores (id INTEGER PRIMARY KEY, fixture_id INTEGER, home_fulltime INTEGER, away_fulltime INTEGER, goals_home INTEGER, goals_away INTEGER)');
        DB::statement('CREATE TABLE player_stats (id INTEGER PRIMARY KEY, league_id INTEGER, season TEXT, goals INTEGER)');
        DB::statement('CREATE TABLE standings (id INTEGER PRIMARY KEY, league_id INTEGER, team_id INTEGER, season INTEGER, rank INTEGER, played INTEGER, points INTEGER, updated_at TEXT)');
        DB::table('leagues')->insert(['id' => 1, 'api_league_id' => 315, 'name' => 'Premijer liga BiH', 'current_season' => 2025]);
        DB::table('teams')->insert([
            ['id' => 1, 'name' => 'Prvi klub', 'slug' => 'prvi-klub'],
            ['id' => 2, 'name' => 'Drugi klub', 'slug' => 'drugi-klub'],
        ]);
        foreach ([2025 => '2025-10-10', 2026 => '2026-11-15', 2027 => '2027-08-10'] as $season => $date) {
            DB::table('fixtures')->insert(['league_id' => 1, 'season' => $season, 'kick_off' => $date]);
        }
    }

    private function standing(int $season, int $team, int $rank, int $points, ?string $changed): void
    {
        DB::table('standings')->insert([
            'league_id' => 1, 'season' => $season, 'team_id' => $team, 'rank' => $rank,
            'points' => $points, 'played' => 5, 'updated_at' => $changed,
        ]);
    }

    public function test_both_legacy_urls_lead_to_one_server_rendered_season_table_and_fixtures(): void
    {
        foreach (['/tablica/premijer-liga-bih', self::HUB.'/tablica'] as $old) {
            $this->get($old)->assertStatus(301)->assertRedirect(self::HUB);
        }
        $this->standing(2025, 1, 1, 99, '2025-10-10');
        $this->standing(2027, 2, 1, 77, null);
        $this->standing(2026, 2, 2, 0, '2026-11-13');
        $this->standing(2026, 1, 1, 15, '2026-11-15');

        $html = $this->get(self::HUB)->assertOk()
            ->assertSeeInOrder(['Tablica Premijer lige BiH', 'Sezona 2026/27', 'Prvi klub', 'Drugi klub', '13.11.2026.', '15.11.2026.', 'id="utakmice"'], false)
            ->assertDontSee('Pogledaj punu tablicu')->getContent();
        $doc = new DOMDocument();
        @$doc->loadHTML($html);
        $xpath = new DOMXPath($doc);
        $this->assertSame(1, $xpath->query('//section[@id="tablica"]//table')->length);
        $this->assertSame(2, $xpath->query('//table/tbody/tr')->length);
        $this->assertSame('0', trim($xpath->evaluate('string(//tbody/tr[2]/td[last()])')));
        $this->assertSame(url('/tim/prvi-klub'), $xpath->evaluate('string(//tbody/tr[1]/th/a/@href)'));
        $this->assertSame(url(self::HUB), $xpath->evaluate('string(//link[@rel="canonical"]/@href)'));
    }

    public function test_archive_identifies_its_own_season_and_missing_data_date(): void
    {
        $this->standing(2025, 1, 1, 99, null);
        $this->get(self::HUB)->assertOk()->assertSee('Sezona 2025/26')
            ->assertSee('Za sezonu 2026/27 još nemamo tablicu. Prikazan je arhivski poredak.')
            ->assertSee('Datum izmjene nije dostupan za sve klubove.');
    }

    public function test_unstarted_season_cannot_supply_a_table_or_current_season_label(): void
    {
        DB::table('fixtures')->where('season', 2026)->update(['kick_off' => '2026-12-15']);
        $this->standing(2026, 1, 1, 15, null);
        $this->get(self::HUB)->assertOk()->assertSee('Tablica trenutačno nije dostupna.')
            ->assertDontSee('<table', false)->assertDontSee('Sezona 2026/27')->assertSee('id="utakmice"', false);
    }

    public function test_both_pages_show_the_complete_round_and_advance_using_only_stored_fixtures(): void
    {
        $this->standing(2026, 1, 1, 15, null);
        $this->standing(2025, 2, 1, 86, null);
        foreach (range(3, 10) as $id) {
            DB::table('teams')->insert(['id' => $id, 'name' => 'Klub '.$id, 'slug' => 'klub-'.$id]);
        }
        $this->fixture(15, '2026-11-26 17:00:00', 1, 2, 'FT');
        $slots = [
            '2026-12-01 17:00:00', '2026-12-01 19:30:00', '2026-12-02 12:00:00',
            '2026-12-02 17:00:00', '2026-12-02 19:30:00',
        ];
        $ids = [];
        foreach ($slots as $i => $kickoff) {
            $ids[] = $this->fixture(16, $kickoff, 2 * $i + 1, 2 * $i + 2);
        }
        $this->fixture(1, '2027-08-10 12:00:00', 1, 2, season: 2027);
        $this->fixture(36, '2026-11-28 12:00:00', 1, 2, 'FT', 2025);
        $expectedTimes = ['01.12.2026. 18:00', '01.12.2026. 20:30', '02.12.2026. 13:00', '02.12.2026. 18:00', '02.12.2026. 20:30'];
        $weekend = $this->fixture(17, '2026-12-05 14:00:00', 2, 3);
        $this->fixture(14, '2026-12-03 12:00:00', 4, 5); // Rearranged earlier-round fixture.

        foreach ([self::HUB, self::HUB.'/raspored'] as $path) {
            Livewire::flushState();
            $response = $this->get($path)->assertOk()->assertSee('2026/27')->assertDontSee('28.11.2026');
            $x = $this->xpath($response->getContent());
            $this->assertSame('16. kolo · 2026/27', $x->evaluate('string(//section[@id="kolo"]/div/h2)'));
            $times = $x->query('//section[@id="kolo"]//time');
            $this->assertSame($expectedTimes, array_map(fn ($node) => $node->textContent, iterator_to_array($times, false)));
            $this->assertSame('/utakmica/prvi-klub-vs-drugi-klub-01-12-2026', $x->evaluate('string(//section[@id="kolo"]//a[1]/@href)'));
            $this->assertCount(5, $x->query('//section[@id="kolo"]//a'));
        }

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 18:00:00 UTC'));
        DB::table('fixtures')->whereIn('id', array_slice($ids, 0, 3))->update(['status_short' => 'FT']);
        DB::table('fixture_scores')->insert(['fixture_id' => $ids[0], 'home_fulltime' => 2, 'away_fulltime' => 0]);
        DB::table('fixtures')->where('id', $ids[3])->update(['status_short' => '2H']);
        foreach ([self::HUB, self::HUB.'/raspored'] as $path) {
            Livewire::flushState();
            $x = $this->xpath($this->get($path)->assertOk()->getContent());
            $text = $x->evaluate('string(//section[@id="kolo"])');
            $this->assertStringContainsString('Prvi klub 2–0 Drugi klub', $text);
            $this->assertStringContainsString('Završeno', $text);
            $this->assertStringContainsString('U tijeku', $text);
            $this->assertStringContainsString('Zakazano', $text);
            if ($path === self::HUB.'/raspored') {
                $this->assertLessThan(strpos($text, 'Završeno'), strpos($text, 'U tijeku'));
                $this->assertLessThan(strpos($text, 'Završeno'), strpos($text, 'Zakazano'));
            }
        }

        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-02 22:00:00 UTC'));
        DB::table('fixtures')->whereIn('id', $ids)->update(['status_short' => 'FT']);
        foreach ([self::HUB, self::HUB.'/raspored'] as $path) {
            Livewire::flushState();
            $response = $this->get($path)->assertOk()->assertSee('17. kolo · 2026/27')->assertDontSee('16. kolo ·')->assertDontSee('28.11.2026');
            $this->assertCount($path === self::HUB ? 1 : 0, $this->xpath($response->getContent())->query('//main//a[contains(@href,"prvi-klub-vs-drugi-klub-01-12-2026")]'));
        }
        DB::table('fixtures')->where('id', $weekend)->delete();
        Livewire::flushState();
        $this->get(self::HUB.'/raspored')->assertOk()->assertSee('14. kolo')->assertSee('03.12.2026');
        $this->get(self::HUB.'/raspored?prikaz=rezultati&kolo=16')->assertOk()->assertSee('prvi-klub-vs-drugi-klub-01-12-2026');

        Livewire::flushState();
        $archive = $this->xpath($this->get(self::HUB.'?sezona=2025')->assertOk()->assertSee('Konačni poredak')->getContent());
        $this->assertSame('86', trim($archive->evaluate('string(//section[@id="tablica"]//tbody/tr[1]/td[last()])')));
        $this->assertSame(url(self::HUB.'?sezona=2025'), $archive->evaluate('string(//link[@rel="canonical"]/@href)'));
        Http::assertNothingSent();
    }

    public function test_homepage_separates_rearrangements_and_retires_a_completed_round(): void
    {
        $this->fixture(15, '2026-11-26 17:00:00', 1, 2, 'FT');
        $this->fixture(2, '2026-11-28 17:00:00', 2, 1);
        $this->fixture(16, '2026-11-29 17:00:00', 1, 2);
        $this->fixture(17, '2026-12-05 13:00:00', 2, 1);
        $view = fn () => view('partials.home-league-rounds', ['sections' => \App\Support\LeagueRound::homepage()])->render();
        $html = $view();
        $this->assertStringContainsString('Zaostala utakmica 2. kola', $html);
        $this->assertStringContainsString('Premijer liga BiH · 16. kolo', $html);
        $this->assertStringContainsString('29.11. 18:00', $html);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-11-30 12:00 UTC'));
        DB::table('fixtures')->whereIn('round', ['Regular Season - 2', 'Regular Season - 16'])->update(['status_short' => 'FT']);
        $this->assertStringContainsString('Premijer liga BiH · 17. kolo', $view());
        DB::table('fixtures')->where('round', 'Regular Season - 17')->update(['status_short' => 'TBD']);
        $this->assertSame(2, substr_count($view(), 'Još nema potvrđenih utakmica'));
    }

    public function test_summary_uses_current_complete_table_and_confirmed_games_even_inside_round_panel(): void
    {
        foreach (range(1, 10) as $id) {
            if ($id > 2) {
                DB::table('teams')->insert(['id' => $id, 'name' => 'Klub '.$id, 'slug' => 'klub-'.$id]);
            }
            $this->standing(2026, $id, $id, 21 - $id, null);
        }
        DB::table('standings')->where('team_id', 2)->update(['played' => 4]);
        $this->standing(2025, 2, 1, 99, null);
        $id = $this->fixture(12, '2026-11-26 17:00:00', 2, 1, 'FT');
        DB::table('fixture_scores')->insert(['fixture_id' => $id, 'home_fulltime' => 0, 'away_fulltime' => 2]);
        $this->fixture(13, '2026-11-27 10:00:00', 2, 1);
        $this->fixture(13, '2026-11-28 11:00:00', 2, 1, 'TBD');
        $next = $this->fixture(13, '2026-11-29 14:00:00', 1, 2);
        $summary = function (string $suffix = '') {
            Livewire::flushState();
            $x = $this->xpath($this->get(self::HUB.$suffix)->assertOk()->getContent());
            return $x->evaluate("string(//section[@aria-label='Pregled lige'])");
        };
        $text = $summary();
        foreach (['Prvi klub', 'jedan bod', 'Drugi klub ima utakmicu manje', '0–2', '13. kolo', '29.11. 15:00', 'Sarajevo'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        $this->assertSame('', $summary('?sezona=2025'));
        DB::table('standings')->where('team_id', 2)->where('season', 2026)->update(['points' => 20]);
        DB::table('fixtures')->where('id', $next)->update(['status_short' => 'PST']);
        DB::table('fixture_scores')->delete();
        $text = $summary();
        $this->assertStringContainsString('bodovno izjednačeni', $text);
        $this->assertStringContainsString('nema potvrđenog termina', $text);
        $this->assertStringNotContainsString('Posljednji rezultat', $text);
    }

    private function fixture(int $round, string $kickoff, int $home, int $away, string $status = 'NS', int $season = 2026): int
    {
        return DB::table('fixtures')->insertGetId(['league_id' => 1, 'season' => $season, 'round' => 'Regular Season - '.$round,
            'home_team_id' => $home, 'away_team_id' => $away, 'kick_off' => $kickoff, 'status_short' => $status]);
    }

    private function xpath(string $html): DOMXPath
    {
        $doc = new DOMDocument;
        @$doc->loadHTML('<?xml encoding="UTF-8">'.$html);

        return new DOMXPath($doc);
    }
}
