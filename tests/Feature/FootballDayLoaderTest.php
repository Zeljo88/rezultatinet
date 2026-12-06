<?php

namespace Tests\Feature;

use App\Livewire\LiveScores;
use App\Models\Fixture;
use App\Support\MatchRoute;
use App\Support\ReviewedFixtures;
use Illuminate\Support\Facades\DB;
use Tests\IsolatedSchemaTestCase;

final class FootballDayLoaderTest extends IsolatedSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 11, 21)->startOfDay());
        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, api_league_id INTEGER, name TEXT, country TEXT, logo_url TEXT)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, name TEXT, slug TEXT, logo_url TEXT)');
        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, api_fixture_id INTEGER, league_id INTEGER, season INTEGER, home_team_id INTEGER, away_team_id INTEGER, kick_off TEXT, status_short TEXT, status_long TEXT, elapsed_minute INTEGER)');
        DB::statement('CREATE TABLE fixture_scores (fixture_id INTEGER UNIQUE, goals_home INTEGER, goals_away INTEGER, home_fulltime INTEGER, away_fulltime INTEGER)');
        DB::table('leagues')->insert([
            ['id' => 1, 'api_league_id' => 39, 'name' => 'Premier League', 'country' => 'England', 'logo_url' => 'league.png'],
            ['id' => 2, 'api_league_id' => 317, 'name' => 'Other', 'country' => 'Bosnia', 'logo_url' => null],
        ]);
        foreach ([1 => ['Alpha', 'alpha'], 2 => ['Beta', 'beta'], 3 => ['Legacy FC', null], 4 => ['Leotar', 'leotar'],
            5 => ['Omarska', 'omarska'], 6 => ['City', null], 7 => ['City', null]] as $id => [$name,$slug]) {
            DB::table('teams')->insert(compact('id', 'name', 'slug') + ['logo_url' => "$id.png"]);
        }
    }

    private function game(int $id, int $home, int $away, string $time, int $league = 1): void
    {
        DB::table('fixtures')->insert(['id' => $id, 'api_fixture_id' => 1000 + $id, 'league_id' => $league, 'season' => 2026,
            'home_team_id' => $home, 'away_team_id' => $away, 'kick_off' => $time, 'status_short' => 'NS']);
    }

    private function rows(LiveScores $component): array
    {
        return collect($component->render()->getData()['fixtures'])->flatMap(fn ($g) => $g['fixtures'])->keyBy('id')->all();
    }

    public function test_day_paths_match_public_resolver_even_across_both_local_midnight_edges(): void
    {
        // Zagreb 21 November runs from 23:00 UTC on the 20th to 23:00 UTC on the 21st.
        // Both collisions are outside that window and in a different competition.
        $this->game(1, 1, 2, '2026-11-20 23:30:00');
        $this->game(2, 1, 2, '2026-11-20 17:00:00', 2);
        $this->game(3, 2, 1, '2026-11-21 22:00:00');
        $this->game(4, 2, 1, '2026-11-21 23:30:00', 2);
        $this->game(5, 3, 1, '2026-11-20 23:30:00');
        $this->game(6, 4, 5, '2026-11-21 12:00:00'); // A different fixture owns this reserved alias.
        $this->game(7, 6, 1, '2026-11-21 13:00:00');
        $this->game(8, 1, 99, '2026-11-21 14:00:00');
        $component = new LiveScores;
        $component->mount();
        $rows = $this->rows($component);
        $this->assertSame([1, 5, 6, 7, 8, 3], array_keys($rows));
        $expected = MatchRoute::pathsFor(Fixture::with(['homeTeam', 'awayTeam'])->whereIn('id', array_keys($rows))->get());
        foreach ($rows as $id => $row) {
            $this->assertSame($expected[$id], $row['match_url']);
            $this->assertSame($id === 5 ? '/utakmica/legacy-fc-vs-alpha-20-11-2026' : '/utakmica/'.$id, $row['match_url']);
        }
        $this->assertSame('N/A', $rows[8]['away_team_name']);
        $this->assertNull($rows[8]['away_team_logo']);
    }

    public function test_one_joined_read_returns_fresh_scores_and_stable_order_without_related_model_queries(): void
    {
        $this->game(2, 2, 1, '2026-11-21 11:00:00');
        $this->game(1, 1, 2, '2026-11-21 11:00:00');
        DB::table('fixtures')->where('id', 1)->update(['status_short' => '2H', 'elapsed_minute' => 74]);
        DB::table('fixtures')->where('id', 2)->update(['status_short' => 'TBD', 'status_long' => ReviewedFixtures::DATE_ONLY]);
        DB::table('fixture_scores')->insert(['fixture_id' => 1, 'goals_home' => 2, 'goals_away' => 0, 'home_fulltime' => 1, 'away_fulltime' => 0]);
        $component = new LiveScores;
        DB::enableQueryLog();
        $component->mount();
        $this->assertCount(3, DB::getQueryLog()); // day join, team slug verification and duplicate check
        $rows = $this->rows($component);
        $this->assertSame([1, 2], array_keys($rows));
        $this->assertSame('premier-league', $rows[1]['league_slug']);
        $this->assertSame('league.png', $rows[1]['league_logo']);
        $this->assertSame('1.png', $rows[1]['home_team_logo']);
        $this->assertSame(2, $rows[1]['score_home']);
        $this->assertSame(0, $rows[1]['score_away']);
        $this->assertTrue($rows[2]['date_only']);
        $this->assertNull($rows[2]['score_home']);
        DB::table('fixture_scores')->update(['goals_home' => 4, 'home_fulltime' => 3]);
        DB::table('fixtures')->where('id', 1)->update(['status_short' => 'FT']);
        DB::table('teams')->where('id', 1)->update(['slug' => 'new-alpha']);
        $component->loadFixtures();
        $row = $this->rows($component)[1];
        $this->assertSame(3,$row['score_home']);
        $this->assertSame('zavrseno',$row['filter_key']);
        $this->assertSame('/utakmica/new-alpha-vs-beta-21-11-2026',$row['match_url']);
    }
}
