<?php
use Illuminate\Support\Facades\Route;
use App\Support\FootballFixtureStatus;
use App\Support\MatchRoute;
use App\Support\SitemapLeaguePolicy;
use App\Support\SitemapDates;
use App\Support\LeagueScorerData;
use App\Support\ScorerBoards;
use App\Livewire\MatchDetail;
use App\Livewire\LeaguePage;
use App\Livewire\TopScorers;
use App\Livewire\TeamPage;
use App\Livewire\Search;
use App\Livewire\Blog;
use App\Http\Controllers\LegacySoccerController;
use App\Http\Controllers\OgImageController;
use App\Http\Controllers\SeoHubController;
use App\Livewire\BlogPost;
use App\Livewire\BalkanPlayers;
use App\Livewire\PlayerProfile;
use App\Livewire\RefereeStats;
use App\Support\LeagueSchedulePage;
use App\Livewire\LeagueScorers;

Route::get('/', fn() => view('home', ['sport' => 'football', 'initialTab' => 'live']));
Route::get('/nogomet', [SeoHubController::class, 'sport'])->defaults('sport', 'football')->name('hub.football');
Route::get('/utakmice-danas', [SeoHubController::class, 'today'])->name('hub.today');

Route::get('/soccer/{path}', LegacySoccerController::class)->where('path', '.+');
Route::get('/kosarka', [SeoHubController::class, 'sport'])->defaults('sport', 'basketball')->name('hub.basketball');
Route::get('/tenis', [SeoHubController::class, 'sport'])->defaults('sport', 'tennis')->name('hub.tennis');
Route::get('/jucer', fn() => view('home', ['sport' => 'football', 'initialTab' => 'yesterday']));
Route::get('/sutra', fn() => view('home', ['sport' => 'football', 'initialTab' => 'tomorrow']));

// Legacy numeric ID route (keep for backwards compatibility)
Route::get('/utakmica/{id}', MatchDetail::class)
    ->where('id', '[0-9]+')
    ->name('match.detail');

// SEO-friendly match URL: /utakmica/dinamo-zagreb-vs-hajduk-split-22-03-2026
Route::get('/utakmica/{slug}', MatchDetail::class)
    ->where('slug', '[a-z0-9\-]+-vs-[a-z0-9\-]+-[0-9]{2}-[0-9]{2}-[0-9]{4}')
    ->name('match.show');

Route::get('/strijelci', TopScorers::class)->name('top.scorers');
Route::get('/tim/{slug}', TeamPage::class)->name('team.page');
Route::get('/liga/superliga-srbije', fn () => redirect()->route('league.page', ['slug' => 'superliga-srbija'], 301));
Route::get('/liga/euroleague', fn () => redirect()->route('league.evroliga', status: 301));
Route::get('/liga/aba-league', fn () => redirect()->route('league.aba', status: 301));
Route::get('/liga/evroliga', [SeoHubController::class, 'basketballLeague'])
    ->defaults('slug', 'evroliga')->name('league.evroliga');
Route::get('/liga/aba-liga', [SeoHubController::class, 'basketballLeague'])
    ->defaults('slug', 'aba-liga')->name('league.aba');
Route::get('/liga/{slug}', LeaguePage::class)->name('league.page');

// Legacy standings sub-pages now resolve directly to the canonical league page.
Route::get('/liga/{slug}/tablica', fn (string $slug) => redirect()->route(
    'league.page',
    ['slug' => $slug],
    301,
))->where('slug', SitemapLeaguePolicy::routePattern())->name('league.table');
Route::get('/liga/{slug}/raspored', fn (string $slug) => (new LeagueSchedulePage())->show($slug))->name('league.schedule');
Route::get('/liga/{slug}/strijelci', LeagueScorers::class)->name('league.scorers');
Route::get('/tablica/{slug}', fn (string $slug) => redirect()->route(
    'league.page',
    ['slug' => $slug],
    301,
))->where('slug', SitemapLeaguePolicy::routePattern())->name('table.show');
Route::get('/pretraga', Search::class)->name('search');
Route::get('/og/match', [OgImageController::class, 'matchImage'])->name('og.match-image');

Route::get('/kolacici', fn() => view('kolacici'))->name('kolacici');
Route::get('/cookie-politika', fn() => redirect('/kolacici', 301));
Route::get('/o-nama', fn() => view('o-nama'))->name('o-nama');
Route::get('/kontakt', fn() => view('kontakt'))->name('kontakt');
Route::get('/pravila-privatnosti', fn() => view('pravila-privatnosti'))->name('pravila-privatnosti');
Route::get('/uvjeti-koristenja', fn() => view('uvjeti-koristenja'))->name('uvjeti-koristenja');

Route::get('/blog', Blog::class)->name('blog');
Route::get('/blog/{slug}', BlogPost::class)->name('blog.post');
Route::get('/igraci/balkan', BalkanPlayers::class)->name('balkan.players');
Route::get('/igraci/{slug}', PlayerProfile::class)->name('player.profile');
Route::get('/sudija', RefereeStats::class)->name('referee.list');
Route::get('/sudija/{slug}', RefereeStats::class)->name('referee.show');

// ─────────────────────────────────────────
// SITEMAP INDEX
// ─────────────────────────────────────────
Route::get('/sitemap.xml', function () {
    $sitemaps = [
        ['loc' => url('/sitemap-leagues.xml')],
        ['loc' => url('/sitemap-teams.xml')],
        ['loc' => url('/sitemap-blog.xml')],
        ['loc' => url('/sitemap-matches.xml')],
    ];

    $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    $dates = SitemapDates::read();
    foreach ($sitemaps as $sm) {
        $xml .= "  <sitemap>\n";
        $xml .= "    <loc>{$sm['loc']}</loc>\n";
        if ($date = SitemapDates::date($dates, $sm['loc'])) {
            $xml .= "    <lastmod>{$date}</lastmod>\n";
        }
        $xml .= "  </sitemap>\n";
    }
    $xml .= '</sitemapindex>';

    return response($xml, 200)->header('Content-Type', 'application/xml');
})->name('sitemap.index');

// ─────────────────────────────────────────
// SITEMAP: LEAGUES
// ─────────────────────────────────────────
Route::get('/sitemap-leagues.xml', function () {
    $urls = collect();

    // Core pages
    $urls->push(['loc' => url('/'),                 'changefreq' => 'always', 'priority' => '1.0']);
    $urls->push(['loc' => url('/nogomet'),          'changefreq' => 'hourly', 'priority' => '0.9']);
    $urls->push(['loc' => url('/kosarka'),          'changefreq' => 'hourly', 'priority' => '0.9']);
    $urls->push(['loc' => url('/tenis'),            'changefreq' => 'hourly', 'priority' => '0.9']);
    $urls->push(['loc' => url('/utakmice-danas'),   'changefreq' => 'hourly', 'priority' => '0.9']);
    if (\Illuminate\Support\Facades\Schema::hasTable('basketball_games') && \App\Models\BasketballGame::where('league_name', 'Euroleague')->exists()) {
        $urls->push(['loc' => url('/liga/evroliga'), 'changefreq' => 'daily', 'priority' => '0.8']);
    }
    if (\Illuminate\Support\Facades\Schema::hasTable('basketball_games') && \App\Models\BasketballGame::where('league_name', 'ABA League')->exists()) {
        $urls->push(['loc' => url('/liga/aba-liga'), 'changefreq' => 'daily', 'priority' => '0.8']);
    }
    $urls->push(['loc' => url('/blog'),             'changefreq' => 'daily',  'priority' => '0.9']);
    if (ScorerBoards::overview(ScorerBoards::season())) {
        $urls->push(['loc' => url('/strijelci'), 'changefreq' => 'weekly', 'priority' => '0.8']);
    }
    $urls->push(['loc' => url('/igraci/balkan'), 'changefreq' => 'weekly', 'priority' => '0.7']);

    // Canonical league landing pages and supported sub-pages.
    $leagues = SitemapLeaguePolicy::SLUGS;
    $scorerSlugs = LeagueScorerData::sitemapSlugs();
    $resultSlugs = SitemapLeaguePolicy::resultSlugs();
    foreach (SitemapLeaguePolicy::finalArchiveUrls() as $archiveUrl) {
        $urls->push(['loc' => $archiveUrl, 'changefreq' => 'yearly', 'priority' => '0.6']);
    }

    foreach ($leagues as $slug) {
        $urls->push(['loc' => url("/liga/{$slug}"), 'changefreq' => 'hourly', 'priority' => '0.8']);
        $urls->push(['loc' => url("/liga/{$slug}/raspored"), 'changefreq' => 'daily', 'priority' => '0.7']);
        if (in_array($slug, $resultSlugs, true)) {
            $urls->push(['loc' => url("/liga/{$slug}/raspored").'?prikaz=rezultati', 'changefreq' => 'daily', 'priority' => '0.7']);
        }
        if (in_array($slug, $scorerSlugs, true)) {
            $urls->push(['loc' => url("/liga/{$slug}/strijelci"), 'changefreq' => 'weekly', 'priority' => '0.7']);
        }
    }

    $urls = $urls->toArray();
    $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    $dates = SitemapDates::read();
    foreach ($urls as $url) {
        $url['lastmod'] = SitemapDates::date($dates, $url['loc']);
        $xml .= "  <url>\n";
        $xml .= "    <loc>" . htmlspecialchars($url['loc']) . "</loc>\n";
        if (!empty($url['lastmod'])) $xml .= "    <lastmod>{$url['lastmod']}</lastmod>\n";
        $xml .= "    <changefreq>{$url['changefreq']}</changefreq>\n";
        $xml .= "    <priority>{$url['priority']}</priority>\n";
        $xml .= "  </url>\n";
    }
    $xml .= '</urlset>';
    return response($xml, 200)->header('Content-Type', 'application/xml');
})->name('sitemap.leagues');

// ─────────────────────────────────────────
// SITEMAP: TEAMS (Balkan + top5 only)
// ─────────────────────────────────────────
Route::get('/sitemap-teams.xml', function () {
    // Balkan countries + top5 European leagues
    $balkanCountries = ['Croatia', 'Bosnia', 'Serbia', 'Slovenia', 'Montenegro', 'Macedonia'];
    $top5LeagueIds   = [39, 140, 135, 78, 61];      // PL, La Liga, Serie A, Bundesliga, Ligue 1
    $euCupLeagueIds  = [2, 3, 848];                   // UCL, UEL, UECL

    // Get league IDs for Balkan countries
    $balkanLeagueIds = \App\Models\League::whereIn('country', $balkanCountries)
        ->pluck('id');

    // Get league IDs for top5 + cups (by api_league_id)
    $top5DbIds = \App\Models\League::whereIn('api_league_id', array_merge($top5LeagueIds, $euCupLeagueIds))
        ->pluck('id');

    $allRelevantLeagueIds = $balkanLeagueIds->merge($top5DbIds)->unique()->values();

    // Get teams that appear in fixtures for these leagues (last 2 seasons)
    $teamIds = \App\Models\Fixture::whereIn('league_id', $allRelevantLeagueIds)
        ->where('season', '>=', 2024)
        ->select(['home_team_id', 'away_team_id'])
        ->get()
        ->flatMap(fn($f) => [$f->home_team_id, $f->away_team_id])
        ->unique();

    // Keep existing destinations. Add Kosovo clubs from the current table only,
    // since historical opponents may have no current domestic summary.
    $kosovo = \App\Models\Standing::whereHas('league', fn ($q) => $q->where('api_league_id', 664))
        ->where('season', \App\Support\ScorerBoards::season())->where('played', '>', 0)->pluck('team_id');
    $teams = \App\Models\Team::whereIn('id', $teamIds->merge($kosovo)->unique())
        ->get(['id', 'api_team_id', 'slug']);

    $urls = \App\Support\ClubRoute::slugs($teams)->unique()->map(fn($slug) => [
        'loc'        => url("/tim/{$slug}"),
        'changefreq' => 'daily',
        'priority'   => '0.6',
    ])->toArray();

    $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as $url) {
        $xml .= "  <url>\n";
        $xml .= "    <loc>" . htmlspecialchars($url['loc']) . "</loc>\n";
        if (!empty($url['lastmod'])) {
            $xml .= "    <lastmod>{$url['lastmod']}</lastmod>\n";
        }
        $xml .= "    <changefreq>{$url['changefreq']}</changefreq>\n";
        $xml .= "    <priority>{$url['priority']}</priority>\n";
        $xml .= "  </url>\n";
    }
    $xml .= '</urlset>';
    return response($xml, 200)->header('Content-Type', 'application/xml');
})->name('sitemap.teams');

// ─────────────────────────────────────────
// SITEMAP: BLOG POSTS
// ─────────────────────────────────────────
Route::get('/sitemap-blog.xml', function () {
    $urls = \App\Models\Post::where('published', 1)
        ->select(['slug', 'updated_at'])
        ->get()
        ->map(fn($p) => [
            'loc'        => url("/blog/{$p->slug}"),
            'changefreq' => 'monthly',
            'priority'   => '0.7',
            'lastmod'    => $p->updated_at?->toAtomString(),
        ])->toArray();

    $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as $url) {
        $xml .= "  <url>\n";
        $xml .= "    <loc>" . htmlspecialchars($url['loc']) . "</loc>\n";
        if (!empty($url['lastmod'])) {
            $xml .= "    <lastmod>{$url['lastmod']}</lastmod>\n";
        }
        $xml .= "    <changefreq>{$url['changefreq']}</changefreq>\n";
        $xml .= "    <priority>{$url['priority']}</priority>\n";
        $xml .= "  </url>\n";
    }
    $xml .= '</urlset>';
    return response($xml, 200)->header('Content-Type', 'application/xml');
})->name('sitemap.blog');

// ─────────────────────────────────────────
// SITEMAP: MATCHES (recent 30d + next 7d)
// ─────────────────────────────────────────
Route::get('/sitemap-matches.xml', function () {
    $now = now()->toImmutable();
    $from = $now->subDays(30);
    $to   = $now->addDays(7);

    $fixtures = \App\Models\Fixture::with(['homeTeam', 'awayTeam'])
        ->whereBetween('kick_off', [$from, $to])
        ->whereNotNull('home_team_id')
        ->whereNotNull('away_team_id')
        ->select(['id', 'home_team_id', 'away_team_id', 'kick_off', 'status_short', 'updated_at'])
        ->get()
        ->reject(fn ($fixture) => FootballFixtureStatus::isOverdue($fixture->status_short, $fixture->kick_off, $now));

    $fixtures = MatchRoute::filterRoutableSitemapFixtures($fixtures);

    $urls = $fixtures->map(function ($f) {
        $slug = MatchRoute::slugFor($f);
        if (!$slug) return null;

        return [
            'loc'        => url("/utakmica/{$slug}"),
            'changefreq' => FootballFixtureStatus::isCompleted($f->status_short) ? 'monthly' : 'hourly',
            'priority'   => '0.7',
            'lastmod'    => $f->updated_at?->toAtomString(),
        ];
    })->filter()->values()->toArray();

    $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ($urls as $url) {
        $xml .= "  <url>\n";
        $xml .= "    <loc>" . htmlspecialchars($url['loc']) . "</loc>\n";
        if (!empty($url['lastmod'])) {
            $xml .= "    <lastmod>{$url['lastmod']}</lastmod>\n";
        }
        $xml .= "    <changefreq>{$url['changefreq']}</changefreq>\n";
        $xml .= "    <priority>{$url['priority']}</priority>\n";
        $xml .= "  </url>\n";
    }
    $xml .= '</urlset>';
    return response($xml, 200)->header('Content-Type', 'application/xml');
})->name('sitemap.matches');

// ─────────────────────────────────────────
// HELPERS
// ─────────────────────────────────────────

// ─────────────────────────────────────────

// ─────────────────────────────────────────
// AFFILIATE
// ─────────────────────────────────────────
Route::get("/go/meridian", function () {
    $btag = config("app.meridian_btag");
    $url = "https://meridianbet.ba/sr/registracija";
    if ($btag) {
        $url .= "?btag=" . urlencode($btag);
    }
    return redirect()->away($url);
})->name("go.meridian");
// RSS FEED
// ─────────────────────────────────────────
use App\Http\Controllers\FeedController;

Route::get('/feed', [FeedController::class, 'rss'])->name('feed.rss');
Route::get('/rss', [FeedController::class, 'rss'])->name('feed.rss.alt');
Route::get('/feed.xml', [FeedController::class, 'rss'])->name('feed.xml');

// ─────────────────────────────────────────
// ADMIN PANEL
// ─────────────────────────────────────────
use App\Http\Controllers\Admin\PostController;
use App\Http\Middleware\AdminAuth;

Route::get('/admin/login', fn() => view('admin.login'))->name('admin.login');
Route::post('/admin/login', function(\Illuminate\Http\Request $request) {
    $token = config('app.admin_token');
    if ($request->input('password') === $token) {
        session(['admin_authenticated' => true]);
        return redirect()->route('admin.posts.index');
    }
    return back()->withErrors(['password' => 'Pogresna lozinka.']);
})->name('admin.login.post');

Route::post('/admin/logout', function() {
    session()->forget('admin_authenticated');
    return redirect()->route('admin.login');
})->name('admin.logout');

Route::middleware(AdminAuth::class)->prefix('admin')->name('admin.')->group(function () {
    Route::resource('posts', PostController::class);
});
