<?php

namespace App\Support;

use App\Models\Fixture;
use App\Models\League;

final class LeagueSummary
{
    public static function points(int $value): string
    {
        $n = abs($value);
        $unit = match (true) {
            $n % 100 >= 11 && $n % 100 <= 14 => 'bodova',
            $n % 10 === 1 => 'bod',
            in_array($n % 10, [2, 3, 4], true) => 'boda',
            default => 'bodova',
        };
        return $value.' '.$unit;
    }

    public static function forPage(League $league, int $season, iterable $rows): array
    {
        $bih = (int) $league->api_league_id === 315;
        $table = collect($rows)->map(fn ($row) => [
            'rank' => (int) data_get($row, 'rank'),
            'id' => data_get($row, 'team_id'),
            'season' => (int) data_get($row, 'season'),
            'name' => data_get($row, 'team_name') ?? data_get($row, 'team.name'),
            'points' => data_get($row, 'points'),
            'played' => data_get($row, 'played'),
        ])->values();

        $leaders = null;
        if ($table->pluck('rank')->all() === range(1, 10)
            && $table->pluck('id')->filter()->unique()->count() === 10
            && $table->every(fn ($r) => $r['season'] === $season && filled($r['name'])
                && is_numeric($r['points']) && is_numeric($r['played']) && $r['played'] > 0)
            && $table[0]['points'] >= $table[1]['points']) {
            $leaders = [$table[0], $table[1]];
        }

        // Include games already shown in the round panel, including rearranged games.
        $games = Fixture::with(['homeTeam', 'awayTeam', 'score'])
            ->where('league_id', $league->id)->where('season', $season);
        $now = now();
        $last = (clone $games)->where('status_short', 'FT')->where('kick_off', '<=', $now)
            ->orderByDesc('kick_off')->orderByDesc('id')->first();
        $next = (clone $games)->where('status_short', 'NS')->where('kick_off', '>', $now)
            ->orderBy('kick_off')->orderBy('id')->first();
        $paths = MatchRoute::pathsFor(collect([$last, $next])->filter());
        $zone = $bih ? 'Europe/Sarajevo' : 'Europe/Zagreb';
        $match = static function (?Fixture $game) use ($paths, $zone) {
            if (!$game || !$game->homeTeam?->name || !$game->awayTeam?->name) {
                return null;
            }
            $home = $game->score?->home_fulltime ?? $game->score?->goals_home;
            $away = $game->score?->away_fulltime ?? $game->score?->goals_away;
            if ($game->status_short === 'FT' && ($home === null || $away === null)) {
                return null;
            }

            return [
                'url' => $paths[$game->id],
                'time' => $game->kick_off->copy()->setTimezone($zone),
                'round' => LeagueRound::number($game),
                'home' => $game->homeTeam->name,
                'away' => $game->awayTeam->name,
                'score' => $game->status_short === 'FT' ? "{$home}–{$away}" : null,
            ];
        };

        return ['leaders' => $leaders, 'last' => $match($last), 'next' => $match($next),
            'city' => $bih ? 'Sarajevo' : 'Zagreb'];
    }
}
