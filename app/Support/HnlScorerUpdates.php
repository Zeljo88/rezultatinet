<?php

namespace App\Support;

use App\Models\Fixture;
use Illuminate\Support\Carbon;

final class HnlScorerUpdates
{
    // Verified spellings for the December board published before we retained full names.
    private const NAMES_2026 = [
        'Dinamo Zagreb' => ['D. Beljo' => 'Dion Drena Beljo', 'L. Stojković' => 'Luka Stojkovic'],
        'Istra 1961' => ['E. Frederiksen' => 'Emil Frederiksen', 'H. Jaganjac' => 'Hamza Jaganjac', 'D. Ahmeti' => 'Dukan Ahmeti'],
        'NK Slaven Belupo' => ['I. Nestorovski' => 'Ilija Nestorovski', 'L. Banovec' => 'Lovro Banovec'],
        'HNK Hajduk Split' => ['M. Šego' => 'Michele Šego', 'N. Skoko' => 'Noa Skoko', 'Carlos Martín' => 'Carlos Martín Domínguez'],
        'HNK Rijeka' => ['T. Fruk' => 'Toni Fruk', 'S. Vignato' => 'Samuele Vignato', 'D. Adu-Adjei' => 'Daniel William Kwabena Adu-Adjei'],
        'NK Varazdin' => ['L. Mamić' => 'Luka Mamić', 'I. Canjuga' => 'Ivan Canjuga'],
        'NK Osijek' => ['N. Omerović' => 'Nail Omerović', 'A. León' => 'Armando Leon Resendez'],
        'NK Lokomotiva Zagreb' => ['D. Vuković' => 'Dušan Vuković'],
        'HNK Gorica' => ['B. Bogojević' => 'Bruno Bogojević'],
        'Rudes' => ['N. Skafar Zuzic' => 'Nik Škafar Žužić'],
    ];

    // Always derive from the untouched ranking. A replacement board automatically
    // retires older additions, even if events are subsequently replayed.
    public static function apply(array $board, int $season): array
    {
        $cutoff = Carbon::parse($board['fetched'])->utc();
        $matches = Fixture::whereHas('league', fn ($q) => $q->where('api_league_id', LeagueRoute::id('hnl')))
            ->where('season', $season)->where('status_short', 'FT')
            ->where('kick_off', '>', $cutoff)->orderBy('kick_off')
            ->with(['score', 'homeTeam', 'awayTeam', 'events' => fn ($q) => $q->where('type', 'Goal')])->get();
        if ($matches->isEmpty()) {
            return $board;
        }

        $names = [];
        foreach ($board['rows'] as $i => $row) {
            $club = $row['club'];
            $alias = $season === 2026 ? (self::NAMES_2026[$club][$row['name']] ?? null) : null;
            foreach (array_unique(array_filter([$row['name'], $row['fullName'] ?? null, $alias])) as $name) {
                $names[$club][self::key($name)][$i] = true;
            }
        }

        $board['interim'] = true;
        foreach ($matches as $match) {
            $goals = $match->events->reject(fn ($event) => $event->detail === 'Missed Penalty');
            $clubs = [$match->home_team_id => $match->homeTeam?->name, $match->away_team_id => $match->awayTeam?->name];
            $home = $match->score?->home_fulltime ?? $match->score?->goals_home;
            $away = $match->score?->away_fulltime ?? $match->score?->goals_away;
            if ($home === null || $away === null || $goals->count() !== $home + $away
                || $goals->where('team_id', $match->home_team_id)->count() !== $home
                || $goals->where('team_id', $match->away_team_id)->count() !== $away
                || $goals->contains(fn ($e) => !in_array($e->detail, ['Normal Goal', 'Penalty', 'Own Goal'], true)
                    || ($e->detail !== 'Own Goal' && !trim((string) $e->player_name)))) {
                $board['pendingGoals'] = true;
                continue;
            }
            foreach ($goals as $event) {
                if ($event->detail === 'Own Goal') {
                    continue;
                }
                $ids = $names[$clubs[$event->team_id]][self::key($event->player_name)] ?? [];
                if (count($ids) === 1) {
                    $board['rows'][array_key_first($ids)]['value']++;
                }
            }
        }
        usort($board['rows'], fn ($a, $b) => $b['value'] <=> $a['value']);
        // A player outside the snapshot can enter the leaders. Suppress stale ranks.
        foreach ($board['rows'] as $i => $row) {
            unset($board['rows'][$i]['rank']);
        }
        return $board;
    }

    private static function key(string $name): string
    {
        return strtolower(\Illuminate\Support\Str::ascii(trim($name)));
    }
}
