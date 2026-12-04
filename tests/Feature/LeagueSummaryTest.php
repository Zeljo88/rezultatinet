<?php

namespace Tests\Feature;

use App\Support\LeagueRoute;
use Illuminate\Support\Carbon;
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
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, league_id INTEGER, season INTEGER, kick_off TEXT, round TEXT, status_short TEXT, home_team_id INTEGER, away_team_id INTEGER)');
        DB::statement('CREATE TABLE fixture_scores (fixture_id INTEGER, goals_home INTEGER, goals_away INTEGER, home_fulltime INTEGER, away_fulltime INTEGER, home_penalties INTEGER, away_penalties INTEGER)');
        DB::statement('CREATE TABLE standings (id INTEGER PRIMARY KEY, league_id INTEGER, season INTEGER, team_id INTEGER, rank INTEGER, points INTEGER, played INTEGER, updated_at TEXT)');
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
