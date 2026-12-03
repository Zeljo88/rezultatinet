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
        $labels = ['verified' => 'Cijela lista HNS-a', 'goals' => isset($boards['verified']) ? 'Vodeći · API-Football' : 'Strijelci', 'assists' => 'Asistenti'];
        $title = "Nogometni strijelci $season";
        $description = "Poredak nogometnih strijelaca za sezonu $season. Golovi, klubovi, dostupne asistencije i datum podataka po ligi.";

        return view('livewire.top-scorers', compact('season', 'leagues', 'selected', 'boards', 'metric', 'labels'))
            ->layout('layouts.app', [
                'metaTitle' => $title.' | rezultati.net',
                'metaDescription' => $description,
                'canonicalUrl' => url('/strijelci'),
                'robots' => $leagues ? 'index, follow' : 'noindex, follow',
            ]);
    }
}
