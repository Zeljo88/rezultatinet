<?php
namespace App\Livewire;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Standing;
use App\Models\Team;
use App\Support\FootballFixtureStatus;
use App\Support\CompetitionNames;
use App\Services\LeagueStandingsSync;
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
        $this->team = Team::where('slug', $slug)->firstOrFail();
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
        // Use the domestic competition even when a club also plays in Europe.
        $slug = match ((int) $this->team->api_team_id) {
            548, 727 => 'la-liga', // Real Sociedad, Osasuna
            160 => 'bundesliga', // SC Freiburg
            default => 'hnl',
        };
        $providerId = LeagueRoute::id($slug);
        $league = League::where('api_league_id', $providerId)->first();
        $season = $league ? LeagueSeason::recentStart($league) : null;
        if ($season === null) {
            return null;
        }

        $rows = Standing::where('league_id', $league->id)->where('season', $season);
        if ($slug !== 'hnl' && (clone $rows)->count() !== LeagueStandingsSync::CLUB_COUNTS[$providerId]) {
            return null;
        }
        $standing = $rows->where('team_id', $this->team->id)->first();
        if (! $standing) {
            return null;
        }

        $label = LeagueSeason::format($season);
        $summary = [
            'slug' => $slug,
            'name' => $league->name,
            'season' => $label,
            'standing' => $standing,
            'table_url' => route('league.page', ['slug' => $slug]).'#tablica'
                .($slug === 'hnl' ? '-'.str_replace('/', '-', $label) : ''),
        ];
        if ($slug !== 'hnl') {
            return $summary;
        }

        $now = now();
        $query = $this->teamFixtures()->where('league_id', $league->id)->where('season', $season);
        $next = (clone $query)->where('status_short', 'NS')->where('kick_off', '>', $now)
            ->orderBy('kick_off')->orderBy('id')->first();
        $results = $query->with('score')->whereIn('status_short', FootballFixtureStatus::COMPLETED)
            ->where('kick_off', '<=', $now)
            ->whereHas('score', fn ($score) => $score
                ->whereRaw('COALESCE(home_fulltime, goals_home) IS NOT NULL')
                ->whereRaw('COALESCE(away_fulltime, goals_away) IS NOT NULL'))
            ->orderByDesc('kick_off')->orderByDesc('id')->limit(5)->get();
        $paths = MatchRoute::pathsFor($results);

        return $summary + [
            'next' => $next ? $this->mapFixture($next) : null,
            'results' => $results->map(fn (Fixture $fixture) => $this->mapFixture($fixture) + [
                'match_url' => $paths->get($fixture->id),
            ]),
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
        // Use team logo as og:image if available
        $ogImage = $this->team->logo_url ?: null;

        // BreadcrumbList schema for team page
        $breadcrumb = [
            '@context' => 'https://schema.org',
            '@type'    => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Rezultati', 'item' => 'https://rezultati.net'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $teamName, 'item' => 'https://rezultati.net/tim/' . ($this->team->slug ?? '')],
            ],
        ];
        $schemaBlocks = [
            json_encode($breadcrumb, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        ];

        return view('livewire.team-page', ['summary' => $this->leagueSummary(), 'teamName' => $teamName])
            ->layout('layouts.app', [
                'metaTitle'       => $metaTitle,
                'metaDescription' => $metaDescription,
                'ogImage'         => $ogImage,
                'schemaBlocks'    => $schemaBlocks,
            ]);
    }
}
