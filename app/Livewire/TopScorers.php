<?php

namespace App\Livewire;

use App\Support\LeagueSeason;
use App\Support\ScorerBoards;
use Livewire\Component;

class TopScorers extends Component
{
    public function render()
    {
        $year = ScorerBoards::season();
        $season = LeagueSeason::format($year);
        $leagues = ScorerBoards::overview($year);
        $requested = request()->query('liga');
        $selected = is_string($requested) && isset($leagues[$requested]) ? $requested : array_key_first($leagues);
        $boards = $leagues[$selected]['boards'] ?? [];
        $tab = request()->query('prikaz');
        $metric = is_string($tab) && isset($boards[$tab]) ? $tab : array_key_first($boards);
        $labels = ['goals' => 'Strijelci', 'assists' => 'Asistenti'];
        $title = "Nogometni strijelci $season";
        $description = "Pogledajte najbolje nogometne strijelce i asistente za sezonu $season. Odaberite ligu za poredak igrača, klubove i broj golova.";

        return view('livewire.top-scorers', compact('season', 'leagues', 'selected', 'boards', 'metric', 'labels'))
            ->layout('layouts.app', [
                'metaTitle' => $title.' | rezultati.net',
                'metaDescription' => $description,
                'canonicalUrl' => url('/strijelci'),
                'robots' => $leagues ? 'index, follow' : 'noindex, follow',
            ]);
    }
}
