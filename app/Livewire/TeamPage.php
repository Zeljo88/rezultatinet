<?php
namespace App\Livewire;

use App\Models\Fixture;
use App\Models\Standing;
use App\Models\Team;
use App\Support\FootballFixtureStatus;
use App\Support\CompetitionNames;
use App\Support\ClubLeagueContext;
use App\Support\ClubRoute;
use App\Support\ClubVenueRecord;
use App\Support\ScorerBoards;
use App\Support\SitemapLeaguePolicy;
use App\Support\LeagueRoute;
use App\Support\LeagueSeason;
use App\Support\MatchRoute;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('layouts.app')]
class TeamPage extends Component
{
    public Team $team;
    public array $fixtures = [];
    public array $upcoming = [];
    public string $tab = 'results';

    public function mount(string $slug): void
    {
        $this->team = ClubRoute::resolve($slug);
        $this->loadFixtures();
    }

    public function loadFixtures(): void
    {
        $results = $this->teamFixtures()->with(['score', 'league'])
            ->whereIn('status_short', \App\Support\LeagueSeason::RESULTS)
            ->orderBy('kick_off', 'desc')
            ->take(5)
            ->get();

        $upcoming = $this->teamFixtures()->with('league')
            ->whereIn('status_short', FootballFixtureStatus::PENDING)
            ->where('kick_off', '>', now())
            ->orderBy('kick_off')->orderBy('id')
            ->take(5)
            ->get();

        $paths = MatchRoute::pathsFor($results->concat($upcoming));
        $map = fn (Fixture $f) => $this->mapFixture($f) + ['match_url' => $paths->get($f->id)];
        $this->fixtures = $results->map($map)->all();
        $this->upcoming = $upcoming->map($map)->all();
    }

    private function teamFixtures(): Builder
    {
        $teamId = $this->team->id;

        return Fixture::with(['homeTeam', 'awayTeam'])
            ->where(fn ($query) => $query->where('home_team_id', $teamId)->orWhere('away_team_id', $teamId));
    }

    private function leagueSummary(): ?array
    {
        // A club may also play in Europe or have old rows from another division.
        // Only show a single domestic membership confirmed by this season's play.
        $season = ScorerBoards::season();
        $memberships = Standing::with('league')->where('season', $season)
            ->where('team_id', $this->team->id)->get()->filter(function (Standing $row) {
                $slug = LeagueRoute::slugFor($row->league);
                return in_array($slug, SitemapLeaguePolicy::SLUGS, true)
                    && !in_array($slug, ['champions-liga', 'europa-liga', 'konferencijska-liga'], true);
            });
        if ($memberships->count() !== 1) {
            return null;
        }
        $standing = $memberships->first();
        $league = $standing->league;
        $slug = LeagueRoute::slugFor($league);
        $now = now();
        if (LeagueSeason::completedSeasons([$league->id], $now)->get($league->id) !== $season
            || LeagueSeason::recentStart($league) !== $season) {
            return null;
        }
        if ($slug !== 'hnl') {
            $standing = ClubLeagueContext::standings($league, $season)->get($this->team->id);
        }
        if (!$standing || $standing->rank < 1 || $standing->points === null || $standing->played === null) {
            return null;
        }

        $query = $this->teamFixtures()->where('league_id', $league->id)->where('season', $season);
        $next = (clone $query)->where('status_short', 'NS')->where('kick_off', '>', $now)
            ->orderBy('kick_off')->orderBy('id')->first();
        if ($next) {
            $next->setRelation('league', $league);
        }
        // A domestic season is small. Use the same scored games for venue totals
        // and recent form, resolving public match paths only for the visible five.
        $games = $query->with('score')->whereIn('status_short', FootballFixtureStatus::COMPLETED)
            ->where('kick_off', '<=', $now)->orderByDesc('kick_off')->orderByDesc('id')->get()
            ->map(function (Fixture $fixture) use ($league) {
                $fixture->setRelation('league', $league);
                return ['fixture' => $fixture] + $this->mapFixture($fixture);
            })->filter(fn ($game) => $game['result'] !== null);
        $recent = $games->take(5);
        $paths = MatchRoute::pathsFor($recent->pluck('fixture'));
        $label = LeagueSeason::format($season);

        return [
            'slug' => $slug,
            'name' => $slug === 'hnl' ? 'HNL' : LeagueRoute::title($slug, $league->name),
            'season' => $label,
            'standing' => $standing,
            'table_url' => route('league.page', ['slug' => $slug]).'#tablica'
                .($slug === 'hnl' ? '-'.str_replace('/', '-', $label) : ''),
            'venues' => ClubVenueRecord::forStanding($standing, $games),
            'scorers' => array_slice(ClubLeagueContext::scorers($slug, $season, $this->team->name), 0, 3),
            'next' => $next ? $this->mapFixture($next) : null,
            'results' => $recent->map(fn ($game) => $game + ['match_url' => $paths->get($game['id'])]),
        ];
    }

    protected function mapFixture(Fixture $f): array
    {
        $isFT = FootballFixtureStatus::isCompleted($f->status_short);
        $isHome = $f->home_team_id === $this->team->id;

        $sh = $isFT ? ($f->score?->home_fulltime ?? $f->score?->goals_home) : null;
        $sa = $isFT ? ($f->score?->away_fulltime ?? $f->score?->goals_away) : null;

        $result = null;
        if ($isFT && $sh !== null && $sa !== null) {
            if ($isHome) $result = $sh > $sa ? 'W' : ($sh === $sa ? 'D' : 'L');
            else $result = $sa > $sh ? 'W' : ($sa === $sh ? 'D' : 'L');
        }

        return [
            'id'             => $f->id,
            'kick_off'       => $f->kick_off,
            'status_short'   => $f->status_short,
            'league_name'    => $f->league?->name,
            'league_logo'    => $f->league?->logo_url,
            'home_team_name' => CompetitionNames::side($f, 'home') ?? 'N/A',
            'home_team_logo' => $f->homeTeam?->logo_url,
            'away_team_name' => CompetitionNames::side($f, 'away') ?? 'N/A',
            'away_team_logo' => $f->awayTeam?->logo_url,
            'score_home'     => $sh,
            'score_away'     => $sa,
            'is_home'        => $isHome,
            'result'         => $result,
            'is_ft'          => $isFT,
            'home_team_slug' => $f->homeTeam?->slug,
            'away_team_slug' => $f->awayTeam?->slug,
        ];
    }

    public function setTab(string $tab): void { $this->tab = $tab; }

    public function render()
    {
        $teamName = CompetitionNames::prva2026Name($this->team) ?? $this->team->name;
        $metaTitle = "{$teamName} — Rezultati, Raspored i Statistike — rezultati.net";
        $metaDescription = "Sve o {$teamName}: live rezultati, raspored utakmica, statistike igrača i pozicija u tablici na rezultati.net.";
        $summary = $this->leagueSummary();
        if ($summary) {
            $competition = $summary['name'].' '.$summary['season'];
            $standing = $summary['standing'];
            $metaTitle = "$teamName – rezultati, raspored i poredak | $competition";
            $metaDescription = "$teamName · $competition · {$standing->rank}. mjesto · Bodovi {$standing->points} · Odigrano {$standing->played}. Pogledajte posljednje rezultate, raspored i cijelu tablicu.";
        }
        // Use team logo as og:image if available
        $ogImage = $this->team->logo_url ?: null;

        $slug = ClubRoute::slugs([$this->team])->get($this->team->id);
        abort_unless($slug, 404);
        $canonical = route('team.page', ['slug' => $slug]);

        // BreadcrumbList schema for team page
        $breadcrumb = [
            '@context' => 'https://schema.org',
            '@type'    => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Rezultati', 'item' => 'https://rezultati.net'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $teamName, 'item' => $canonical],
            ],
        ];
        $schemaBlocks = [
            json_encode($breadcrumb, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        ];

        return view('livewire.team-page', compact('summary', 'teamName'))
            ->layout('layouts.app', [
                'canonicalUrl'    => $canonical,
                'metaTitle'       => $metaTitle,
                'metaDescription' => $metaDescription,
                'ogImage'         => $ogImage,
                'schemaBlocks'    => $schemaBlocks,
            ]);
    }
}
