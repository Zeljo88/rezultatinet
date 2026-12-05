<?php

namespace App\Support;

use App\Models\Fixture;
use App\Models\League;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class LeagueSeason
{
    public const FALLBACK = 'Aktuelna sezona';
    public const RECENT_DAYS = 45;
    public const RESULTS = ['FT', 'AET', 'PEN', 'AWD'];

    /** Latest season with a completed match, keyed by league. A winter break cannot expire results. */
    public static function completedSeasons(iterable $leagueIds, CarbonInterface $now): Collection
    {
        return Fixture::whereIn('league_id', collect($leagueIds)->all())
            ->whereBetween('season', [1000, 9998])
            ->whereIn('status_short', self::RESULTS)
            ->where('kick_off', '<=', $now)
            ->groupBy('league_id')
            ->selectRaw('league_id, MAX(season) AS latest')
            ->pluck('latest', 'league_id')->map(fn ($year) => (int) $year);
    }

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

        if ($season !== null) {
            return (int) $season;
        }

        // A winter break can exceed the lookback. Keep the latest completed
        // season only when that same competition and season has a confirmed return.
        $latest = self::completedSeasons([$league->id], $end)->get($league->id);

        return $latest !== null && self::hasReturnFixture($league, $latest, $end) ? $latest : null;
    }

    public static function hasReturnFixture(League $league, int $season, CarbonInterface $now): bool
    {
        return Fixture::where('league_id', $league->id)->where('season', $season)
            ->where('status_short', 'NS')->where('kick_off', '>', $now)->exists();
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
