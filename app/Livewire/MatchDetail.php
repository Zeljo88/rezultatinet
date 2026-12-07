<?php
// Updated MatchDetail.php
namespace App\Livewire;

use App\Support\CompetitionNames;

use App\Models\Fixture;
use App\Models\FixtureLineup;
use App\Support\FootballFixtureStatus;
use App\Support\MatchRoute;
use App\Support\MatchLeagueContext;
use App\Support\SportsEventStatus;
use Illuminate\Http\RedirectResponse;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

#[Layout('layouts.app')]
class MatchDetail extends Component
{
    public Fixture $fixture;
    private ?string $canonicalUrl = null;
    public string $pageTitle = 'Detalji utakmice';
    public array $h2h = [];
    public string $activeTab = 'events'; // events | lineups | h2h
    public ?FixtureLineup $homeLineup = null;
    public ?FixtureLineup $awayLineup = null;

    public function mount(string|int $id = null, string $slug = null): void
    {
        if ($id !== null && is_numeric($id)) {
            // Legacy numeric ID route: /utakmica/12345
            $this->fixture = Fixture::with([
                'homeTeam', 'awayTeam', 'score', 'league', 'events'
            ])->findOrFail($id);
            if (request()->routeIs('match.detail') && $this->getCanonicalUrl() !== route('match.detail', $this->fixture->id)) {
                // The date in the destination can change while the fixture is still pending.
                $permanent = in_array($this->fixture->status_short, FootballFixtureStatus::COMPLETED, true);
                abort(new RedirectResponse($this->getCanonicalUrl(), $permanent ? 301 : 302));
            }
        } elseif ($slug !== null || ($id !== null && !is_numeric($id))) {
            // SEO slug route: /utakmica/dinamo-zagreb-vs-hajduk-split-22-03-2026
            $this->fixture = $this->resolveBySlug($slug ?? $id);
            if (request()->routeIs('match.show') && MatchRoute::isRescheduledSlug($slug ?? $id)
                && $this->getCanonicalUrl() !== route('match.show', $slug ?? $id)) {
                $final = FootballFixtureStatus::isCompleted($this->fixture->status_short);
                abort(new RedirectResponse($this->getCanonicalUrl(), $final ? 301 : 302));
            }
        } else {
            abort(404);
        }

        $this->pageTitle = CompetitionNames::side($this->fixture, 'home') . ' vs ' . CompetitionNames::side($this->fixture, 'away');
        $this->loadH2H();
        $this->loadLineups();
    }

    /**
     * Resolve a fixture from a SEO slug like:
     * dinamo-zagreb-vs-hajduk-split-22-03-2026
     */
    protected function resolveBySlug(string $slug): Fixture
    {
        $fixture = MatchRoute::resolve($slug);

        if (!$fixture) {
            abort(404);
        }

        return $fixture;
    }

    public function loadLineups(): void
    {
        $this->homeLineup = FixtureLineup::where('fixture_id', $this->fixture->id)
            ->where('team_side', 'home')
            ->first();
        $this->awayLineup = FixtureLineup::where('fixture_id', $this->fixture->id)
            ->where('team_side', 'away')
            ->first();
    }

    public function loadH2H(): void
    {
        $homeId = $this->fixture->home_team_id;
        $awayId = $this->fixture->away_team_id;

        $fixtures = Fixture::with(['homeTeam', 'awayTeam', 'score', 'league'])
            ->where(function($q) use ($homeId, $awayId) {
                $q->where(function($q2) use ($homeId, $awayId) {
                    $q2->where('home_team_id', $homeId)->where('away_team_id', $awayId);
                })->orWhere(function($q2) use ($homeId, $awayId) {
                    $q2->where('home_team_id', $awayId)->where('away_team_id', $homeId);
                });
            })
            ->whereIn('status_short', ['FT','AET','PEN'])
            ->where('kick_off', '<', $this->fixture->kick_off)
            ->where('kick_off', '<=', now())
            ->whereHas('score', fn ($q) => $q->whereRaw('COALESCE(home_fulltime, goals_home) IS NOT NULL')
                ->whereRaw('COALESCE(away_fulltime, goals_away) IS NOT NULL'))
            ->where('id', '!=', $this->fixture->id)
            ->orderBy('kick_off', 'desc')
            ->take(6)
            ->get();
        $paths = MatchRoute::pathsFor($fixtures);
        $this->h2h = $fixtures->map(fn (Fixture $f) => [
            'id'             => $f->id,
            'match_url'      => $paths->get($f->id),
            'kick_off'       => $f->kick_off,
            'league_name'    => $f->league?->name,
            'home_team_name' => CompetitionNames::side($f, 'home'),
            'same_home'      => (int) $f->home_team_id === (int) $homeId,
            'home_team_logo' => $f->homeTeam?->logo_url,
            'away_team_name' => CompetitionNames::side($f, 'away'),
            'away_team_logo' => $f->awayTeam?->logo_url,
            'score_home'     => $f->score?->home_fulltime ?? $f->score?->goals_home,
            'score_away'     => $f->score?->away_fulltime ?? $f->score?->goals_away,
            'status'         => $f->status_short,
        ])->all();
    }

    public function setTab(string $tab): void { $this->activeTab = $tab; }

    public function refresh(): void
    {
        $this->fixture = $this->fixture->fresh(['homeTeam','awayTeam','score','league','events']);
        $this->loadLineups();
    }

    /**
     * Generate the SEO-friendly canonical URL for this fixture.
     */
    public function getCanonicalUrl(): string
    {
        return $this->canonicalUrl ??= url(MatchRoute::pathsFor(collect([$this->fixture]))->get($this->fixture->id));
    }

    /**
     * Determine if the match has a result, including an awarded score.
     */
    protected function isFinished(): bool
    {
        return in_array($this->fixture->status_short, \App\Support\LeagueSeason::RESULTS, true);
    }

    /**
     * Build meta title according to match state.
     * Upcoming: {tim_A} vs {tim_B} — Prenos Uživo | {datum} | rezultati.net
     * Finished:  {tim_A} {gol_A}:{gol_B} {tim_B} — Sažetak & Statistike | rezultati.net
     */
    protected function buildMetaTitle(): string
    {
        $homeTeam = CompetitionNames::side($this->fixture, 'home') ?? '';
        $awayTeam = CompetitionNames::side($this->fixture, 'away') ?? '';
        $datum    = $this->fixture->kick_off
            ? \App\Support\MatchTime::local($this->fixture->kick_off)->format('d.m.Y')
            : '';

        if ($this->isFinished()) {
            $golA = $this->fixture->score?->home_fulltime ?? $this->fixture->score?->goals_home ?? '?';
            $golB = $this->fixture->score?->away_fulltime ?? $this->fixture->score?->goals_away ?? '?';
            $label = $this->fixture->status_short === 'AWD' ? 'Službeni rezultat' : 'Rezultat';
            return "{$homeTeam} {$golA}–{$golB} {$awayTeam} — {$label} | rezultati.net";
        }

        return "{$homeTeam} vs {$awayTeam} — {$datum} | rezultati.net";
    }

    /**
     * Build meta description according to match state.
     */
    protected function buildMetaDescription(?string $notice): string
    {
        $homeTeam  = CompetitionNames::side($this->fixture, 'home') ?? '';
        $awayTeam  = CompetitionNames::side($this->fixture, 'away') ?? '';
        if ($notice !== null) {
            return "{$homeTeam} – {$awayTeam}. {$notice}";
        }

        return "Pratite live rezultat utakmice {$homeTeam} vs {$awayTeam}. Statistike, sastavi i detalji utakmice na rezultati.net.";
    }

    /**
     * Build SportsEvent JSON-LD schema block for this fixture.
     */
    protected function buildSchemaBlocks(?string $hubSlug = null): array
    {
        $homeTeam = CompetitionNames::side($this->fixture, 'home') ?? '';
        $awayTeam = CompetitionNames::side($this->fixture, 'away') ?? '';
        $liga     = $this->fixture->league?->name ?? '';
        $stadion  = $this->fixture->venue_name ?? $liga;
        $startDate = $this->fixture->kick_off
            ? (\App\Support\ReviewedFixtures::dateOnly($this->fixture)
                ? \App\Support\MatchTime::local($this->fixture->kick_off)->toDateString()
                : $this->fixture->kick_off->toIso8601String())
            : '';

        $eventStatus = SportsEventStatus::fromFixture(
            $this->fixture->status_short,
            $this->fixture->kick_off,
        );

        $sportsEvent = [
            '@context'   => 'https://schema.org',
            '@type'      => 'SportsEvent',
            'name'       => "{$homeTeam} vs {$awayTeam}",
            'startDate'  => $startDate,
            'location'   => [
                '@type' => 'Place',
                'name'  => $stadion,
            ],
            'homeTeam'   => [
                '@type' => 'SportsTeam',
                'name'  => $homeTeam,
            ],
            'awayTeam'   => [
                '@type' => 'SportsTeam',
                'name'  => $awayTeam,
            ],
            'organizer'  => [
                '@type' => 'Organization',
                'name'  => $liga,
            ],
            'sport'       => 'Football',
            'url'         => $this->getCanonicalUrl(),
        ];

        if ($eventStatus) {
            $sportsEvent['eventStatus'] = $eventStatus;
        }

        // Add score if finished
        if ($this->isFinished()) {
            $golA = $this->fixture->score?->home_fulltime ?? $this->fixture->score?->goals_home;
            $golB = $this->fixture->score?->away_fulltime ?? $this->fixture->score?->goals_away;
            if ($golA !== null && $golB !== null) {
                $label = $this->fixture->status_short === 'AWD' ? 'Službeni rezultat' : 'Konačan rezultat';
                $sportsEvent['description'] = "{$label}: {$homeTeam} {$golA}:{$golB} {$awayTeam}";
            }
        }

        // BreadcrumbList schema
        $breadcrumb = [
            '@context' => 'https://schema.org',
            '@type'    => 'BreadcrumbList',
            'itemListElement' => array_values(array_filter([
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Rezultati', 'item' => url('/')],
                $hubSlug ? ['@type' => 'ListItem', 'position' => 2, 'name' => $liga, 'item' => route('league.page', $hubSlug)] : null,
                ['@type' => 'ListItem', 'position' => $hubSlug ? 3 : 2, 'name' => "{$homeTeam} vs {$awayTeam}", 'item' => $this->getCanonicalUrl()],
            ])),
        ];

        return [
            json_encode($sportsEvent, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
            json_encode($breadcrumb,  JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        ];
    }

    public function render()
    {
        $canonicalUrl = $this->getCanonicalUrl();
        $status = FootballFixtureStatus::normalize($this->fixture->status_short);
        $overdue = FootballFixtureStatus::isOverdue($status, $this->fixture->kick_off, now());
        $matchNotice = match (true) {
            $overdue => 'Rezultat utakmice još nije potvrđen.',
            \App\Support\ReviewedFixtures::dateOnly($this->fixture) => \App\Support\MatchTime::local($this->fixture->kick_off)->format('d.m.Y.').' Vrijeme početka još nije potvrđeno.',
            $status === 'AWD' => 'Utakmica je registrirana službenim rezultatom.',
            $status === 'PST' => 'Utakmica je odgođena.',
            $status === 'TBD' => 'Termin utakmice još nije potvrđen.',
            default => null,
        };

        $slug = \App\Support\LeagueRoute::slugFor($this->fixture->league);
        $hubSlug = $slug && \App\Support\LeagueRoute::hasHub($slug) ? $slug : null;
        $leagueContext = MatchLeagueContext::forFixture($this->fixture, $hubSlug);
        return view('livewire.match-detail', [
            'leagueContext' => $leagueContext,
            'hubSlug' => $hubSlug,
            'scheduleSlug' => $slug && \App\Support\LeagueRoute::hasSchedule($slug) ? $slug : null,
            'canonicalUrl' => $canonicalUrl,
            'matchNotice' => $matchNotice,
            'overdue' => $overdue,
        ])
            ->layout('layouts.app', [
                'metaTitle'       => $this->buildMetaTitle(),
                'metaDescription' => $this->buildMetaDescription($matchNotice),
                'ogImage'         => null,
                'schemaBlocks'    => $this->buildSchemaBlocks($hubSlug),
                'canonicalUrl'    => $canonicalUrl,
            ]);
    }
}
