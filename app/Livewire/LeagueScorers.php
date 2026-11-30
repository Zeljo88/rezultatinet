<?php
namespace App\Livewire;

use App\Models\League;
use App\Models\PlayerStat;
use App\Support\LeagueRoute;
use App\Support\LeagueSeason;
use Livewire\Component;
use Livewire\Attributes\Layout;

/**
 * Dedicated league top scorers page: /liga/{slug}/strijelci
 */
#[Layout('layouts.app')]
class LeagueScorers extends Component
{
    public string $slug = '';
    public ?League $league = null;
    public array $scorers = [];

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
        $this->loadScorers();
    }

    protected function loadScorers(): void
    {
        $season = $this->usesFixtureSeason()
            ? LeagueSeason::recentStart($this->league)
            : ($this->league->current_season ?? (now()->month < 8 ? now()->year - 1 : now()->year));
        if ($season === null) {
            $this->scorers = [];
            return;
        }

        $this->scorers = PlayerStat::with('player')
            ->where('league_id', $this->league->id)
            ->where('season', (string) $season)
            ->where('goals', '>', 0)
            ->orderByDesc('goals')
            ->orderByDesc('assists')
            ->take(50)
            ->get()
            ->map(fn($s) => [
                'player_name'  => $s->player?->name ?? 'N/A',
                'player_slug'  => $s->player?->slug,
                'player_photo' => $s->player?->photo_url,
                'nationality'  => $s->player?->nationality,
                'club'         => $s->player?->current_club,
                'goals'        => $s->goals,
                'assists'      => $s->assists ?? 0,
                'penalties'    => $s->penalty_goals ?? 0,
                'appearances'  => $s->appearances ?? 0,
            ])
            ->toArray();
    }

    protected function seasonLabel(): string
    {
        if ($this->usesFixtureSeason()) {
            return LeagueSeason::format(LeagueSeason::recentStart($this->league));
        }
        $s = (int) ($this->league->current_season ?? date('Y'));
        return $s . '/' . substr((string)($s + 1), -2);
    }

    private function usesFixtureSeason(): bool
    {
        return $this->slug === 'hnl' || LeagueRoute::regional($this->slug) !== null;
    }

    protected function buildSchemaBlocks(string $leagueName): array
    {
        $slug          = $this->slug;
        $strijelciUrl  = "https://rezultati.net/liga/{$slug}/strijelci";
        $leagueUrl     = "https://rezultati.net/liga/{$slug}";

        $breadcrumb = [
            '@context' => 'https://schema.org',
            '@type'    => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Rezultati',   'item' => 'https://rezultati.net'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $leagueName,   'item' => $leagueUrl],
                ['@type' => 'ListItem', 'position' => 3, 'name' => 'Strijelci',   'item' => $strijelciUrl],
            ],
        ];

        return [
            json_encode($breadcrumb, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        ];
    }

    public function render()
    {
        $regional = LeagueRoute::regional($this->slug);
        $leagueName  = $regional['title'] ?? $this->league->name;
        $season      = $this->seasonLabel();
        $metaTitle   = "{$leagueName} {$season} Strijelci — Lista Strijelaca | rezultati.net";
        $metaDescription = "Top strijelci {$leagueName} {$season}. Golovi, asistencije i statistike svih igrača na rezultati.net.";
        if ($this->slug === 'hnl' && !$this->scorers) {
            $metaDescription = "HNL {$season} — dostupnost podataka o strijelcima i službena lista.";
        } elseif ($regional && !$this->scorers) {
            $metaDescription = "{$leagueName} {$season} — dostupnost podataka o strijelcima.";
        }
        $canonicalUrl = url("/liga/{$this->slug}/strijelci");

        return view('livewire.league-scorers', [
            'season'     => $season,
            'leagueName' => $leagueName,
            'regionalLeague' => $regional,
        ])->layout('layouts.app', [
            'metaTitle'       => $metaTitle,
            'metaDescription' => $metaDescription,
            'ogImage'         => $this->league->logo_url ?: null,
            'canonicalUrl'    => $canonicalUrl,
            'schemaBlocks'    => $this->buildSchemaBlocks($leagueName),
        ]);
    }
}
