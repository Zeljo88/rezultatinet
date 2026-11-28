<?php

namespace Tests\Feature;

use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER, name TEXT)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, name TEXT, slug TEXT)');
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, league_id INTEGER, season INTEGER, kick_off TEXT, status_short TEXT)');
        DB::statement('CREATE TABLE player_stats (id INTEGER PRIMARY KEY, league_id INTEGER, goals INTEGER)');
        DB::statement('CREATE TABLE standings (id INTEGER PRIMARY KEY, league_id INTEGER, team_id INTEGER, season INTEGER, rank INTEGER, played INTEGER, points INTEGER, updated_at TEXT)');
        DB::table('leagues')->insert(['id' => 1, 'api_league_id' => 315, 'name' => 'Premijer liga BiH']);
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
}
