<?php
namespace App\Livewire;

use App\Models\Fixture;
use App\Models\BasketballGame;
use App\Models\TennisMatch;
use Carbon\Carbon;
use App\Support\MatchTime;
use App\Support\MatchRoute;
use App\Support\LeagueRoute;
use App\Support\FootballFixtureStatus;
use Livewire\Attributes\Locked;
use Livewire\Component;

class LiveScores extends Component
{
    public array $fixtures = [];
    public array $counts = [];
    public string $tab = 'today';
    public string $sport = 'football';
    public bool $sportAvailable = true;
    public string $selectedDate;
    public string $filter = 'sve';

    // Remember the original page because later requests use the Livewire update URL.
    #[Locked]
    public bool $keepPageTitle = false;

    // Priority 1 = Top 5 EU, 2 = Balkan, 3 = WC Qual + CL/EL, 99 = ostale (abecedno)
    private const PRIORITY_LEAGUES = [
        210 => 0, 315 => 0,
        39  => 1, 140 => 1, 135 => 1, 78  => 1, 61  => 1,   // Top 5 EU
        286 => 2, 373 => 2, 371 => 2, 355 => 2, 664 => 2, 394 => 2, 271 => 2, 113 => 2, // Balkan
        32  => 3, 34  => 3, 30  => 3, 31  => 3, 33  => 3, 2  => 3, 3  => 3, 848 => 3, 5  => 3, // WC Qual + CL/EL
    ];

    // Flat list for SQL FIELD() ordering (priority 1 first, then 2, then 3)
    protected array $priorityLeagues = [
        39, 140, 135, 78, 61,
        210, 315, 286, 373, 371, 355, 664, 394, 271, 113,
        32, 34, 30, 31, 33, 2, 3, 848, 5,
    ];

    public function mount(string $initialTab = 'today', string $sport = 'football'): void
    {
        $this->keepPageTitle = request()->is('/');
        $this->tab          = $initialTab;
        $this->sport        = $sport;
        $todayLocal = MatchTime::today();
        $this->selectedDate = match ($initialTab) {
            'tomorrow' => $todayLocal->copy()->addDay()->toDateString(),
            'yesterday' => $todayLocal->copy()->subDay()->toDateString(),
            default => $todayLocal->toDateString(),
        };
        $this->sportAvailable = true;
        $this->loadFixtures();
    }

    // ─── Date helpers ────────────────────────────────────────────────────────

    public function getPrevDate(): string
    {
        return Carbon::parse($this->selectedDay(), MatchTime::ZONE)->subDay()->toDateString();
    }

    public function getNextDate(): string
    {
        return Carbon::parse($this->selectedDay(), MatchTime::ZONE)->addDay()->toDateString();
    }

    private function selectableDate(string $date): bool
    {
        $today = MatchTime::today();

        return MatchTime::isValidDate($date)
            && $date >= $today->subDays(3)->toDateString()
            && $date <= $today->addDays(7)->toDateString();
    }

    // Public Livewire state is untrusted, including hydration outside setDate().
    private function selectedDay(): string
    {
        if (!isset($this->selectedDate) || !$this->selectableDate($this->selectedDate)) {
            $this->selectedDate = MatchTime::today()->toDateString();
        }

        return $this->selectedDate;
    }

    public function hydrate(): void
    {
        $previous = $this->selectedDate ?? null;
        if ($this->selectedDay() !== $previous) {
            $this->loadFixtures();
        }
    }

    public function updatedSelectedDate(): void
    {
        $this->loadFixtures();
    }

    public function setDate(string $date): void
    {
        if ($this->selectableDate($date)) {
            $this->selectedDate = $date;
            $this->loadFixtures();
        }
    }

    // ─── Filter — client-side only, no server round-trip ─────────────────────

    public function setFilter(string $filter): void
    {
        $this->filter = $filter;
    }

    // ─── Base query (all fixtures for selected date, no status filter) ───────

    protected function baseQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $day = $this->selectedDay();
        return Fixture::with(['homeTeam', 'awayTeam', 'score', 'league'])
            ->join('leagues', 'fixtures.league_id', '=', 'leagues.id')
            ->select('fixtures.*')
            ->where(fn ($q) => MatchTime::onDay($q, 'fixtures.kick_off', $day))
            ->orderByRaw('CASE leagues.api_league_id ' . collect($this->priorityLeagues)->map(fn ($id, $index) => 'WHEN ' . (int) $id . ' THEN ' . ($index + 1))->implode(' ') . ' ELSE 999 END ASC')
            ->orderBy('fixtures.kick_off');
    }

    // ─── Counts for pills ────────────────────────────────────────────────────

    public function getCounts(): array
    {
        if ($this->sport === 'basketball') {
            return $this->getBasketballCounts();
        }
        if ($this->sport === 'tennis') {
            return $this->getTennisCounts();
        }

        $base = $this->baseQuery();
        return [
            'all'      => (clone $base)->count(),
            'live'     => (clone $base)->whereIn('fixtures.status_short', ['1H','2H','HT','ET','BT','P','LIVE'])->count(),
            'upcoming' => (clone $base)->whereIn('fixtures.status_short', FootballFixtureStatus::PENDING)->where('fixtures.kick_off', '>=', now('UTC')->subDay())->count(),
            'finished' => (clone $base)->whereIn('fixtures.status_short', FootballFixtureStatus::COMPLETED)->count(),
        ];
    }

    protected function getBasketballCounts(): array
    {
        $day = $this->selectedDay();
        $liveStatuses = ['Q1','Q2','Q3','Q4','HT','OT','LIVE','BP','BT'];
        $base = BasketballGame::query()->where(fn ($q) => MatchTime::onDay($q, 'game_date', $day));
        return [
            'all'      => (clone $base)->count(),
            'live'     => (clone $base)->whereIn('status_short', $liveStatuses)->count(),
            'upcoming' => (clone $base)->where('status_short', 'NS')->count(),
            'finished' => (clone $base)->whereIn('status_short', ['FT','AOT'])->count(),
        ];
    }

    protected function getTennisCounts(): array
    {
        $day = $this->selectedDay();
        $liveStatuses = ['In Play','1st Set','2nd Set','3rd Set','4th Set','5th Set','Break Time'];
        $base = TennisMatch::query()->where(fn ($q) => MatchTime::onDay($q, 'match_date', $day));
        return [
            'all'      => (clone $base)->count(),
            'live'     => (clone $base)->whereIn('status', $liveStatuses)->count(),
            'upcoming' => (clone $base)->whereIn('status', ['Not Started','NS'])->count(),
            'finished' => (clone $base)->whereIn('status', ['Finished','Retired','Walkover','Default','FT'])->count(),
        ];
    }

    // ─── Main fixture loader ─────────────────────────────────────────────────

    public function loadFixtures(): void
    {
        $this->selectedDay();
        if ($this->sport === 'basketball') {
            $this->loadBasketballGames();
            $this->counts = $this->getCounts();
            return;
        }
        if ($this->sport === 'tennis') {
            $this->loadTennisMatches();
            $this->counts = $this->getCounts();
            return;
        }

        $query = $this->baseQuery();

        $liveStatuses = ['1H','2H','ET','BT','P','LIVE','HT'];
        $ftStatuses   = FootballFixtureStatus::COMPLETED;

        $grouped = [];
        $fixtures = $query->get();
        $paths = MatchRoute::pathsFor($fixtures);
        foreach ($fixtures as $fixture) {
            $isLiveOrHT = in_array($fixture->status_short, $liveStatuses);
            $isFT       = in_array($fixture->status_short, $ftStatuses);

            if ($isLiveOrHT) {
                $scoreHome = $fixture->score?->goals_home ?? $fixture->score?->home_fulltime;
                $scoreAway = $fixture->score?->goals_away ?? $fixture->score?->away_fulltime;
            } elseif ($isFT) {
                $scoreHome = $fixture->score?->home_fulltime ?? $fixture->score?->goals_home;
                $scoreAway = $fixture->score?->away_fulltime ?? $fixture->score?->goals_away;
            } else {
                $scoreHome = null;
                $scoreAway = null;
            }

            $country    = $fixture->league?->country ?? '';
            $leagueName = ($country ? $country . ' — ' : '') . ($fixture->league?->name ?? 'Ostale lige');
            $leagueApiId = $fixture->league?->api_league_id;

            $grouped[$leagueName][] = [
                'id'             => $fixture->id,
                'match_url'      => $paths->get($fixture->id),
                'league_api_id'  => $leagueApiId,
                'league_slug'    => LeagueRoute::slugFor($fixture->league),
                'filter_key'     => match (true) {
                    $isLiveOrHT => 'uzivo',
                    $isFT => 'zavrseno',
                    in_array($fixture->status_short, FootballFixtureStatus::PENDING, true)
                        && !FootballFixtureStatus::isOverdue($fixture->status_short, $fixture->kick_off, now()) => 'zakazano',
                    default => 'ostalo',
                },
                'status_short'   => $fixture->status_short,
                'date_only'      => \App\Support\ReviewedFixtures::dateOnly($fixture),
                'elapsed_minute' => $fixture->elapsed_minute,
                'kick_off'       => $fixture->kick_off,
                'home_team_name' => $fixture->homeTeam?->name ?? 'N/A',
                'away_team_name' => $fixture->awayTeam?->name ?? 'N/A',
                'home_team_id'   => $fixture->home_team_id,
                'away_team_id'   => $fixture->away_team_id,
                'home_team_slug' => $fixture->homeTeam?->slug,
                'away_team_slug' => $fixture->awayTeam?->slug,
                'score_home'     => $scoreHome,
                'score_away'     => $scoreAway,
                'home_team_logo' => $fixture->homeTeam?->logo_url,
                'away_team_logo' => $fixture->awayTeam?->logo_url,
                'league_logo'    => $fixture->league?->logo_url,
            ];
        }

        // Sort: priority 1, 2, 3 on top (sorted by priority number), then 99 alphabetically
        $priorityMap = self::PRIORITY_LEAGUES;

        $priorityGroups = [0 => [], 1 => [], 2 => [], 3 => []];
        $otherGroups    = [];

        foreach ($grouped as $leagueName => $leagueFixtures) {
            $apiId    = $leagueFixtures[0]['league_api_id'] ?? null;
            $priority = $apiId !== null ? ($priorityMap[$apiId] ?? 99) : 99;

            if ($priority <= 3) {
                $priorityGroups[$priority][$leagueName] = $leagueFixtures;
            } else {
                $otherGroups[$leagueName] = $leagueFixtures;
            }
        }

        // Sort other alphabetically
        ksort($otherGroups);

        $hasPriorityFixtures = !empty($priorityGroups[0]) || !empty($priorityGroups[1]) || !empty($priorityGroups[2]) || !empty($priorityGroups[3]);

        $this->fixtures = [];

        if (!$hasPriorityFixtures) {
            // Smart expand fallback: sort other leagues by fixture count desc, expand top 3
            $withCounts = [];
            foreach ($otherGroups as $name => $leagueFixtures) {
                $withCounts[$name] = count($leagueFixtures);
            }
            arsort($withCounts);
            $topLeagues = array_slice(array_keys($withCounts), 0, 3);

            foreach ($withCounts as $name => $_count) {
                $this->fixtures[$name] = [
                    'fixtures' => $otherGroups[$name],
                    'expanded' => in_array($name, $topLeagues),
                ];
            }
        } else {
            $allSorted = array_merge($priorityGroups[0], $priorityGroups[1], $priorityGroups[2], $priorityGroups[3], $otherGroups);

            // First pass: mark priority-based expanded
            $builtFixtures = [];
            $expandedCount = 0;
            foreach ($allSorted as $name => $leagueFixtures) {
                $apiId    = $leagueFixtures[0]['league_api_id'] ?? null;
                $priority = $apiId !== null ? ($priorityMap[$apiId] ?? 99) : 99;
                $isPriority = $priority < 99;
                if ($isPriority) $expandedCount++;
                $builtFixtures[$name] = [
                    'fixtures' => $leagueFixtures,
                    'expanded' => $isPriority,
                    '_priority' => $priority,
                ];
            }

            // Smart expand fallback: if fewer than 3 are expanded, also expand top non-priority leagues by count
            if ($expandedCount < 3) {
                $needed = 3 - $expandedCount;
                $nonPriority = [];
                foreach ($builtFixtures as $name => $data) {
                    if (!$data['expanded']) {
                        $nonPriority[$name] = count($data['fixtures']);
                    }
                }
                arsort($nonPriority);
                $topFill = array_slice(array_keys($nonPriority), 0, $needed);
                foreach ($topFill as $name) {
                    $builtFixtures[$name]['expanded'] = true;
                }
            }

            // Re-sort: expanded ligues on top (priority first, then fallback by count), collapsed alphabetically
            $sortable = [];
            foreach ($builtFixtures as $name => $data) {
                $sortable[] = [
                    'name'     => $name,
                    'fixtures' => $data['fixtures'],
                    'expanded' => $data['expanded'],
                    'priority' => $data['_priority'] ?? 99,
                    'count'    => count($data['fixtures']),
                ];
            }
            usort($sortable, function ($a, $b) {
                // Expanded uvijek ispred collapsed
                if ($a['expanded'] !== $b['expanded']) {
                    return $a['expanded'] ? -1 : 1;
                }
                // Oba expanded: priority lige ispred fallback (po priority broju)
                if ($a['expanded'] && $b['expanded']) {
                    if ($a['priority'] !== $b['priority']) {
                        return $a['priority'] <=> $b['priority'];
                    }
                    // Isti priority → po broju utakmica desc
                    return $b['count'] <=> $a['count'];
                }
                // Oba collapsed: abecedno
                return strcmp($a['name'], $b['name']);
            });
            foreach ($sortable as $item) {
                $this->fixtures[$item['name']] = [
                    'fixtures' => $item['fixtures'],
                    'expanded' => $item['expanded'],
                ];
            }
        }

        $this->counts = $this->getCounts();
    }

    protected function loadBasketballGames(): void
    {
        $day = $this->selectedDay();
        $liveStatuses = ['Q1','Q2','Q3','Q4','HT','OT','LIVE','BP','BT'];
        $ftStatuses   = ['FT','AOT'];

        $query = BasketballGame::query()->where(fn ($q) => MatchTime::onDay($q, 'game_date', $day))
            ->orderBy('game_date');

        $grouped = [];
        foreach ($query->get() as $game) {
            $isLive   = in_array($game->status_short, $liveStatuses);
            $isFT     = in_array($game->status_short, $ftStatuses);
            $hasScore = $isLive || $isFT;

            $league = ($game->country_name ? $game->country_name . ' — ' : '') . ($game->league_name ?? 'Košarka');
            $grouped[$league][] = [
                'type'           => 'basketball',
                'filter_key'     => $isLive ? 'uzivo' : ($isFT ? 'zavrseno' : ($game->status_short === 'NS' ? 'zakazano' : 'ostalo')),
                'id'             => $game->id,
                'status_short'   => $game->status_short,
                'elapsed_minute' => $game->elapsed,
                'kick_off'       => $game->game_date,
                'home_team_name' => $game->home_team ?? 'N/A',
                'away_team_name' => $game->away_team ?? 'N/A',
                'score_home'     => $hasScore ? $game->home_score : null,
                'score_away'     => $hasScore ? $game->away_score : null,
                'status_label'   => $game->statusLabel(),
            ];
        }
        $this->fixtures = $grouped;
    }

    protected function loadTennisMatches(): void
    {
        $day = $this->selectedDay();
        $liveStatuses     = ['In Play','1st Set','2nd Set','3rd Set','4th Set','5th Set','Break Time'];
        $finishedStatuses = ['Finished','Retired','Walkover','Default','FT'];

        $query = TennisMatch::query()->where(fn ($q) => MatchTime::onDay($q, 'match_date', $day))
            ->orderBy('match_date');

        $grouped = [];
        foreach ($query->get() as $match) {
            $isLive   = in_array($match->status, $liveStatuses);
            $isFT     = in_array($match->status, $finishedStatuses);
            $hasScore = ($isLive || $isFT) && !empty($match->score);

            $tournament = ($match->country_name ? $match->country_name . ' — ' : '') . ($match->tournament_name ?? 'Tenis');
            $grouped[$tournament][] = [
                'type'           => 'tennis',
                'filter_key'     => $isLive ? 'uzivo' : ($isFT ? 'zavrseno' : (in_array($match->status, ['Not Started','NS'], true) ? 'zakazano' : 'ostalo')),
                'id'             => $match->id,
                'status_short'   => $isLive ? 'LIVE' : ($isFT ? 'FT' : 'NS'),
                'elapsed_minute' => null,
                'kick_off'       => $match->match_date,
                'home_team_name' => $match->player_home ?? 'N/A',
                'away_team_name' => $match->player_away ?? 'N/A',
                'score_home'     => null,
                'score_away'     => null,
                'score_sets'     => $hasScore ? $match->score : null,
                'status_label'   => $match->status,
                'is_live'        => $isLive,
            ];
        }
        $this->fixtures = $grouped;
    }

    // ─── Legacy tab support ───────────────────────────────────────────────────

    public function setTab(string $tab): void
    {
        $this->tab = $tab;
        $this->loadFixtures();
    }

    // ─── Render ──────────────────────────────────────────────────────────────

    public function render()
    {
        return view('livewire.live-scores', [
            'prevDate' => $this->getPrevDate(),
            'nextDate' => $this->getNextDate(),
            'counts'   => $this->counts,
        ]);
    }
}
