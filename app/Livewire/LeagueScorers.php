<?php
namespace App\Livewire;

use App\Models\League;
use App\Models\PlayerStat;
use App\Support\LeagueRoute;
use App\Support\LeagueSeason;
use App\Support\LeagueScorerData;
use App\Support\ScorerBoards;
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

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->league = LeagueScorerData::league($slug);
        $this->loadScorers();
    }

    protected function loadScorers(): void
    {
        $season = LeagueScorerData::season($this->slug, $this->league);
        if ($this->slug === 'hnl' || $season === null || ScorerBoards::read($this->slug, $season)) {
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
        $leagueName  = LeagueRoute::title($this->slug, $this->league->name);
        $start       = LeagueScorerData::season($this->slug, $this->league);
        $season      = LeagueSeason::format($start);
        $board       = ScorerBoards::read($this->slug, $start);
        $hnlTable    = $this->slug === 'hnl' ? LeagueScorerData::verifiedHnl($start) : null;
        $metaTitle   = "{$leagueName} {$season} Strijelci — Lista Strijelaca | rezultati.net";
        $metaDescription = "Top strijelci {$leagueName} {$season}. Golovi i poredak strijelaca na rezultati.net.";
        if ($hnlTable) {
            $metaDescription = "Strijelci HNL-a {$season}. Golovi i klubovi nakon utakmica odigranih do {$hnlTable['through']}";
        } elseif ($this->slug === 'hnl') {
            $metaDescription = "HNL {$season} — dostupnost podataka o strijelcima i službena lista.";
        } elseif (!$board && !$this->scorers) {
            $metaDescription = "{$leagueName} {$season} — dostupnost podataka o strijelcima.";
        }
        $canonicalUrl = url("/liga/{$this->slug}/strijelci");

        return view('livewire.league-scorers', [
            'season'     => $season,
            'leagueName' => $leagueName,
            'regionalLeague' => $regional,
            'hnlTable' => $hnlTable,
            'board' => $board,
        ])->layout('layouts.app', [
            'metaTitle'       => $metaTitle,
            'metaDescription' => $metaDescription,
            'robots'          => $hnlTable || $board || $this->scorers ? 'index, follow' : 'noindex, follow',
            'ogImage'         => $this->league->logo_url ?: null,
            'canonicalUrl'    => $canonicalUrl,
            'schemaBlocks'    => $this->buildSchemaBlocks($leagueName),
        ]);
    }
}
