<?php

namespace App\Support;

use App\Models\League;

final class LeagueScorerData
{
    public static function hnlAvailable(): bool
    {
        return once(function (): bool {
            $league = League::where('api_league_id', LeagueRoute::id('hnl'))->first();

            return $league && self::available('hnl', $league);
        });
    }

    public static function league(string $slug): League
    {
        abort_unless(LeagueRoute::hasSchedule($slug), 404);

        return LeagueRoute::resolve($slug, LeagueRoute::id($slug));
    }

    public static function season(string $slug, League $league): ?int
    {
        $year = ScorerBoards::season();
        if (ScorerBoards::read($slug, $year)) {
            return $year;
        }
        if ($slug === 'hnl' || LeagueRoute::regional($slug) !== null) {
            return LeagueSeason::recentStart($league);
        }

        return (int) ($league->current_season ?? (now()->month < 8 ? now()->year - 1 : now()->year));
    }

    public static function available(string $slug, League $league): bool
    {
        return LeagueRoute::id($slug) === (int) $league->api_league_id
            && ScorerBoards::read($slug, ScorerBoards::season()) !== null;
    }

    public static function sitemapSlugs(): array
    {
        return array_keys(array_filter(ScorerBoards::leagues(),
            fn (League $league, string $slug) => self::available($slug, $league), ARRAY_FILTER_USE_BOTH));
    }
}
