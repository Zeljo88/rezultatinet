<?php

namespace Tests\Feature;

use App\Support\SitemapLeaguePolicy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class SitemapTablicaCleanupTest extends TestCase
{
    /** @var list<string> */
    private array $createdTables = [];

    private const API_LEAGUE_IDS = [
        'hnl' => 210,
        'superliga-srbija' => 286,
        'premijer-liga-bih' => 315,
        'prva-liga-srbija' => 287,
        'first-nl-hrvatska' => 211,
        'hnl-2' => 946,
        'prva-liga-fbih' => 316,
        'prva-liga-rs' => 317,
        'champions-liga' => 2,
        'europa-liga' => 3,
        'konferencijska-liga' => 848,
        'premier-league' => 39,
        'la-liga' => 140,
        'serie-a' => 135,
        'bundesliga' => 78,
        'ligue-1' => 61,
        'snl' => 373,
        'prva-liga-crne-gore' => 355,
        'superliga-kosova' => 664,
        'prva-liga-makedonije' => 371,
    ];

    private const COUNTRIES = [373 => 'Slovenia', 355 => 'Montenegro', 664 => 'Kosovo', 371 => 'Macedonia'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        config()->set('app.url', 'https://rezultati.net');
        config()->set('app.key', str_repeat('a', 32));
        URL::forceRootUrl('https://rezultati.net');
        URL::forceScheme('https');

        $this->createMinimalLeaguePageSchema();

        foreach (self::API_LEAGUE_IDS as $slug => $apiLeagueId) {
            DB::table('leagues')->insert([
                'api_league_id' => $apiLeagueId,
                'name' => $slug,
                'country' => self::COUNTRIES[$apiLeagueId] ?? null,
                'current_season' => 2026,
                'logo_url' => null,
            ]);
        }
    }

    protected function tearDown(): void
    {
        if (! in_array('leagues', $this->createdTables, true)) {
            DB::table('leagues')->whereIn('api_league_id', array_values(self::API_LEAGUE_IDS))->delete();
        }

        foreach (array_reverse($this->createdTables) as $table) {
            Schema::drop($table);
        }

        parent::tearDown();
    }

    public function test_all_audited_legacy_urls_redirect_once_and_all_retained_league_pages_are_self_canonical(): void
    {
        $this->assertSame(array_keys(self::API_LEAGUE_IDS), SitemapLeaguePolicy::SLUGS);

        foreach (SitemapLeaguePolicy::SLUGS as $slug) {
            $canonical = "https://rezultati.net/liga/{$slug}";

            $this->get("/liga/{$slug}/tablica?source=legacy")
                ->assertStatus(301)
                ->assertHeader('Location', $canonical);

            $this->get("/tablica/{$slug}?source=legacy")
                ->assertStatus(301)
                ->assertHeader('Location', $canonical);

            $this->get("/liga/{$slug}")
                ->assertOk()
                ->assertSee('<link rel="canonical" href="'.$canonical.'">', false);

            foreach (['raspored', 'strijelci'] as $subpage) {
                $subpageCanonical = "{$canonical}/{$subpage}";

                $response = $this->get("/liga/{$slug}/{$subpage}")
                    ->assertOk()
                    ->assertSee('<link rel="canonical" href="'.$subpageCanonical.'">', false);
                $dom = new \DOMDocument();
                @$dom->loadHTML($response->getContent());
                $xpath = new \DOMXPath($dom);
                $this->assertSame(1, $xpath->query("//main//a[@href='/liga/{$slug}' and contains(.,'Tablica')]")->length);
                $this->assertSame(0, $xpath->query("//main//a[@href='/liga/{$slug}/strijelci']")->length);
            }
        }
    }

    public function test_unknown_legacy_slug_remains_not_found(): void
    {
        $this->get('/liga/nepoznata-liga/tablica')->assertNotFound();
        $this->get('/tablica/nepoznata-liga')->assertNotFound();
    }

    public function test_legacy_country_paths_resolve_to_mls_or_a_retired_url(): void
    {
        foreach (['/soccer/usa/', '/soccer/usa?load-scores&tz='] as $path) {
            $this->get($path)->assertStatus(301)->assertRedirect('https://rezultati.net/liga/major-league-soccer');
        }
        foreach (['/soccer/nepal', '/soccer/nepal/?load-scores&tz='] as $path) {
            $this->get($path)->assertStatus(410)->assertHeaderMissing('Location');
        }
    }

    public function test_observed_soccer_paths_resolve_directly_to_their_equivalent_or_terminal_status(): void
    {
        config()->set('seo.enforce_canonical_host', true);
        $destinations = [
            'usa' => '/liga/major-league-soccer',
            'usa/major-league-soccer' => '/liga/major-league-soccer',
            'europa-league' => '/liga/europa-liga',
            'champions-league' => '/liga/champions-liga',
            'england/premier-league' => '/liga/premier-league',
            'germany/bundesliga' => '/liga/bundesliga',
            'spain/laliga-santander' => '/liga/la-liga',
            'italy/serie-a' => '/liga/serie-a',
            'serbia/prva-liga' => '/liga/prva-liga-srbija',
            'slovenia/prva-liga' => '/liga/snl',
            'macedonia/first-league' => '/liga/prva-liga-makedonije',
            'bosnia/1st-league-fbih' => '/liga/prva-liga-fbih',
            'bosnia/1st-league-rs' => '/liga/prva-liga-rs',
            'bosnia/premijer-liga' => '/liga/premijer-liga-bih',
            'bosnia/premier-league' => '/liga/premijer-liga-bih',
            'montenegro/1-cfl' => '/liga/prva-liga-crne-gore',
            'montenegro/1-cfl/results' => '/liga/prva-liga-crne-gore/raspored?prikaz=rezultati',
            'croatia/1st-league' => '/liga/hnl',
            'serbia/super-liga' => '/liga/superliga-srbija',
            'france/ligue-1' => '/liga/ligue-1',
            'kosovo/superliga' => '/liga/superliga-kosova',
            'live' => '/nogomet',
        ];
        foreach (['https://rezultati.net', 'https://www.rezultati.net'] as $root) {
            foreach ($destinations as $path => $target) {
                foreach (['', '/', '/?load-scores&tz='] as $suffix) {
                    $this->get("$root/soccer/$path$suffix")->assertStatus(301)
                        ->assertHeader('Location', 'https://rezultati.net'.$target);
                }
            }
            foreach (['nepal', 'summer-olympics-2012', 'summer-olympics-2012-women',
                'summer-olympics-2012/concacaf-qualification-group-b'] as $path) {
                $this->get("$root/soccer/$path/")->assertStatus(410)->assertHeaderMissing('Location')
                    ->assertSee('Ova nogometna stranica trajno je uklonjena.')->assertSee('noindex, follow');
            }
            foreach (['africa-cup-of-nations-u17', 'germany', 'austria/bundesliga',
                'germany/bundesliga/results', 'spain/laliga-santander-2019-2020', 'croatia/2nd-league',
                'europa-league/group-j', 'england/premier-league-2020-2021'] as $path) {
                $this->get("$root/soccer/$path/")->assertNotFound()->assertHeaderMissing('Location');
            }
        }
        $this->get('https://www.rezultati.net/nogomet')->assertRedirect('https://rezultati.net/nogomet');
    }

    public function test_league_sitemap_is_valid_unique_provider_free_and_has_no_tablica_urls(): void
    {
        $response = $this->get('/sitemap-leagues.xml')->assertOk();
        $xml = simplexml_load_string($response->getContent());

        $this->assertNotFalse($xml);
        $locations = [];
        foreach ($xml->url as $url) {
            $locations[] = (string) $url->loc;
        }

        $this->assertNotContains('https://rezultati.net/strijelci', $locations);
        $corePaths = ['', '/nogomet', '/kosarka', '/tenis', '/utakmice-danas', '/blog', '/igraci/balkan'];
        $this->assertCount(count($corePaths) + 2 * count(SitemapLeaguePolicy::SLUGS), $locations);
        $this->assertCount(count(array_unique($locations)), $locations);
        $this->assertSame([], array_values(array_filter(
            $locations,
            static fn (string $location): bool => preg_match('#/tablica(?:/|$)#', $location) === 1,
        )));

        foreach ($corePaths as $path) {
            $this->assertContains('https://rezultati.net'.$path, $locations);
        }

        foreach (SitemapLeaguePolicy::SLUGS as $slug) {
            $this->assertContains("https://rezultati.net/liga/{$slug}", $locations);
            $this->assertContains("https://rezultati.net/liga/{$slug}/raspored", $locations);
            $this->assertNotContains("https://rezultati.net/liga/{$slug}/strijelci", $locations);
        }

        foreach ($locations as $location) {
            $parts = parse_url($location);
            $this->assertIsArray($parts);
            $this->assertSame('https', $parts['scheme'] ?? null);
            $this->assertSame('rezultati.net', $parts['host'] ?? null);
            $this->assertDoesNotMatchRegularExpression('#/(?:liga|tim)/[0-9]+(?:/|$)#', $parts['path'] ?? '');
        }
    }

    public function test_verified_final_archives_require_a_complete_season(): void
    {
        DB::beginTransaction();
        try {
            foreach (['hnl' => 10, 'la-liga' => 20, 'premier-league' => 20, 'bundesliga' => 18] as $slug => $clubs) {
                $leagueId = DB::table('leagues')->where('api_league_id', self::API_LEAGUE_IDS[$slug])->value('id');
                foreach (range(1, $clubs) as $rank) {
                    $teamId = DB::table('teams')->insertGetId([
                        'api_team_id' => 9100000 + 100 * self::API_LEAGUE_IDS[$slug] + $rank, 'name' => "$slug $rank",
                    ]);
                    DB::table('standings')->insert(['league_id' => $leagueId, 'season' => 2025, 'team_id' => $teamId,
                        'rank' => $rank, 'played' => $slug === 'hnl' ? 36 : 38]);
                }
            }
            $this->get('/sitemap-leagues.xml')->assertOk()->assertSee('hnl?sezona=2025')
                ->assertSee('la-liga?sezona=2025')->assertSee('premier-league?sezona=2025')->assertDontSee('bundesliga?sezona=2025');
            foreach (['hnl' => ['played' => 35], 'la-liga' => ['rank' => 2], 'premier-league' => ['season' => 2026]] as $slug => $change) {
                $leagueId = DB::table('leagues')->where('api_league_id', self::API_LEAGUE_IDS[$slug])->value('id');
                DB::table('standings')->where('league_id', $leagueId)->where('rank', 1)->update($change);
            }
            $this->get('/sitemap-leagues.xml')->assertOk()->assertDontSee('?sezona=2025');
        } finally {
            DB::rollBack();
        }
    }

    public function test_sitemap_index_child_structure_is_unchanged(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk();
        $xml = simplexml_load_string($response->getContent());

        $this->assertNotFalse($xml);
        $locations = [];
        foreach ($xml->sitemap as $sitemap) {
            $locations[] = (string) $sitemap->loc;
        }

        $this->assertSame([
            'https://rezultati.net/sitemap-leagues.xml',
            'https://rezultati.net/sitemap-teams.xml',
            'https://rezultati.net/sitemap-blog.xml',
            'https://rezultati.net/sitemap-matches.xml',
        ], $locations);
    }

    private function createMinimalLeaguePageSchema(): void
    {
        if (! Schema::hasTable('leagues')) {
            Schema::create('leagues', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('api_league_id')->unique();
                $table->string('name');
                $table->string('country')->nullable();
                $table->unsignedInteger('current_season')->nullable();
                $table->string('logo_url')->nullable();
            });
            $this->createdTables[] = 'leagues';
        }

        if (! Schema::hasTable('fixtures')) {
            Schema::create('fixtures', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('league_id');
                $table->unsignedSmallInteger('season')->nullable();
                $table->dateTime('kick_off')->nullable();
                $table->string('round')->nullable();
                $table->string('status_short')->nullable();
                $table->string('status_long')->nullable();
            });
            $this->createdTables[] = 'fixtures';
        }

        if (! Schema::hasTable('teams')) {
            Schema::create('teams', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('api_team_id')->unique();
                $table->string('name');
            });
            $this->createdTables[] = 'teams';
        }

        if (! Schema::hasTable('standings')) {
            Schema::create('standings', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('league_id');
                $table->unsignedSmallInteger('season')->nullable();
                $table->unsignedBigInteger('team_id')->nullable();
                $table->unsignedInteger('rank')->nullable();
                $table->unsignedInteger('played')->nullable();
            });
            $this->createdTables[] = 'standings';
        }

        if (! Schema::hasTable('player_stats')) {
            Schema::create('player_stats', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('league_id');
                $table->string('season')->nullable();
                $table->unsignedInteger('goals')->default(0);
            });
            $this->createdTables[] = 'player_stats';
        }
    }
}
