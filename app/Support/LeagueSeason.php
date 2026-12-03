<?php

namespace App\Support;

use App\Models\Fixture;
use App\Models\League;

class LeagueSeason
{
    public const FALLBACK = 'Aktuelna sezona';
    public const RECENT_DAYS = 45;
    public const RESULTS = ['FT', 'AET', 'PEN'];

    public static function requiresRecentFixtures(string $slug): bool
    {
        return in_array($slug, ['hnl', 'premijer-liga-bih'], true) || LeagueRoute::regional($slug) !== null;
    }

    /** A future fixture alone cannot identify the season currently being played. */
    public static function recentStart(League $league): ?int
    {
        $end = now();
        $season = Fixture::where('league_id', $league->id)
            ->whereBetween('kick_off', [$end->copy()->subDays(self::RECENT_DAYS), $end])
            ->whereBetween('season', [1000, 9998])
            ->orderByDesc('season')->value('season');

        return $season === null ? null : (int) $season;
    }

    public static function format(?int $start): string
    {
        return $start === null ? self::FALLBACK : $start.'/'.substr((string) ($start + 1), -2);
    }

    public static function label(League $league): string
    {
        $season = Fixture::query()
            ->where('league_id', $league->id)
            ->where('kick_off', '>=', now()->subDays(self::RECENT_DAYS))
            ->orderByDesc('season')
            ->value('season');

        if (!$season) {
            return self::FALLBACK;
        }

        $start = (int) $season;

        return $start . '/' . substr((string) ($start + 1), -2);
    }
}
