<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\FixtureEvent;
use Illuminate\Support\Facades\DB;
use Tests\IsolatedSchemaTestCase;

class RefereeProfileTest extends IsolatedSchemaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.key' => str_repeat('a', 32)]);

        DB::statement('CREATE TABLE fixtures (id INTEGER PRIMARY KEY, referee TEXT, status_short TEXT, kick_off TEXT, home_team_id INTEGER, away_team_id INTEGER, league_id INTEGER)');
        DB::statement('CREATE TABLE fixture_events (id INTEGER PRIMARY KEY, fixture_id INTEGER, type TEXT, detail TEXT)');
        DB::statement('CREATE TABLE fixture_scores (id INTEGER PRIMARY KEY, fixture_id INTEGER, home_fulltime INTEGER, away_fulltime INTEGER)');
        DB::statement('CREATE TABLE teams (id INTEGER PRIMARY KEY, name TEXT, slug TEXT)');
        DB::statement('CREATE TABLE leagues (id INTEGER PRIMARY KEY, name TEXT)');
    }

    public function test_recent_matches_are_bounded_and_card_totals_cover_the_entire_profile(): void
    {
        DB::table('teams')->insert([
            ['id' => 1, 'name' => 'Home', 'slug' => 'home'],
            ['id' => 2, 'name' => 'Away', 'slug' => 'away'],
        ]);
        DB::table('leagues')->insert(['id' => 1, 'name' => 'League']);
        for ($day = 1; $day <= 14; $day++) {
            DB::table('fixtures')->insert([
                'id' => $day, 'home_team_id' => 1, 'away_team_id' => 2, 'league_id' => 1,
                'kick_off' => sprintf('2026-11-%02d 18:00:00', $day),
                'referee' => match ($day) { 1 => 'Igor Pajac', 14 => 'Another official', default => 'Igor Pajač' },
                'status_short' => match ($day) { 1 => 'PEN', 2 => 'AET', 13 => 'NS', default => 'FT' },
            ]);
            DB::table('fixture_events')->insert(['fixture_id' => $day, 'type' => 'Card', 'detail' => 'Yellow Card']);
        }
        DB::table('fixture_events')->insert([
            ['fixture_id' => 1, 'type' => 'Card', 'detail' => 'Red Card'],
            ['fixture_id' => 12, 'type' => 'Goal', 'detail' => 'Red Card'],
        ]);
        DB::table('fixture_scores')->insert(['fixture_id' => 12, 'home_fulltime' => 3, 'away_fulltime' => 1]);

        $loadedFixtures = [];
        $loadedEvents = 0;
        Fixture::retrieved(function (Fixture $fixture) use (&$loadedFixtures) { $loadedFixtures[] = $fixture->id; });
        FixtureEvent::retrieved(function () use (&$loadedEvents) { $loadedEvents++; });

        $response = $this->get('/sudija/igor-pajac')->assertOk()->assertSeeText('Igor Pajač')
            ->assertSeeText('3 - 1')->assertSeeInOrder(['home-vs-away-12-11-2026', 'home-vs-away-03-11-2026'])
            ->assertDontSee('home-vs-away-02-11-2026');
        $dom = new \DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
        $xpath = new \DOMXPath($dom);
        foreach (['Utakmice' => '12', '🟨 Žutih kartona' => '12', '🟥 Crvenih kartona' => '1'] as $label => $expected) {
            $this->assertSame($expected, $xpath->evaluate("normalize-space(//main//div[text()='{$label}']/preceding-sibling::div[1])"));
        }
        $this->assertSame(range(12, 3), $loadedFixtures);
        $this->assertSame(0, $loadedEvents);
    }

    public function test_unknown_referee_keeps_the_existing_empty_state(): void
    {
        $this->get('/sudija/unknown')->assertOk()->assertSeeText('Sudija nije pronađen.');
    }
}
