<?php

namespace App\Support;

use App\Models\Fixture;
use App\Models\League;
use App\Services\LeagueStandingsSync;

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

    private static function leaders(League $league, int $season, iterable $rows): ?array
    {
        $id = (int) $league->api_league_id;
        $expected = $id === 210 ? 10 : (LeagueStandingsSync::CLUB_COUNTS[$id] ?? null);
        if (!$expected) {
            return null;
        }

        $table = collect($rows)->map(fn ($row) => [
            'rank' => (int) data_get($row, 'rank'),
            'id' => data_get($row, 'team_id'),
            'season' => (int) data_get($row, 'season'),
            'name' => data_get($row, 'team_name') ?? CompetitionNames::team(data_get($row, 'team'), $league, $season),
            'points' => data_get($row, 'points'),
            'played' => data_get($row, 'played'),
        ])->values();

        if ($table->pluck('rank')->all() === range(1, $expected)
            && $table->pluck('id')->filter()->unique()->count() === $expected
            && $table->every(fn ($r) => $r['season'] === $season && filled($r['name'])
                && !in_array($r['name'], ['N/A', 'Naziv ekipe nije dostupan'], true)
                && is_numeric($r['points']) && is_numeric($r['played']) && $r['played'] > 0)
            && $table->pluck('points')->all() === $table->pluck('points')->sortDesc(SORT_NUMERIC)->values()->all()) {
            return [$table[0], $table[1]];
        }

        return null;
    }

    public static function forPage(League $league, ?int $season, iterable $rows): ?array
    {
        $now = now();
        // During a break, retain a dated result without promoting an old table
        // or declaring a season on the strength of future fixtures alone.
        $historical = $season === null;
        $season ??= LeagueSeason::completedSeasons([$league->id], $now)->get($league->id);
        if ($season === null) {
            return null;
        }

        // Include games already shown in the round panel, including rearranged games.
        $games = Fixture::with(['homeTeam', 'awayTeam', 'score'])->where('league_id', $league->id);
        $last = (clone $games)->whereBetween('season', [1000, $season])
            ->whereIn('status_short', LeagueSeason::RESULTS)->where('kick_off', '<=', $now)
            ->orderByDesc('season')->orderByDesc('kick_off')->orderByDesc('id')->first();
        $next = $historical ? null : (clone $games)->where('season', $season)
            ->where('status_short', 'NS')->where('kick_off', '>', $now)
            ->orderBy('kick_off')->orderBy('id')->first();
        $paths = MatchRoute::pathsFor(collect([$last, $next])->filter());
        $id = (int) $league->api_league_id;
        [$zone, $city] = match ($id) {
            315, 316, 317 => ['Europe/Sarajevo', 'Sarajevo'],
            286, 287 => ['Europe/Belgrade', 'Beograd'],
            373 => ['Europe/Ljubljana', 'Ljubljana'],
            default => [MatchTime::ZONE, 'Zagreb'],
        };
        $match = static function (?Fixture $game) use ($paths, $zone, $league) {
            if (!$game) {
                return null;
            }
            $home = CompetitionNames::side($game, 'home', $league);
            $away = CompetitionNames::side($game, 'away', $league);
            $score = self::score($game);
            if (!$home || !$away || ($game->status_short !== 'NS' && $score === null)) {
                return null;
            }

            return [
                'url' => $paths[$game->id],
                'season' => LeagueSeason::format((int) $game->season),
                'time' => $game->kick_off->copy()->setTimezone($zone),
                'round' => preg_match('/^(?:League Stage|FBiH|RS) - ([1-9]\d*)$/D', $game->round ?? '', $round)
                    ? (int) $round[1] : LeagueRound::number($game),
                'home' => $home,
                'away' => $away,
                'score' => $score,
                'decider' => match ($game->status_short) {
                    'AET' => 'nakon produžetaka',
                    'PEN' => 'rezultat raspucavanja',
                    'AWD' => 'službeni rezultat',
                    default => null,
                },
            ];
        };

        return [
            'season' => LeagueSeason::format($season),
            'historical' => $historical,
            'leaguePhase' => in_array($id, [2, 3, 848], true),
            'leaders' => $historical ? null : self::leaders($league, $season, $rows),
            'last' => $match($last),
            'next' => $match($next),
            'city' => $city,
        ];
    }

    private static function score(Fixture $game): ?string
    {
        $s = $game->score;
        if (!$s || $game->status_short === 'NS') {
            return null;
        }

        // Never combine halves of different score pairs or present the 90-minute
        // score as the winner of a knockout match.
        [$home, $away] = match ($game->status_short) {
            'PEN' => [$s->home_penalties, $s->away_penalties],
            'AET' => [$s->home_extratime, $s->away_extratime],
            default => $s->home_fulltime !== null && $s->away_fulltime !== null
                ? [$s->home_fulltime, $s->away_fulltime] : [$s->goals_home, $s->goals_away],
        };
        if ($home === null || $away === null || $home < 0 || $away < 0) {
            return null;
        }
        if (in_array($game->status_short, ['FT', 'AWD'], true)) {
            if (($s->home_fulltime ?? $home) !== $home || ($s->away_fulltime ?? $away) !== $away
                || ($s->goals_home ?? $home) !== $home || ($s->goals_away ?? $away) !== $away) {
                return null;
            }
        } elseif ($home === $away) {
            return null;
        }

        return "{$home}–{$away}";
    }
}
