<?php
namespace App\Support;

use App\Models\Fixture;
use App\Models\League;
use Carbon\CarbonInterface;
use Illuminate\Support\HtmlString;

/**
 * Dedicated league schedule page: /liga/{slug}/raspored
 * Shows upcoming + recent fixtures for the league.
 */
final class LeagueSchedulePage
{
    private string $slug;
    private League $league;
    private array $upcomingFixtures = [];
    private array $recentFixtures = [];
    private bool $resultsOnly;
    private int $resultsPage = 1;
    private ?string $requestedRound = null;
    private array $roundLinks = [];
    private int $activeRound = 0;
    private array $catchUps = [];

    public function show(string $slug)
    {
        if (request()->has('_round') && (request()->query('_round') !== '1' || !request()->wantsJson())) {
            return redirect()->to(request()->fullUrlWithoutQuery('_round'))->header('Vary', 'Accept');
        }
        $this->slug = $slug;
        abort_unless(LeagueRoute::hasSchedule($slug), 404);
        $this->league = LeagueRoute::resolve($slug, LeagueRoute::id($slug));
        $this->resultsOnly = request()->query('prikaz') === 'rezultati';
        if ($this->resultsOnly) {
            $page = filter_var(request()->query('stranica', 1), FILTER_VALIDATE_INT);
            abort_unless($page > 0 && $page <= intdiv(PHP_INT_MAX, 30), 404);
            $this->resultsPage = $page;
        }
        $round = request()->query('kolo');
        abort_if(request()->has('kolo') && (!is_string($round) || $round === '' || request()->has('stranica')), 404);
        $this->requestedRound = $round;
        return $this->render();
    }

    protected function loadFixtures(?int $fixtureSeason, CarbonInterface $now, bool $archive, bool $confirmedOnly, ?array &$featured): void
    {
        if ($fixtureSeason === null) {
            abort_if($this->resultsPage > 1 || $this->requestedRound !== null, 404);
            $this->upcomingFixtures = $this->recentFixtures = [];

            return;
        }

        $liveStatuses = ScheduleRounds::LIVE;

        $mapFixture = function ($f) use ($liveStatuses) {
            $isFT   = in_array($f->status_short, LeagueSeason::RESULTS);
            $isLive = in_array($f->status_short, $liveStatuses);
            $isHT   = $f->status_short === 'HT';

            if ($isFT)            { $sh = $f->score?->home_fulltime ?? $f->score?->goals_home; $sa = $f->score?->away_fulltime ?? $f->score?->goals_away; }
            elseif ($isLive || $isHT) { $sh = $f->score?->goals_home ?? $f->score?->home_fulltime; $sa = $f->score?->goals_away ?? $f->score?->away_fulltime; }
            else                  { $sh = null; $sa = null; }

            return [
                'id'             => $f->id,
                'status_short'   => $f->status_short,
                'elapsed_minute' => $f->elapsed_minute,
                'kick_off'       => $f->kick_off,
                'home_team_name' => CompetitionNames::side($f, 'home', $this->league) ?? 'N/A',
                'home_team_logo' => $f->homeTeam?->logo_url,
                'away_team_name' => CompetitionNames::side($f, 'away', $this->league) ?? 'N/A',
                'away_team_logo' => $f->awayTeam?->logo_url,
                'home_team_slug' => $f->homeTeam?->slug,
                'away_team_slug' => $f->awayTeam?->slug,
                'score_home'     => $sh,
                'score_away'     => $sa,
                'is_live'        => $isLive || $isHT,
                'is_ft'          => $isFT,
                'round'          => $f->round,
            ];
        };

        $fixtures = Fixture::with(['homeTeam', 'awayTeam', 'score'])
            ->where('league_id', $this->league->id)->where('season', $fixtureSeason);

        $upcoming = collect();
        $finished = (clone $fixtures)
            ->whereIn('status_short', LeagueSeason::RESULTS)
            ->where('kick_off', '<=', $now)
            ->orderByDesc('kick_off')->orderByDesc('id');
        if ($this->resultsOnly) {
            [$pages, $default] = ResultRounds::pages((clone $finished)->toBase()->get(['id', 'round', 'kick_off']));
            $this->activeRound = $default;
            if ($this->requestedRound !== null) {
                $index = array_search($this->requestedRound, array_column($pages, 'key'), true);
                abort_if($index === false, 404);
                $this->activeRound = $index;
            } elseif ($this->resultsPage > 1) {
                // Existing numbered links still open a results page. Page one
                // is the default even when an advanced round is above it.
                $indices = array_values(array_diff(array_keys($pages), [$default]));
                $this->activeRound = $indices[$this->resultsPage - 2] ?? abort(404);
            }
            $this->roundLinks = [];
            foreach ($pages as $i => $page) {
                $query = '?prikaz=rezultati';
                if ($i !== $default) {
                    $query .= str_starts_with($pages[0]['key'], 'ostalo-')
                        ? '&stranica='.($i + 1) : '&kolo='.rawurlencode($page['key']);
                }
                $this->roundLinks[] = ['label' => $page['label'], 'query' => $query];
            }
            $recent = $finished->whereKey($pages[$this->activeRound]['ids'] ?? [])->get();
        } else {
            [$pages, $default] = $archive ? [[], ''] : ScheduleRounds::pages($fixtures, $confirmedOnly, $now, $featured);
            $key = $this->requestedRound ?? $default;
            if ($this->requestedRound !== null && !isset($pages[$key])) {
                // A bookmarked schedule round may have moved entirely to results.
                foreach ((clone $finished)->reorder()->distinct()->pluck('round') as $round) {
                    if (filled($round) && ResultRounds::identity($round)['key'] === $key) {
                        abort(new \Illuminate\Http\RedirectResponse(
                            url('/liga/'.$this->slug.'/raspored').'?prikaz=rezultati&kolo='.rawurlencode($key)
                        ));
                    }
                }
                abort(404);
            }
            $this->roundLinks = [];
            foreach ($pages as $page) {
                $query = (string) $page['key'] === $default ? '' : '?kolo='.rawurlencode($page['key']);
                $this->roundLinks[] = [
                    'label' => $page['label'], 'query' => '/liga/'.$this->slug.'/raspored'.$query,
                    'key' => (string) $page['key'],
                ];
            }
            $this->activeRound = array_search($key, array_column($this->roundLinks, 'key'), true) ?: 0;
            $recent = collect();
            if ($pages) {
                $page = $pages[$key];
                // Keep kickoff order within each group, with live and upcoming
                // games above the rest on the schedule only.
                $pending = array_fill_keys($page['ids'], true);
                $featuredIds = array_column($featured['matches'] ?? [], 'id');
                if ($featured && $key === (string) $featured['number'] && !array_diff($page['ids'], $featuredIds)) {
                    $featured['matches'] = collect($featured['matches'])
                        ->sortBy(fn ($match) => !isset($pending[$match['id']]))->values()->all();
                    $links = array_column($this->roundLinks, 'query', 'key');
                    foreach ($featured['rearranged'] as $match) {
                        if (isset($links[$match['round']])) {
                            $this->catchUps[] = $match + ['query' => $links[$match['round']]];
                        }
                    }
                    $featured['rearranged'] = [];
                } else {
                    $featured = null;
                    $upcoming = ScheduleRounds::fixtures($fixtures, $page, $now)
                        ->sortBy(fn ($match) => !isset($pending[$match->id]))->values();
                }
            }
            if (!$pages || empty($pages[$key]['rounds'])) {
                $recent = $finished->whereNotIn('id', $featured['ids'] ?? [])->limit(6)->get();
            }
        }

        // HNL's scheduled links keep their identity if the kickoff date moves.
        $paths = MatchRoute::pathsFor($upcoming->concat($recent));
        if ($this->slug === 'hnl') {
            foreach ($upcoming as $fixture) {
                if (in_array($fixture->status_short, ['NS', 'TBD'], true)) {
                    $paths->put($fixture->id, route('match.detail', $fixture->id, false));
                }
            }
        }
        $row = fn (Fixture $fixture) => $mapFixture($fixture) + ['match_url' => $paths[$fixture->id]];
        $this->upcomingFixtures = $upcoming->map($row)->all();
        $this->recentFixtures = $recent->map($row)->all();
    }

    private function latestResult(CarbonInterface $now): ?Fixture
    {
        return Fixture::where('league_id', $this->league->id)
            ->whereBetween('season', [1000, 9998])->whereIn('status_short', LeagueSeason::RESULTS)
            ->where('kick_off', '<=', $now)->orderByDesc('season')->orderByDesc('kick_off')
            ->first(['season', 'kick_off']);
    }

    protected function buildSchemaBlocks(string $leagueName, string $canonicalUrl): array
    {
        $slug         = $this->slug;
        $leagueUrl    = "https://rezultati.net/liga/{$slug}";

        $breadcrumb = [
            '@context' => 'https://schema.org',
            '@type'    => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Rezultati',   'item' => 'https://rezultati.net'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $leagueName,   'item' => $leagueUrl],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $this->resultsOnly ? 'Rezultati' : 'Raspored', 'item' => $canonicalUrl],
            ],
        ];

        return [
            json_encode($breadcrumb, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        ];
    }

    private function render()
    {
        $regional = LeagueRoute::regional($this->slug);
        $recentSeasonOnly = LeagueSeason::requiresRecentFixtures($this->slug);
        $now = now();
        $latestResult = $recentSeasonOnly || $this->resultsOnly ? null : $this->latestResult($now);
        $fixtureSeason = match (true) {
            $this->resultsOnly => LeagueSeason::completedSeasons([$this->league->id], $now)->get($this->league->id),
            $recentSeasonOnly => LeagueSeason::recentStart($this->league),
            default => $latestResult?->season,
        };
        $fixtureSeason = $fixtureSeason === null ? null : (int) $fixtureSeason;
        $archive = $latestResult !== null && $latestResult->kick_off->lt($now->copy()->subDays(LeagueSeason::RECENT_DAYS))
            && !LeagueSeason::hasReturnFixture($this->league, $fixtureSeason, $now);
        $leagueRound = $this->resultsOnly ? null : LeagueRound::forPage($this->slug, $this->league, $fixtureSeason);
        $this->loadFixtures($fixtureSeason, $now, $archive, $recentSeasonOnly, $leagueRound);

        $leagueName   = LeagueRoute::title($this->slug, $this->league->name);
        $season = LeagueSeason::format($fixtureSeason);
        $metaTitle = match (true) {
            $fixtureSeason === null => "{$leagueName} Raspored — Dostupnost podataka | rezultati.net",
            $archive => "{$leagueName} {$season} Raspored — Arhiva rezultata | rezultati.net",
            default => "{$leagueName} {$season} Raspored — Sljedeće & Prethodne Utakmice | rezultati.net",
        };
        $metaDescription = match (true) {
            $fixtureSeason === null => "Raspored {$leagueName}. Podaci za aktualnu sezonu još nisu potvrđeni.",
            $archive => "{$leagueName} {$season}. Dostupni arhivski rezultati na rezultati.net.",
            default => "{$leagueName} {$season}. Dostupni termini i rezultati na rezultati.net.",
        };
        $canonicalUrl = url("/liga/{$this->slug}/raspored");
        $suffix = '';
        if ($this->resultsOnly) {
            $selected = $this->roundLinks[$this->activeRound] ?? null;
            $query = $selected['query'] ?? '?prikaz=rezultati';
            if ($query !== '?prikaz=rezultati') {
                $suffix = ' · '.(str_contains($query, '&stranica=') ? 'Stranica '.$this->resultsPage : $selected['label']);
            }
            $metaTitle = "{$leagueName} Rezultati {$season}{$suffix} | rezultati.net";
            $metaDescription = empty($this->recentFixtures)
                ? "{$leagueName} — trenutačno nema dostupnih rezultata."
                : ($archive ? 'Arhiva' : 'Rezultati')." · {$leagueName} {$season}{$suffix}. Odigrane utakmice, datumi i rezultati po klubovima.";
            $canonicalUrl .= $query;
        } elseif ($this->roundLinks) {
            $selected = $this->roundLinks[$this->activeRound];
            $canonicalUrl = url($selected['query']);
            $suffix = ' · '.$selected['label'];
            $metaTitle = "{$leagueName} {$season} Raspored{$suffix} | rezultati.net";
            $metaDescription = "{$leagueName} {$season}. {$selected['label']} — utakmice, termini i dostupni rezultati.";
        }

        $html = view('livewire.league-schedule', [
            'slug' => $this->slug,
            'league' => $this->league,
            'resultsOnly' => $this->resultsOnly,
            'upcomingFixtures' => $this->upcomingFixtures,
            'recentFixtures' => $this->recentFixtures,
            'season'     => $season,
            'roundLinks' => $this->roundLinks,
            'catchUps' => $this->catchUps,
            'activeRound' => $this->activeRound,
            'resultsSuffix' => $suffix,
            'leagueName' => $leagueName,
            'leagueRound' => $leagueRound,
            'regionalLeague' => $regional,
            'archive' => $archive,
            'seasonAvailable' => $fixtureSeason !== null,
        ])->render();
        $meta = [
            'metaTitle'       => $metaTitle,
            'metaDescription' => $metaDescription,
            'robots'          => $this->resultsOnly && empty($this->recentFixtures) ? 'noindex, follow' : 'index, follow',
            'ogImage'         => $this->league->logo_url ?: null,
            'canonicalUrl'    => $canonicalUrl,
            'schemaBlocks'    => $this->buildSchemaBlocks($leagueName, $canonicalUrl),
        ];

        if (request()->query('_round') === '1') {
            return response()->json(['html' => $html, 'meta' => $meta], 200, [
                'Cache-Control' => 'private, no-store',
                'X-Robots-Tag' => 'noindex',
                'Vary' => 'Accept',
            ]);
        }

        return view('layouts.app', $meta + ['slot' => new HtmlString($html), 'roundPage' => true]);
    }
}
