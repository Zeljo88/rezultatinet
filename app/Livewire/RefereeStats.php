<?php
namespace App\Livewire;

use App\Models\Fixture;
use App\Support\MatchRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\Attributes\Layout;

#[Layout('layouts.app')]
class RefereeStats extends Component
{
    public string $slug = '';
    public ?array $referee = null;
    public array $referees = [];
    public array $recentMatches = [];

    public function mount(string $slug = ''): void
    {
        $this->slug = $slug;
        if ($slug) {
            $this->loadReferee($slug);
        } else {
            $this->loadList();
        }
    }

    public function loadList(): void
    {
        $this->referees = DB::table('fixtures')
            ->whereNotNull('referee')
            ->where('referee', '!=', '')
            ->whereIn('status_short', ['FT','AET','PEN'])
            ->select(
                'referee',
                DB::raw('COUNT(*) as matches'),
                DB::raw('SUM((SELECT COUNT(*) FROM fixture_events WHERE fixture_events.fixture_id = fixtures.id AND type="Card" AND detail="Yellow Card")) as yellow_cards'),
                DB::raw('SUM((SELECT COUNT(*) FROM fixture_events WHERE fixture_events.fixture_id = fixtures.id AND type="Card" AND detail="Red Card")) as red_cards')
            )
            ->groupBy('referee')
            ->orderByDesc('matches')
            ->limit(30)
            ->get()
            ->map(function($r) {
                $slug = Str::slug($r->referee);
                return [
                    'name'         => $r->referee,
                    'slug'         => $slug,
                    'matches'      => $r->matches,
                    'yellow_cards' => $r->yellow_cards ?? 0,
                    'red_cards'    => $r->red_cards ?? 0,
                    'yellows_per_match' => $r->matches > 0 ? round(($r->yellow_cards ?? 0) / $r->matches, 1) : 0,
                    'reds_per_match'    => $r->matches > 0 ? round(($r->red_cards ?? 0) / $r->matches, 2) : 0,
                ];
            })->toArray();
    }

    public function loadReferee(string $slug): void
    {
        $played = Fixture::query()->whereIn('status_short', ['FT', 'AET', 'PEN']);
        // Keep the existing PHP slug rules, even for spellings the database collation considers equal.
        $nameKeys = (clone $played)->toBase()->whereNotNull('referee')
            ->selectRaw('DISTINCT HEX(referee) AS name_key')->cursor()
            ->pluck('name_key')
            ->filter(fn (string $key) => Str::slug(hex2bin($key)) === $slug)
            ->values()->all();

        if (!$nameKeys) {
            return;
        }

        $matches = $played->whereIn(DB::raw('HEX(referee)'), $nameKeys)->withCount([
            'events as yellow_cards' => fn ($q) => $q->where('type', 'Card')->where('detail', 'Yellow Card'),
            'events as red_cards' => fn ($q) => $q->where('type', 'Card')->where('detail', 'Red Card'),
        ]);
        $totals = DB::query()->fromSub($matches, 'referee_matches')
            ->selectRaw('COUNT(*) AS matches, SUM(yellow_cards) AS yellow_cards, SUM(red_cards) AS red_cards')
            ->first();
        $recent = $matches->with(['homeTeam', 'awayTeam', 'league', 'score'])
            ->orderByDesc('kick_off')->orderByDesc('id')->limit(10)->get();
        if ($recent->isEmpty() || !$totals->matches) {
            return;
        }

        $totalMatches = (int) $totals->matches;
        $totalYellow = (int) $totals->yellow_cards;
        $totalRed = (int) $totals->red_cards;
        $paths = MatchRoute::pathsFor($recent);
        $this->recentMatches = $recent->map(function($f) use ($paths) {
            $sh = $f->score?->home_fulltime ?? $f->score?->goals_home;
            $sa = $f->score?->away_fulltime ?? $f->score?->goals_away;
            return [
                'id'             => $f->id,
                'match_url'      => $paths->get($f->id),
                'kick_off'       => $f->kick_off,
                'league_name'    => $f->league?->name,
                'home_team_name' => $f->homeTeam?->name ?? 'N/A',
                'away_team_name' => $f->awayTeam?->name ?? 'N/A',
                'score_home'     => $sh,
                'score_away'     => $sa,
                'yellow_cards'   => (int) $f->yellow_cards,
                'red_cards'      => (int) $f->red_cards,
            ];
        })->values()->toArray();

        $this->referee = [
            'name'              => $recent->first()->referee,
            'matches'           => $totalMatches,
            'yellow_cards'      => $totalYellow,
            'red_cards'         => $totalRed,
            'yellows_per_match' => round($totalYellow / $totalMatches, 1),
            'reds_per_match'    => round($totalRed / $totalMatches, 2),
        ];
    }

    public function render() { return view('livewire.referee-stats'); }
}
