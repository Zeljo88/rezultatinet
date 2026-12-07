<?php
namespace App\Livewire;

use App\Models\League;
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

    public function mount(string $slug): void
    {
        $this->slug = $slug;
        $this->league = LeagueScorerData::league($slug);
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
        $board       = ScorerBoards::displayGoals($this->slug, ScorerBoards::season());
        $metaTitle   = "{$leagueName} {$season} Strijelci — Lista Strijelaca | rezultati.net";
        $metaDescription = "Top strijelci {$leagueName} {$season}. Golovi i poredak strijelaca na rezultati.net.";
        if (!$board) {
            $metaDescription = "{$leagueName} {$season} — dostupnost podataka o strijelcima.";
        } elseif (ScorerBoards::isPartial($board)) {
            $metaDescription = "{$leagueName} {$season} — djelomični podaci o strijelcima, klubovima i golovima.";
        }
        $canonicalUrl = url("/liga/{$this->slug}/strijelci");

        return view('livewire.league-scorers', [
            'season'     => $season,
            'leagueName' => $leagueName,
            'regionalLeague' => $regional,
            'board' => $board,
            'hasAssists' => ScorerBoards::read($this->slug, ScorerBoards::season(), 'assists') !== null,
        ])->layout('layouts.app', [
            'metaTitle'       => $metaTitle,
            'metaDescription' => $metaDescription,
            'robots'          => $board ? 'index, follow' : 'noindex, follow',
            'ogImage'         => $this->league->logo_url ?: null,
            'canonicalUrl'    => $canonicalUrl,
            'schemaBlocks'    => $this->buildSchemaBlocks($leagueName),
        ]);
    }
}
