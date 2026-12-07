<?php
namespace App\Livewire;

use App\Models\Fixture;
use App\Models\League;
use App\Models\PlayerStat;
use App\Models\Standing;
use App\Models\Team;
use App\Support\ClubRoute;
use App\Services\BosniaStandingsCalculator;
use App\Services\LeagueStandingsSync;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Support\CompetitionNames;
use App\Support\LeagueRound;
use App\Support\LeagueSummary;
use App\Support\HnlStandingsSplits;
use App\Support\LeagueRoute;
use App\Support\SitemapLeaguePolicy;
use App\Support\LeagueSeason;
use App\Support\MatchRoute;
use Livewire\Component;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;

#[Layout('layouts.app')]
class LeaguePage extends Component
{
    private const HNL_ARCHIVE_SEASON = 2025;
    private const TABLE_ARCHIVE_SEASON = 2025;

    private const TABLE_DISPLAY = [
        'prva-liga-srbija' => [
            'title' => 'Prva liga Srbije', 'genitive' => 'Prve lige Srbije', 'showGoals' => true,
            'source' => 'https://fss.rs/takmicenje/mozzart-bet-prva-liga-srbije-26-27/?script=lat',
            'sourceLabel' => 'Službena tablica Fudbalskog saveza Srbije',
        ],
        'superliga-srbija' => [
            'title' => 'Super liga Srbije', 'subtitle' => 'Srbija · Nogomet', 'genitive' => 'Super lige Srbije',
            'showGoals' => true, 'source' => 'https://fss.rs/takmicenje/mozzart-bet-super-liga-srbije-26-27/?script=lat', 'sourceLabel' => 'Službena tablica Fudbalskog saveza Srbije',
        ],
        'premijer-liga-bih' => [
            'title' => 'Premijer liga BiH', 'subtitle' => 'WWIN liga Bosne i Hercegovine', 'genitive' => 'Premijer lige BiH',
            'source' => 'https://www.nfsbih.ba/takmicenja/nogomet-muskarci/wwin-liga-bih/', 'sourceLabel' => 'Službena tablica NS/FS BiH',
        ],
        'bundesliga' => [
            'title' => 'Bundesliga', 'subtitle' => 'Njemačka · Nogomet', 'genitive' => 'Bundeslige',
            'source' => 'https://www.bundesliga.com/en/bundesliga/table', 'sourceLabel' => 'Službena tablica Bundeslige',
        ],
        'ligue-1' => [
            'title' => 'Ligue 1', 'subtitle' => 'Francuska · Nogomet', 'genitive' => 'francuske Ligue 1',
            'source' => 'https://ligue1.com/fr/competitions/ligue1mcdonalds/standings', 'sourceLabel' => 'Službena tablica Ligue 1',
        ],
        'la-liga' => [
            'title' => 'La Liga', 'subtitle' => 'Španjolska · Nogomet', 'genitive' => 'La Lige',
            'source' => 'https://www.laliga.com/laliga-easports/clasificacion', 'sourceLabel' => 'Službena tablica La Lige',
        ],
        'premier-league' => [
            'title' => 'Premier League', 'subtitle' => 'Engleska · Nogomet', 'genitive' => 'Premier lige',
            'source' => 'https://www.premierleague.com/en/tables/premier-league', 'sourceLabel' => 'Službena tablica Premier lige',
        ],
    ];

    public League $league;
    public array $fixtures = [];
    public array $standings = [];
    public string $tab = 'today';
    public string $view = 'fixtures'; // fixtures | standings
    public string $slug = '';

    #[Locked]
    public bool $hnlArchive = false;

    #[Locked]
    public string $hnlVenue = 'overall';

    #[Locked]
    public bool $bihArchive = false;

    #[Locked]
    public bool $laLigaArchive = false;

    #[Locked]
    public bool $premierLeagueArchive = false;

    #[Locked]
    public bool $regionalArchive = false;

    #[Locked]
    public bool $storedArchive = false;

    // Request-local only: never trust a hydrated public season value.
    private ?string $recentSeasonLabel = null;
    private ?int $fixtureSeason = null;
    private bool $hnlFixturesLoaded = false;

    private ?string $leagueView = null;
    private bool $hnlViewV1 = false;

    /** Pin the data contract to the exact template this request will evaluate. */
    private function leagueView(): string
    {
        if ($this->slug !== 'hnl' || (int) $this->league->id !== 835) {
            return 'livewire.league-page';
        }

        if ($this->leagueView === null) {
            $source = file_get_contents(view()->getFinder()->find('livewire.league-page'));
            $this->hnlViewV1 = str_starts_with($source, '{{-- hnl-page-contract:1 --}}');
            // Laravel's standard inline Blade view is content-addressed. A source
            // replacement later in this request cannot change its selected contract.
            $this->leagueView = (new class($source) extends \Illuminate\View\Component {
                public function __construct(private string $source) {}

                public function render(): string
                {
                    return $this->source;
                }
            })->resolveView();
        }

        return $this->leagueView;
    }

    protected function isHnl(): bool
    {
        $this->leagueView();

        return $this->slug === 'hnl' && (int) $this->league->id === 835 && $this->hnlViewV1;
    }

    private function hnlSeason(): ?int
    {
        return preg_match('/^(\d{4})\/\d{2}$/', $this->seasonLabel(), $match) ? (int) $match[1] : null;
    }

    /** SEO-rich H1 labels (without season, appended dynamically) */
    protected array $seoH1Labels = [
        'hnl'                => 'HNL Rezultati Uživo — Hrvatska Nogometna Liga',
        'superliga-srbija'   => 'Super liga Srbije — Rezultati Uživo i Tablica',
        'premijer-liga-bih'  => 'Premijer liga BiH — Rezultati Uživo, Tablica i Poredak',
        'champions-liga'     => 'UEFA Liga prvaka — Rezultati Uživo i Sudionici',
        'europa-liga'        => 'UEFA Europa liga — Rezultati Uživo i Sudionici',
        'konferencijska-liga'=> 'UEFA Konferencijska liga — Rezultati Uživo',
        'premier-league'     => 'Premier League Rezultati Uživo — Engleska Premier liga',
        'la-liga'            => 'La Liga Rezultati Uživo — Španjolska Primera Division',
        'serie-a'            => 'Serie A Rezultati Uživo — Talijanska Serie A',
        'bundesliga'         => 'Bundesliga Rezultati Uživo — Njemačka Bundesliga',
        'ligue-1'            => 'Ligue 1 Rezultati Uživo — Francuska Ligue 1',
        'prva-liga-srbija'   => 'Prva liga Srbije — Rezultati Uživo i Tablica',
        'first-nl-hrvatska'  => 'Prva NL Hrvatska — Rezultati Uživo i Tablica',
        'hnl-2'              => 'HNL 2 Rezultati Uživo — Druga hrvatska liga',
        'prva-liga-fbih'     => 'Prva liga FBiH — Rezultati Uživo i Tablica',
        'prva-liga-rs'       => 'Prva liga RS — Rezultati Uživo i Tablica',
        'kup-hrvatska'       => 'Kup Hrvatske — Rezultati i Raspored',
        'kup-bosna'          => 'Kup Bosne i Hercegovine — Rezultati i Raspored',
        'kup-srbija'          => 'Kup Srbije — Rezultati i Raspored',
        'major-league-soccer' => 'Major League Soccer (MLS) — Rezultati Uživo i Tablica',
        'snl'                 => 'SNL Slovenija — Prva liga Rezultati Uživo i Tablica',
        'prva-liga-crne-gore' => 'Prva liga Crne Gore — Rezultati Uživo i Tablica',
        'superliga-kosova'    => 'Superliga Kosova — Rezultati Uživo i Tablica',
        'prva-liga-makedonije'=> 'Prva liga Sjeverne Makedonije — Rezultati Uživo i Tablica',
    ];

    /** SEO descriptive paragraphs per league slug */
    protected array $seoDescriptions = [
        'hnl'                => 'Hrvatska nogometna liga (HNL) je najviši razred klupskog nogometa u Hrvatskoj. Prati sve HNL rezultate uživo, tablicu, strijelce i raspored utakmica na rezultati.net.',
        'superliga-srbija'   => 'Super liga Srbije je vrhunsko fudbalsko takmičenje u Srbiji. Pratite rezultate uživo, tablicu i statistike Super lige na rezultati.net.',
        'premijer-liga-bih'  => 'Premijer liga Bosne i Hercegovine je najviši rang fudbalskog takmičenja u BiH. Pratite live rezultate, tablicu, poredak i raspored Premijer lige BiH na rezultati.net.',
        'major-league-soccer' => 'Major League Soccer (MLS) je najviše fudbalsko takmičenje u SAD-u i Kanadi. Pratite MLS rezultate uživo, tablicu i statistike na rezultati.net.',
        'snl'                 => 'Slovenačka Prva liga (SNL) je najviši rang klupskog fudbala u Sloveniji. Pratite SNL rezultate uživo, tablicu i raspored na rezultati.net.',
        'prva-liga-crne-gore' => 'Prva liga Crne Gore je najviši rang klupskog fudbala u Crnoj Gori. Pratite rezultate uživo, tablicu i raspored na rezultati.net.',
        'superliga-kosova'    => 'Superliga Kosova je najviši rang klupskog fudbala na Kosovu. Pratite rezultate uživo, tablicu i statistike na rezultati.net.',
        'prva-liga-makedonije'=> 'Prva liga Sjeverne Makedonije je najviši rang klupskog fudbala u Sjevernoj Makedoniji. Pratite rezultate uživo, tablicu i raspored na rezultati.net.',
        'champions-liga'     => 'UEFA Liga prvaka je najprestižnije klupsko nogometno natjecanje u Europi. Pratite sve rezultate Lige prvaka uživo, strijelce i statistike na rezultati.net.',
        'europa-liga'        => 'UEFA Europa liga je drugo najprestižnije klupsko natjecanje u Europi. Pratite rezultate Europske lige uživo, strijelce i statistike na rezultati.net.',
        'konferencijska-liga'=> 'UEFA Konferencijska liga nudi uzbudljive utakmice klupskog nogometa širom Europe. Pratite rezultate i statistike na rezultati.net.',
        'premier-league'     => 'Engleska Premier liga je jedna od najpopularnijih ligaških natjecanja na svijetu. Prati Premier League rezultate uživo, tablicu i statistike na rezultati.net.',
        'la-liga'            => 'Španjolska La Liga je jedno od najprestižnijih ligaških natjecanja na svijetu. Pratite La Liga rezultate uživo, tablicu i statistike na rezultati.net.',
        'serie-a'            => 'Talijanska Serie A je vrhunski razred klupskog nogometa u Italiji. Pratite Serie A rezultate uživo, tablicu i statistike na rezultati.net.',
        'bundesliga'         => 'Njemačka Bundesliga je najpraćenija liga u Europi. Pratite sve Bundesliga rezultate uživo, tablicu i statistike na rezultati.net.',
        'ligue-1'            => 'Francuska Ligue 1 je vrhunski razred klupskog nogometa u Francuskoj. Pratite Ligue 1 rezultate uživo, tablicu i statistike na rezultati.net.',
        'prva-liga-srbija'   => 'Prva liga Srbije je drugo po rangu fudbalsko takmičenje u Srbiji. Pratite rezultate uživo, tablicu i statistike Prve lige Srbije na rezultati.net.',
        'first-nl-hrvatska'  => 'Prva NL (Druga HNL) je drugi rang hrvatskog nogometa. Pratite rezultate uživo, tablicu i statistike Prve NL na rezultati.net.',
        'prva-liga-fbih'     => 'Prva liga FBiH je drugi rang fudbalskog takmičenja u Federaciji BiH. Pratite rezultate uživo, tablicu i statistike na rezultati.net.',
    ];

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        abort_unless(LeagueRoute::hasHub($slug), 404);
        $this->league = LeagueRoute::resolve($slug, LeagueRoute::id($slug));
        if ($this->isHnl()) {
            $this->hnlArchive = request()->query('sezona') === (string) self::HNL_ARCHIVE_SEASON;
            $this->hnlVenue = match (request()->query('poredak')) {
                'domaci' => 'home',
                'gosti' => 'away',
                default => 'overall',
            };
        }
        $archiveRequested = request()->query('sezona') === (string) self::TABLE_ARCHIVE_SEASON;
        $this->regionalArchive = in_array($slug, ['snl', 'superliga-srbija', 'prva-liga-srbija'], true) && $archiveRequested;
        $this->bihArchive = $slug === 'premijer-liga-bih' && $archiveRequested;
        $this->laLigaArchive = $slug === 'la-liga' && $archiveRequested;
        $this->premierLeagueArchive = $slug === 'premier-league' && $archiveRequested;
        $this->storedArchive = $archiveRequested && $this->hasStoredArchive();
        $this->loadFixtures();
        if (!$this->isHnl() && $this->tableDisplay() === null) {
            $this->loadStandings();
        }
    }

    public function loadFixtures(): void
    {
        $query = Fixture::with(['homeTeam', 'awayTeam', 'score'])
            ->where('league_id', $this->league->id)
            ->orderBy('kick_off', 'desc');
        if ($this->usesFixtureSeason()) {
            $query->where('season', $this->fixtureSeasonStart() ?? -1);
        }

        if ($this->tab === 'today') {
            $query->where(fn ($q) => \App\Support\MatchTime::onDay($q, 'kick_off', \App\Support\MatchTime::today()->toDateString()));
        } elseif ($this->tab === 'yesterday') {
            $query->where(fn ($q) => \App\Support\MatchTime::onDay($q, 'kick_off', \App\Support\MatchTime::today()->subDay()->toDateString()));
        } elseif ($this->tab === 'tomorrow') {
            $query->where(fn ($q) => \App\Support\MatchTime::onDay($q, 'kick_off', \App\Support\MatchTime::today()->addDay()->toDateString()));
        } else {
            $query->whereBetween("kick_off", [now()->subDays(7), now()])->whereIn("status_short", [...LeagueSeason::RESULTS, 'PST', 'CANC']);
        }

        if ($this->isHnl()) {
            $this->hnlFixturesLoaded = true;
            $this->fixtures = $query->where('season', $this->hnlSeason() ?? -1)
                ->orderByDesc('id')->get()->map(fn ($f) => $this->hnlFixture($f))->all();

            return;
        }

        $ftStatuses   = LeagueSeason::RESULTS;
        $liveStatuses = ['1H','2H','HT','ET','BT','P','LIVE'];

        $fixtures = $query->get();
        $paths = MatchRoute::pathsFor($fixtures);
        $this->fixtures = $fixtures->map(function($f) use ($ftStatuses, $liveStatuses, $paths) {
            $isFT   = in_array($f->status_short, $ftStatuses);
            $isLive = in_array($f->status_short, $liveStatuses);
            $isHT   = $f->status_short === 'HT';

            if ($isFT) { $sh = $f->score?->home_fulltime ?? $f->score?->goals_home; $sa = $f->score?->away_fulltime ?? $f->score?->goals_away; }
            elseif ($isLive || $isHT) { $sh = $f->score?->goals_home ?? $f->score?->home_fulltime; $sa = $f->score?->goals_away ?? $f->score?->away_fulltime; }
            else { $sh = null; $sa = null; }

            return [
                'id'             => $f->id,
                'match_url'      => $paths->get($f->id),
                'status_short'   => $f->status_short,
                'elapsed_minute' => $f->elapsed_minute,
                'kick_off'       => $f->kick_off,
                'home_team_name' => CompetitionNames::side($f, 'home', $this->league) ?? 'N/A',
                'home_team_logo' => $f->homeTeam?->logo_url,
                'away_team_name' => CompetitionNames::side($f, 'away', $this->league) ?? 'N/A',
                'away_team_logo' => $f->awayTeam?->logo_url,
                'home_team_id'   => $f->home_team_id,
                'away_team_id'   => $f->away_team_id,
                'home_team_slug' => $f->homeTeam?->slug,
                'away_team_slug' => $f->awayTeam?->slug,
                'score_home'     => $sh,
                'score_away'     => $sa,
                'is_live'        => $isLive || $isHT,
                'is_ft'          => $isFT,
            ];
        })->toArray();
    }

    private function hasStoredArchive(): bool
    {
        if ($this->isHnl() || $this->tableDisplay() || !in_array($this->slug, SitemapLeaguePolicy::SLUGS, true)) {
            return false;
        }
        $tables = Standing::where('league_id', $this->league->id);

        return (clone $tables)->where('season', self::TABLE_ARCHIVE_SEASON)->exists()
            && $tables->whereBetween('season', [self::TABLE_ARCHIVE_SEASON + 1, now()->year])->exists();
    }

    private function resultsAheadOfTable(): bool
    {
        $played = array_column($this->standings, 'played', 'team_id');
        $games = Fixture::query()->where('league_id', $this->league->id)
            ->where('season', $this->standings[0]['season'])
            ->whereIn('status_short', LeagueSeason::RESULTS)->where('kick_off', '<=', now());
        foreach (['home_team_id', 'away_team_id'] as $side) {
            $counts = (clone $games)->selectRaw("$side, count(*) as games")->groupBy($side)->pluck('games', $side);
            foreach ($counts as $team => $count) {
                $played[$team] = ($played[$team] ?? 0) - $count;
                if ($played[$team] < 0) {
                    return true;
                }
            }
        }

        return false;
    }

    public function loadStandings(): void
    {
        if ($this->isHnl()) {
            $this->standings = $this->hnlStandingRows($this->hnlSeason());

            return;
        }

        $leagueId = $this->league->id;
        $key = "standings:league-page:v2:{$leagueId}".($this->storedArchive ? ':2025' : '');
        $this->standings = Cache::remember($key, 300, function () use ($leagueId) {
            $season = $this->storedArchive ? self::TABLE_ARCHIVE_SEASON
                : Standing::where('league_id', $leagueId)->where('season', '<=', now()->year)->max('season');
            return Standing::with('team')
                ->where('league_id', $leagueId)->where('season', $season)
                ->orderBy('rank')
                ->get()
                ->map(fn($s) => [
                    'team_id'       => $s->team_id,
                    'rank'          => $s->rank,
                    'season'        => (int) $s->season,
                    'team_name'     => $s->team?->name ?? 'N/A',
                    'team_logo'     => $s->team?->logo_url,
                    'team_slug'     => $s->team?->slug,
                    'played'        => $s->played,
                    'win'           => $s->win,
                    'draw'          => $s->draw,
                    'lose'          => $s->lose,
                    'goals_for'     => $s->goals_for,
                    'goals_against' => $s->goals_against,
                    'goal_diff'     => $s->goal_diff,
                    'points'        => $s->points,
                    'form'          => $s->form,
                    'description'   => $s->description,
                ])->toArray();
        });
        // Refresh route ownership outside the standings cache, including old cached rows.
        $clubs = Team::whereIn('id', array_column($this->standings, 'team_id'))->get();
        $slugs = ClubRoute::slugs($clubs);
        foreach ($this->standings as $index => $row) {
            $this->standings[$index]['team_slug'] = $slugs->get($row['team_id']);
        }
    }

    public function setTab(string $tab): void { $this->tab = $tab; $this->loadFixtures(); }
    public function setView(string $view): void { $this->view = $view; }

    private function hnlStandingRows(?int $season): array
    {
        if ($season === null) {
            return [];
        }

        $rows = Standing::with('team')->where('league_id', $this->league->id)
            ->where('season', $season)->orderBy('rank')->orderBy('team_id')->orderBy('id')
            ->get();
        $slugs = ClubRoute::slugs($rows->pluck('team'));
        return $rows->map(fn (Standing $row) => $row->only([
                'team_id', 'rank', 'season', 'played', 'win', 'draw', 'lose', 'goals_for',
                'goals_against', 'goal_diff', 'points', 'updated_at', 'form', 'description',
            ]) + [
                'team_logo' => $row->team?->logo_url,
                'team_name' => $this->hnlTeamName($row->team?->name) ?: 'Naziv ekipe nije dostupan',
                'team_slug' => $this->hnlTeamName($row->team?->name) ? $slugs->get($row->team_id) : null,
            ])->all();
    }

    private function hnlTable(): array
    {
        $season = $this->hnlSeason();
        $archive = $this->hnlArchive && $season !== self::HNL_ARCHIVE_SEASON;
        $venue = $archive ? 'overall' : $this->hnlVenue;
        $rows = $archive ? $this->hnlStandingRows(self::HNL_ARCHIVE_SEASON) : $this->standings;
        if ($venue !== 'overall' && $season !== null && $rows !== []) {
            $rows = HnlStandingsSplits::rows($this->league->id, $season, $rows, $venue);
        }

        $archiveLabel = LeagueSeason::format(self::HNL_ARCHIVE_SEASON);
        $seasonLabel = $archive ? $archiveLabel : $this->seasonLabel();
        $archiveUrl = route('league.page', ['slug' => 'hnl', 'sezona' => self::HNL_ARCHIVE_SEASON]);

        return [
            'rows' => $rows,
            'archive' => $archive,
            'archiveLabel' => $archiveLabel,
            'archiveUrl' => $archiveUrl,
            'hasArchive' => $season !== self::HNL_ARCHIVE_SEASON && ($archive ? $rows !== [] : Standing::query()
                ->where('league_id', $this->league->id)->where('season', self::HNL_ARCHIVE_SEASON)->exists()),
            'anchor' => $archive || $season !== null ? 'tablica-'.str_replace('/', '-', $seasonLabel) : 'tablica-dostupnost',
            'seasonLabel' => $seasonLabel,
            'venue' => $venue,
        ];
    }

    /** Display a single recorded standings season with evidence of a past fixture. */
    private function seasonStandings(): Collection
    {
        $leagueId = $this->league->id;
        $eligibleSeasons = Standing::where('league_id', $leagueId)
            ->whereBetween('season', [1000, now()->year])
            ->whereIn('season', Fixture::select('season')->where('league_id', $leagueId)
                ->where('kick_off', '<=', now()));
        $latestSeason = $this->slug === 'premier-league'
            ? $eligibleSeasons->select('season')->groupBy('season')
                ->havingRaw('COUNT(*) = ?', [LeagueStandingsSync::CLUB_COUNTS[39]])->orderByDesc('season')->limit(1)
            : $eligibleSeasons->selectRaw('MAX(season)');
        $archive = $this->bihArchive || $this->laLigaArchive || $this->premierLeagueArchive || $this->regionalArchive;

        $rows = Standing::with('team')->where('league_id', $leagueId)
            ->where('season', $archive ? self::TABLE_ARCHIVE_SEASON : $latestSeason)
            ->orderBy('rank')->orderBy('team_id')->get();

        $expected = match ($this->slug) {
            'snl' => LeagueStandingsSync::CLUB_COUNTS[373],
            'prva-liga-srbija' => $this->regionalArchive ? 10 : LeagueStandingsSync::CLUB_COUNTS[287],
            'superliga-srbija' => $this->regionalArchive ? 8 : LeagueStandingsSync::CLUB_COUNTS[286],
            'la-liga' => LeagueStandingsSync::CLUB_COUNTS[140],
            'premier-league' => LeagueStandingsSync::CLUB_COUNTS[39],
            default => null,
        };

        return $expected !== null && $rows->count() !== $expected ? new Collection : $rows;
    }

    private function tableDisplay(): ?array
    {
        return LeagueRoute::regional($this->slug) ?? self::TABLE_DISPLAY[$this->slug] ?? null;
    }

    private function usesFixtureSeason(): bool
    {
        return in_array($this->slug, ['premijer-liga-bih', 'superliga-srbija', 'prva-liga-srbija'], true) || LeagueRoute::regional($this->slug) !== null;
    }

    private function fixtureSeasonStart(): ?int
    {
        return $this->regionalArchive ? self::TABLE_ARCHIVE_SEASON : ($this->fixtureSeason ??= LeagueSeason::recentStart($this->league));
    }

    /** Use fresh fixture data, otherwise avoid publishing a stale numeric season. */
    protected function seasonLabel(): string
    {
        if ($this->usesFixtureSeason()) {
            return LeagueSeason::format($this->fixtureSeasonStart());
        }
        if (in_array($this->slug, SitemapLeaguePolicy::SLUGS, true)) {
            if ($this->recentSeasonLabel === null) {
                $this->recentSeasonLabel = LeagueSeason::format(LeagueSeason::recentStart($this->league));
            }

            return $this->recentSeasonLabel;
        }

        $label = LeagueSeason::label($this->league);

        return $this->slug === 'major-league-soccer' && $label === '2026/27' ? '2026' : $label;
    }

    /** Return SEO-rich H1 string */
    protected function getSeoH1(): string
    {
        $season = $this->seasonLabel();
        if (isset($this->seoH1Labels[$this->slug])) {
            return $this->seoH1Labels[$this->slug] . ' ' . $season;
        }
        return $this->league->name . ' — Rezultati Uživo i Tablica ' . $season;
    }

    /** Return SEO description for the league */
    protected function getSeoDescription(): string
    {
        if (isset($this->seoDescriptions[$this->slug])) {
            return $this->seoDescriptions[$this->slug];
        }
        return $this->league->name . ' — pratite sve rezultate uživo, tablicu i statistike na rezultati.net.';
    }

    /** Upcoming fixtures for SEO content block (SSR, no polling) */
    protected function getUpcomingFixtures(array $excluded = []): array
    {
        if ($this->isHnl()) {
            return Fixture::with(['homeTeam', 'awayTeam'])->where('league_id', 835)
                ->where('season', $this->hnlSeason() ?? -1)->where('status_short', 'NS')
                ->where('kick_off', '>', now())->orderBy('kick_off')->orderBy('id')->limit(6)
                ->get()->map(fn ($f) => $this->hnlFixture($f, false))->all();
        }

        $fixtures = Fixture::with(['homeTeam', 'awayTeam'])
            ->where('league_id', $this->league->id)
            ->when(in_array($this->slug, SitemapLeaguePolicy::SLUGS, true), fn ($query) => $query->where('season', $this->fixtureSeasonStart() ?? -1))
            ->where(fn ($q) => \App\Support\ReviewedFixtures::upcoming($q, $this->usesFixtureSeason(), now()))
            ->whereNotIn('id', $excluded)
            ->orderBy('kick_off')
            ->take(5)
            ->get();
        $paths = MatchRoute::pathsFor($fixtures);

        return $fixtures->map(fn($f) => [
                'kick_off'       => $f->kick_off,
                'status_short'   => $f->status_short,
                'match_url'      => $paths->get($f->id),
                'home_team_name' => CompetitionNames::side($f, 'home', $this->league) ?? 'N/A',
                'away_team_name' => CompetitionNames::side($f, 'away', $this->league) ?? 'N/A',
                'home_team_slug' => $f->homeTeam?->slug,
                'away_team_slug' => $f->awayTeam?->slug,
            ])
            ->toArray();
    }

    /** Recent completed fixtures remain useful when today's round is empty. */
    protected function getRecentFixtures(array $excluded = []): array
    {
        if ($this->isHnl()) {
            return Fixture::with(['homeTeam', 'awayTeam', 'score'])->where('league_id', 835)
                ->where('season', $this->hnlSeason() ?? -1)->whereIn('status_short', LeagueSeason::RESULTS)
                ->where('kick_off', '<=', now())->orderByDesc('kick_off')->orderByDesc('id')->limit(5)
                ->get()->map(fn ($f) => $this->hnlFixture($f))->all();
        }

        $fixtures = Fixture::with(['homeTeam', 'awayTeam', 'score'])
            ->where('league_id', $this->league->id)
            ->when($this->usesFixtureSeason(), fn ($query) => $query->where('season', $this->fixtureSeasonStart() ?? -1))
            ->whereNotIn('id', $excluded)
            ->whereIn('status_short', LeagueSeason::RESULTS)
            ->where('kick_off', '<=', now())
            ->orderByDesc('kick_off')
            ->take(5)
            ->get();
        $paths = MatchRoute::pathsFor($fixtures);

        return $fixtures->map(function ($fixture) use ($paths) {
                return [
                    'kick_off' => $fixture->kick_off,
                    'status_short' => $fixture->status_short,
                    'home_team_name' => CompetitionNames::side($fixture, 'home', $this->league) ?? 'N/A',
                    'away_team_name' => CompetitionNames::side($fixture, 'away', $this->league) ?? 'N/A',
                    'home_team_slug' => $fixture->homeTeam?->slug,
                    'away_team_slug' => $fixture->awayTeam?->slug,
                    'score_home' => $fixture->score?->home_fulltime ?? $fixture->score?->goals_home,
                    'score_away' => $fixture->score?->away_fulltime ?? $fixture->score?->goals_away,
                    'match_url' => $paths->get($fixture->id),
                ];
            })->toArray();
    }

    private function hnlTeamName(?string $name): string
    {
        return preg_replace('/^\s+|\s+$/u', '', $name ?? '') ?? '';
    }

    /** All relations are eager loaded by the caller; URL generation must do no SQL. */
    protected function hnlFixture(Fixture $fixture, bool $withScore = true): array
    {
        $homeName = $this->hnlTeamName(CompetitionNames::side($fixture, 'home', $this->league));
        $awayName = $this->hnlTeamName(CompetitionNames::side($fixture, 'away', $this->league));
        $slug = $homeName !== '' && $awayName !== '' ? MatchRoute::slugFor($fixture) : null;
        $homeLabel = $homeName !== '' ? $homeName : 'Naziv domaće ekipe nije dostupan';
        $awayLabel = $awayName !== '' ? $awayName : 'Naziv gostujuće ekipe nije dostupan';
        $score = $withScore ? $fixture->score : null;
        $pair = static function ($home, $away): ?array {
            return $home !== null && $away !== null && $home >= 0 && $away >= 0
                ? [(int) $home, (int) $away] : null;
        };
        $ft = $pair($score?->home_fulltime, $score?->away_fulltime);
        $goals = $pair($score?->goals_home, $score?->goals_away);
        $et = $pair($score?->home_extratime, $score?->away_extratime);
        $pen = $pair($score?->home_penalties, $score?->away_penalties);
        $hasEt = $score?->home_extratime !== null || $score?->away_extratime !== null;
        $hasPen = $score?->home_penalties !== null || $score?->away_penalties !== null;
        $status = $fixture->status_short;
        $result = null;
        $penalties = null;
        $winner = null;
        $message = 'Rezultat nije dostupan';

        if (in_array($status, ['FT', 'AWD'], true)) {
            $result = $ft ?? $goals;
            // Do not combine partial pairs or silently choose between conflicting fields.
            foreach ([[$score?->home_fulltime, $score?->away_fulltime], [$score?->goals_home, $score?->goals_away]] as $stored) {
                if ($result && (($stored[0] !== null && $stored[0] !== $result[0])
                    || ($stored[1] !== null && $stored[1] !== $result[1]))) {
                    $result = null;
                    $message = 'Rezultat zahtijeva provjeru';
                    break;
                }
            }
            if ($hasEt || $hasPen) {
                $result = null;
                $message = 'Rezultat zahtijeva provjeru';
            }
        } elseif (in_array($status, ['AET', 'PEN'], true)) {
            // Writers copy provider score.extratime and goals separately. Require both
            // to agree on a non-decreasing total; never use the 90-minute pair as AET.
            $field = $hasEt ? $et : ($status === 'PEN' ? $ft : null);
            if ($field && $goals === $field
                && ($score?->home_fulltime === null || $field[0] >= $score->home_fulltime)
                && ($score?->away_fulltime === null || $field[1] >= $score->away_fulltime)) {
                if ($status === 'AET' && $field[0] !== $field[1] && !$hasPen) {
                    $result = $field;
                } elseif ($status === 'PEN' && $field[0] === $field[1] && $pen && $pen[0] !== $pen[1]) {
                    $result = $field;
                    $penalties = $pen;
                    $winner = $pen[0] > $pen[1] ? $homeLabel : $awayLabel;
                }
            }
            if (!$result && ($ft || $goals || $et || $pen)) {
                $message = 'Rezultat zahtijeva provjeru';
            }
        } elseif (in_array($status, ['1H', '2H', 'HT', 'ET', 'BT', 'P', 'LIVE'], true)) {
            $result = $goals;
        }

        return [
            'id' => $fixture->id,
            'kick_off' => $fixture->kick_off,
            'status_short' => $status,
            // Legacy fields remain factual projections of the same loaded row.
            // Old classes can receive this public snapshot after source rollback.
            'elapsed_minute' => $fixture->elapsed_minute,
            'home_team_id' => $fixture->home_team_id,
            'away_team_id' => $fixture->away_team_id,
            'home_team_logo' => $fixture->homeTeam?->logo_url,
            'away_team_logo' => $fixture->awayTeam?->logo_url,
            'is_ft' => in_array($status, LeagueSeason::RESULTS, true),
            'is_live' => in_array($status, ['1H', '2H', 'HT', 'ET', 'BT', 'P', 'LIVE']),
            'score_home' => in_array($status, LeagueSeason::RESULTS, true)
                ? ($score?->home_fulltime ?? $score?->goals_home)
                : (in_array($status, ['1H', '2H', 'HT', 'ET', 'BT', 'P', 'LIVE']) ? ($score?->goals_home ?? $score?->home_fulltime) : null),
            'score_away' => in_array($status, LeagueSeason::RESULTS, true)
                ? ($score?->away_fulltime ?? $score?->goals_away)
                : (in_array($status, ['1H', '2H', 'HT', 'ET', 'BT', 'P', 'LIVE']) ? ($score?->goals_away ?? $score?->away_fulltime) : null),
            'status_label' => match ($status) {
                'FT' => 'FT — završeno',
                'AWD' => 'Službeni rezultat',
                'AET' => 'AET — nakon produžetaka',
                'PEN' => 'PEN — nakon jedanaesteraca',
                'NS' => 'NS — zakazano',
                'PST' => 'PST — odgođeno',
                'CANC' => 'CANC — otkazano',
                'TBD' => 'TBD — termin nije potvrđen',
                default => $status,
            },
            'home_team_name' => $homeLabel,
            'away_team_name' => $awayLabel,
            'home_team_slug' => $homeName !== '' ? (trim($fixture->homeTeam?->slug ?? '') ?: null) : null,
            'away_team_slug' => $awayName !== '' ? (trim($fixture->awayTeam?->slug ?? '') ?: null) : null,
            'match_url' => $status === 'NS' ? route('match.detail', $fixture->id) : ($slug ? url('/utakmica/'.$slug) : null),
            'result' => $result,
            'result_message' => $message,
            'penalties' => $penalties,
            'winner' => $winner,
            'score_updated_at' => $score?->getRawOriginal('updated_at'),
        ];
    }

    private function hnlFreshness(): array
    {
        $times = collect($this->standings)->pluck('updated_at')->filter()
            ->map(fn ($time) => \Carbon\Carbon::parse($time))->sort()->values();

        $validatedAt = null;
        $sourceAt = null;
        if ($this->standings && config('api_football.hnl_daily_enabled')) {
            $season = $this->hnlSeason();
            $run = DB::table('hnl_standings_runs')->where('league_id', 835)
                ->where('season', $season)->where('outcome', 'committed')->latest('utc_day')
                ->first(['postimage', 'provider_vector', 'validated_at']);
            if ($run) {
                // A concurrent refresh can commit between reading the table and its receipt.
                $fields = ['team_id', 'rank', 'played', 'win', 'draw', 'lose', 'goals_for', 'goals_against', 'goal_diff', 'points'];
                $values = fn (array $row) => array_map(fn ($field) => (int) $row[$field], $fields);
                $saved = collect(json_decode($run->postimage, true, flags: JSON_THROW_ON_ERROR))
                    ->where('season', $season)->sortBy('rank')->map($values)->values()->all();
                if ($saved === array_map($values, $this->standings)) {
                    $validatedAt = \Carbon\CarbonImmutable::parse($run->validated_at, 'UTC');
                    $sourceTimes = json_decode($run->provider_vector, true, flags: JSON_THROW_ON_ERROR);
                    $sourceAt = \Carbon\CarbonImmutable::createFromTimestampUTC(min(array_map('strtotime', $sourceTimes)));
                }
            }
        }

        return [
            'validatedAt' => $validatedAt,
            'sourceAt' => $sourceAt,
            'oldest' => $times->first(),
            'newest' => $times->last(),
            'missing' => $times->count() !== count($this->standings),
            'stale' => $validatedAt ? $validatedAt->lt(now()->subHours(30)) : ($times->isNotEmpty() && $times->first()->lt(now()->subDay())),
        ];
    }

    /** Top scorers for this league (SSR, no polling) */
    protected function getTopScorers(): array
    {
        $leagueId = $this->league->id;
        return Cache::remember("top_scorers:{$leagueId}", 1800, function () use ($leagueId) {
            return PlayerStat::with('player')
                ->where('league_id', $leagueId)
                ->where('goals', '>', 0)
                ->orderByDesc('goals')
                ->take(5)
                ->get()
                ->map(fn($s) => [
                    'player_name' => $s->player?->name ?? 'N/A',
                    'player_slug' => $s->player?->slug,
                    'club'        => $s->player?->current_club,
                    'goals'       => $s->goals,
                    'assists'     => $s->assists,
                ])
                ->toArray();
        });
    }

    protected function buildSchemaBlocks(?string $archiveUrl): array
    {
        $blocks = [];
        $leagueName = LeagueRoute::title($this->slug, $this->league->name);
        $slug = $this->slug;
        $leagueUrl = "https://rezultati.net/liga/{$slug}";

        // BreadcrumbList schema
        $breadcrumb = [
            '@context' => 'https://schema.org',
            '@type'    => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Rezultati', 'item' => 'https://rezultati.net'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $leagueName, 'item' => $leagueUrl],
            ],
        ];
        if ($archiveUrl) {
            $breadcrumb['itemListElement'][] = [
                '@type' => 'ListItem', 'position' => 3, 'name' => 'Arhiva '.LeagueSeason::format(self::TABLE_ARCHIVE_SEASON),
                'item' => $archiveUrl,
            ];

            return [json_encode($breadcrumb, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)];
        }
        $blocks[] = json_encode($breadcrumb, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        // SportsEvent schema for today's scheduled fixtures
        $todayFixtures = Fixture::with(['homeTeam', 'awayTeam'])
            ->where('league_id', $this->league->id)
            ->where(fn ($q) => \App\Support\MatchTime::onDay($q, 'kick_off', \App\Support\MatchTime::today()->toDateString()))
            ->whereIn('status_short', ['NS', 'TBD', '1H', '2H', 'HT', 'ET', 'BT', 'P', 'LIVE'])
            ->orderBy('kick_off')
            ->take(10)
            ->get();

        foreach ($todayFixtures as $fixture) {
            $event = [
                '@context'    => 'https://schema.org',
                '@type'       => 'SportsEvent',
                'name'        => (CompetitionNames::side($fixture, 'home', $this->league) ?? '') . ' vs ' . (CompetitionNames::side($fixture, 'away', $this->league) ?? ''),
                'startDate'   => \App\Support\ReviewedFixtures::dateOnly($fixture)
                    ? \App\Support\MatchTime::local($fixture->kick_off)->toDateString()
                    : ($fixture->kick_off?->toIso8601String() ?? ''),
                'homeTeam'    => ['@type' => 'SportsTeam', 'name' => CompetitionNames::side($fixture, 'home', $this->league) ?? ''],
                'awayTeam'    => ['@type' => 'SportsTeam', 'name' => CompetitionNames::side($fixture, 'away', $this->league) ?? ''],
                'eventStatus' => 'https://schema.org/EventScheduled',
                'sport'       => 'Football',
                'url'         => $leagueUrl,
            ];
            $blocks[] = json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        }

        return $blocks;
    }

    public function render()
    {
        $hnlTable = null;
        if ($this->isHnl()) {
            if (!$this->hnlFixturesLoaded) {
                $this->loadFixtures();
            }
            $this->loadStandings();
            $hnlTable = $this->hnlTable();
        }

        $regional = LeagueRoute::regional($this->slug);
        $tableDisplay = $this->tableDisplay();
        if ($this->regionalArchive && $this->slug === 'prva-liga-srbija') {
            $tableDisplay['archiveLabel'] = 'Dostupni arhivski poredak (10 klubova)';
            $tableDisplay['source'] = 'https://fss.rs/';
            $tableDisplay['sourceLabel'] = 'Fudbalski savez Srbije';
        }
        if ($this->regionalArchive && $this->slug === 'superliga-srbija') {
            $tableDisplay['source'] = 'https://fss.rs/takmicenje/mozzart-bet-super-liga-srbije-25-26-play-off/?script=lat';
            $tableDisplay['archiveLabel'] = 'Konačni poredak skupine za prvaka (8 klubova)';
        }
        $leagueName = LeagueRoute::title($this->slug, $this->league->name);
        $season = $this->seasonLabel();
        $leagueRound = $this->regionalArchive ? null : LeagueRound::forPage($this->slug, $this->league, $this->usesFixtureSeason() ? $this->fixtureSeasonStart() : null);
        $excluded = $leagueRound['ids'] ?? [];
        $showTableArchive = $this->bihArchive || $this->laLigaArchive || $this->premierLeagueArchive || $this->regionalArchive || $this->storedArchive;
        $archiveRows = Standing::query()->where('league_id', $this->league->id)->where('season', self::TABLE_ARCHIVE_SEASON);
        $hasArchive = match ($this->slug) {
            'prva-liga-srbija' => $archiveRows->count() === 10,
            'superliga-srbija' => $archiveRows->count() === 8,
            'snl' => Fixture::where('league_id', $this->league->id)->where('season', self::TABLE_ARCHIVE_SEASON)->exists(),
            'premijer-liga-bih', 'la-liga' => $archiveRows->exists(),
            'premier-league' => $archiveRows->count() === LeagueStandingsSync::CLUB_COUNTS[39],
            default => $this->storedArchive || $this->hasStoredArchive(),
        };
        $tableArchiveUrl = $hasArchive
            ? route('league.page', ['slug' => $this->slug, 'sezona' => self::TABLE_ARCHIVE_SEASON]) : null;
        $archiveUrl = ($hnlTable['archive'] ?? false) ? $hnlTable['archiveUrl'] : ($showTableArchive ? $tableArchiveUrl : null);
        $seasonStandings = $tableDisplay ? $this->seasonStandings() : null;
        $rows = $hnlTable['rows'] ?? $seasonStandings ?? $this->standings;
        $hasRows = count($rows) > 0;
        $standingsLabel = $season;
        if ($archiveUrl) {
            $standingsLabel = LeagueSeason::format(self::TABLE_ARCHIVE_SEASON);
        } elseif ($hasRows && !$this->isHnl() && LeagueRoute::hasSchedule($this->slug)) {
            $standingsLabel = LeagueSeason::format($seasonStandings?->first()->season ?? $this->standings[0]['season'] ?? null);
        } elseif (!$hasRows && !$tableDisplay && !$this->isHnl()) {
            $standingsLabel = LeagueSeason::FALLBACK;
        }

        $seasonTitle = $standingsLabel === LeagueSeason::FALLBACK ? '' : " {$standingsLabel}";
        $subject = "{$leagueName}{$seasonTitle}";
        $metaTitle = "{$leagueName} Tablica{$seasonTitle} — Poredak i rezultati | rezultati.net";
        $metaDescription = "{$subject} — poredak klubova, odigrane utakmice, gol-razlika i bodovi. Pogledajte rezultate i raspored utakmica.";
        if ($archiveUrl) {
            $archiveType = $this->slug === 'snl' ? 'Rezultati' : 'Tablica';
            $metaTitle = "{$leagueName} {$archiveType}{$seasonTitle} — Arhiva | rezultati.net";
            $metaDescription = match ($this->slug) {
                'serie-a', 'first-nl-hrvatska', 'prva-liga-fbih', 'champions-liga', 'europa-liga', 'konferencijska-liga' => "{$subject} — sačuvani poredak klubova i bodovi za odabranu sezonu.",
                'prva-liga-srbija' => "{$subject} — dostupni arhivski poredak deset klubova i rezultati.",
                'superliga-srbija' => "{$subject} — konačni poredak osam klubova u skupini za prvaka.",
                'snl' => "{$subject} — arhiva odigranih utakmica i rezultata.",
                'prva-liga-fbih', 'prva-liga-rs' => "{$subject} — arhivska tablica, odigrane utakmice i bodovi klubova.",
                default => "{$subject} — konačna tablica, poredak klubova i bodovi na kraju sezone.",
            };
        } elseif (!$hasRows) {
            $metaTitle = "{$subject} — Utakmice i dostupnost tablice | rezultati.net";
            $metaDescription = "{$subject} — tablica trenutačno nije dostupna. Provjerite dostupne rezultate i termine utakmica.";
        } elseif ($standingsLabel !== $season || $season === LeagueSeason::FALLBACK) {
            $metaDescription = "{$subject} — posljednja dostupna tablica s poretkom i bodovima klubova. Provjerite i rezultate te raspored utakmica.";
        }
        $headingType = ($archiveUrl && $this->slug === 'snl') ? 'Arhiva rezultata' : 'Tablica';
        $headingSeason = $standingsLabel;
        if (!$showTableArchive && !$this->isHnl() && in_array($this->slug, SitemapLeaguePolicy::SLUGS, true)
            && (!$hasRows || $standingsLabel !== $season || $season === LeagueSeason::FALLBACK)) {
            $headingType = 'Rezultati i raspored';
            $headingSeason = $season;
            $label = $season === LeagueSeason::FALLBACK ? '' : " {$season}";
            $metaTitle = "{$leagueName} — Rezultati i raspored{$label} | rezultati.net";
            $details = $hasRows ? "Posljednja dostupna tablica odnosi se na sezonu {$standingsLabel}."
                : 'Tablica trenutačno nije dostupna.';
            $metaDescription = "{$leagueName}{$label} — dostupni rezultati i termini utakmica. {$details}";
        }
        $ogImage = $this->league->logo_url ?: null;

        $showSummary = !$showTableArchive && !$this->hnlArchive && $this->hnlVenue === 'overall'
            && in_array($this->slug, SitemapLeaguePolicy::SLUGS, true);
        $bosniaTable = !$showTableArchive && in_array($this->slug, ['prva-liga-fbih', 'prva-liga-rs'], true)
            && $hasRows && $standingsLabel === $season;
        $provisional = $bosniaTable && in_array(BosniaStandingsCalculator::PROVISIONAL, array_column($this->standings, 'description'), true);
        $behind = $bosniaTable && $this->resultsAheadOfTable();
        if ($behind || $provisional) {
            $metaDescription = $behind
                ? "{$subject} — posljednja dostupna tablica još ne uključuje sve rezultate. Pogledajte najnovije rezultate i službeni poredak."
                : "{$subject} — privremeni poredak prema dostupnim rezultatima. Provjerite službenu tablicu saveza.";
        }
        $data = [
            'summary'          => $showSummary ? LeagueSummary::forPage($this->league, $this->fixtureSeasonStart(), $behind || $provisional ? [] : $rows) : null,
            'bosniaTable'      => $bosniaTable,
            'tableBehind'      => $behind,
            'tableProvisional' => $provisional,
            'tableDisplay'     => $tableDisplay,
            'regionalLeague'   => $regional,
            'seasonStandings'  => $seasonStandings,
            'hnlFreshness'     => $this->isHnl() ? $this->hnlFreshness() : null,
            'hnlTable'         => $hnlTable,
            'leagueRound'      => $leagueRound,
            'tableArchiveUrl'  => $tableArchiveUrl,
            'showTableArchive' => $showTableArchive,
            'seoH1'            => $this->getSeoH1(),
            'seasonLabel'      => $this->seasonLabel(),
            'headingSeason'    => $headingSeason,
            'standingsLabel'   => $standingsLabel,
            'headingType'      => $headingType,
            'seoDescription'   => $metaDescription,
            'seoUpcoming'      => $this->regionalArchive ? [] : $this->getUpcomingFixtures($excluded),
            'seoRecent'        => $this->getRecentFixtures($excluded),
            'seoTopScorers'    => $this->isHnl() || $regional ? [] : $this->getTopScorers(),
            'seoStandings'     => array_slice($this->standings, 0, 8),
        ];
        // V1 is one complete, request-local contract, never hydrated client state.
        $data['hnlPage'] = $this->isHnl() ? [
            'version' => 1,
            'leagueId' => 835,
            'slug' => 'hnl',
            'data' => $data + ['fixtures' => $this->fixtures, 'standings' => $this->standings],
        ] : null;

        return view($this->leagueView(), $data)->layout('layouts.app', [
            'metaTitle'       => $metaTitle,
            'metaDescription' => $metaDescription,
            'ogImage'         => $ogImage,
            'canonicalUrl'    => $archiveUrl,
            'schemaBlocks'    => $this->buildSchemaBlocks($archiveUrl),
        ]);
    }
}
