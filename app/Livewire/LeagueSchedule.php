<?php
namespace App\Livewire;

use App\Models\Fixture;
use App\Models\League;
use App\Support\BihLeagueRound;
use App\Support\LeagueRoute;
use App\Support\LeagueSeason;
use App\Support\MatchRoute;
use Carbon\CarbonInterface;
use Livewire\Component;
use Livewire\Attributes\Layout;

/**
 * Dedicated league schedule page: /liga/{slug}/raspored
 * Shows upcoming + recent fixtures for the league.
 */
#[Layout('layouts.app')]
class LeagueSchedule extends Component
{
    private const RESULT_STATUSES = ['FT', 'AET', 'PEN'];

    public string $slug = '';
    public ?League $league = null;
    public array $upcomingFixtures = [];
    public array $recentFixtures   = [];

    protected array $slugMap = [
        'hnl'                 => 210,
        'superliga-srbija'    => 286,
        'premijer-liga-bih'   => 315,
        'champions-liga'      => 2,
        'europa-liga'         => 3,
        'konferencijska-liga' => 848,
        'premier-league'      => 39,
        'la-liga'             => 140,
        'serie-a'             => 135,
        'bundesliga'          => 78,
        'ligue-1'             => 61,
        'prva-liga-srbija'    => 287,
        'first-nl-hrvatska'   => 211,
        'hnl-2'               => 946,
        'prva-liga-fbih'      => 316,
        'prva-liga-rs'        => 317,
        'kup-hrvatska'        => 212,
        'kup-bosna'           => 314,
        'kup-srbija'          => 732,
    ];

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->league = LeagueRoute::resolve($slug, $this->slugMap[$slug] ?? null);
    }

    protected function loadFixtures(?int $fixtureSeason, CarbonInterface $now, bool $archive, bool $confirmedOnly, array $excluded): void
    {
        if ($fixtureSeason === null) {
            $this->upcomingFixtures = $this->recentFixtures = [];

            return;
        }

        $liveStatuses = ['1H', '2H', 'HT', 'ET', 'BT', 'P', 'LIVE'];

        $mapFixture = function ($f) use ($liveStatuses) {
            $isFT   = in_array($f->status_short, self::RESULT_STATUSES);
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
                'home_team_name' => $f->homeTeam?->name ?? 'N/A',
                'home_team_logo' => $f->homeTeam?->logo_url,
                'away_team_name' => $f->awayTeam?->name ?? 'N/A',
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
            ->where('league_id', $this->league->id)->where('season', $fixtureSeason)->whereNotIn('id', $excluded);

        $upcoming = $archive ? collect() : (clone $fixtures)
            ->whereIn('status_short', $confirmedOnly ? ['NS'] : ['NS', 'TBD'])
            ->where('kick_off', '>=', $now)
            ->orderBy('kick_off')->orderBy('id')
            ->take(20)
            ->get();

        $recent = $fixtures
            ->whereIn('status_short', self::RESULT_STATUSES)
            ->where('kick_off', '<=', $now)
            ->orderByDesc('kick_off')->orderByDesc('id')
            ->when($this->slug !== 'hnl', fn ($query) => $query->limit(20))
            ->get();

        // HNL's scheduled links keep their identity if the kickoff date moves.
        $paths = MatchRoute::pathsFor($this->slug === 'hnl' ? $recent : $upcoming->concat($recent));
        if ($this->slug === 'hnl') {
            foreach ($upcoming as $fixture) {
                $paths->put($fixture->id, route('match.detail', $fixture->id, false));
            }
        }
        $row = fn (Fixture $fixture) => $mapFixture($fixture) + ['match_url' => $paths[$fixture->id]];
        $this->upcomingFixtures = $upcoming->map($row)->all();
        $this->recentFixtures = $recent->map($row)->all();
    }

    private function latestResult(CarbonInterface $now): ?Fixture
    {
        return Fixture::where('league_id', $this->league->id)
            ->whereBetween('season', [1000, 9998])->whereIn('status_short', self::RESULT_STATUSES)
            ->where('kick_off', '<=', $now)->orderByDesc('season')->orderByDesc('kick_off')
            ->first(['season', 'kick_off']);
    }

    protected function buildSchemaBlocks(string $leagueName): array
    {
        $slug         = $this->slug;
        $rasporedUrl  = "https://rezultati.net/liga/{$slug}/raspored";
        $leagueUrl    = "https://rezultati.net/liga/{$slug}";

        $breadcrumb = [
            '@context' => 'https://schema.org',
            '@type'    => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Rezultati',   'item' => 'https://rezultati.net'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $leagueName,   'item' => $leagueUrl],
                ['@type' => 'ListItem', 'position' => 3, 'name' => 'Raspored',    'item' => $rasporedUrl],
            ],
        ];

        return [
            json_encode($breadcrumb, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        ];
    }

    public function render()
    {
        $isBih = $this->slug === 'premijer-liga-bih';
        $regional = LeagueRoute::regional($this->slug);
        $recentSeasonOnly = $isBih || $this->slug === 'hnl' || $regional !== null;
        $now = now();
        $latestResult = $recentSeasonOnly ? null : $this->latestResult($now);
        $fixtureSeason = $recentSeasonOnly ? LeagueSeason::recentStart($this->league) : $latestResult?->season;
        $fixtureSeason = $fixtureSeason === null ? null : (int) $fixtureSeason;
        $archive = $latestResult !== null && $latestResult->kick_off->lt($now->copy()->subDays(LeagueSeason::RECENT_DAYS));
        $bihRound = $isBih ? BihLeagueRound::forSeason($this->league, $fixtureSeason) : null;
        $this->loadFixtures($fixtureSeason, $now, $archive, $recentSeasonOnly, array_column($bihRound['matches'] ?? [], 'id'));

        $leagueName   = $regional['title'] ?? ($isBih ? 'Premijer liga BiH' : $this->league->name);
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

        return view('livewire.league-schedule', [
            'season'     => $season,
            'leagueName' => $leagueName,
            'bihRound'   => $bihRound,
            'regionalLeague' => $regional,
            'archive' => $archive,
            'seasonAvailable' => $fixtureSeason !== null,
        ])->layout('layouts.app', [
            'metaTitle'       => $metaTitle,
            'metaDescription' => $metaDescription,
            'ogImage'         => $this->league->logo_url ?: null,
            'canonicalUrl'    => $canonicalUrl,
            'schemaBlocks'    => $this->buildSchemaBlocks($regional ? $leagueName : $this->league->name),
        ]);
    }
}
