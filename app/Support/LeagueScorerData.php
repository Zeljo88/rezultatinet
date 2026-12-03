<?php

namespace App\Support;

use App\Models\League;
use App\Models\PlayerStat;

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
        if ($slug === 'hnl' && self::verifiedHnl($year)
            && LeagueSeason::completedSeasons([$league->id], now())->get($league->id) === $year) {
            return $year;
        }
        if ($slug === 'hnl' || LeagueRoute::regional($slug) !== null) {
            return LeagueSeason::recentStart($league);
        }

        return (int) ($league->current_season ?? (now()->month < 8 ? now()->year - 1 : now()->year));
    }

    public static function verifiedHnl(?int $season): ?array
    {
        $table = require resource_path('data/hnl-scorers.php');
        if ($season !== $table['season'] || now('Europe/Zagreb')->toDateString() < $table['verified_on']) {
            return null;
        }

        return $table;
    }

    public static function available(string $slug, League $league, ?\Illuminate\Support\Collection $stored = null): bool
    {
        $season = self::season($slug, $league);
        if (ScorerBoards::read($slug, $season)) {
            return true;
        }
        if ($slug === 'hnl') {
            return self::verifiedHnl($season) !== null;
        }
        if ($season === null) {
            return false;
        }

        return $stored !== null ? $stored->has($league->id.'/'.$season)
            : PlayerStat::where('league_id', $league->id)->where('season', (string) $season)->where('goals', '>', 0)->exists();
    }

    public static function sitemapSlugs(): array
    {
        $leagues = League::whereIn('api_league_id', array_map(
            LeagueRoute::id(...),
            SitemapLeaguePolicy::SLUGS,
        ))->get()->keyBy('api_league_id');
        $stored = PlayerStat::whereIn('league_id', $leagues->pluck('id'))->where('goals', '>', 0)
            ->select('league_id', 'season')->distinct()->get()
            ->keyBy(fn ($row) => $row->league_id.'/'.$row->season);
        $included = [];
        foreach (SitemapLeaguePolicy::SLUGS as $slug) {
            $region = LeagueRoute::regional($slug);
            $league = $leagues->get(LeagueRoute::id($slug));
            if (! $league || ($region && $league->country !== $region['country'])) {
                continue;
            }
            if (self::available($slug, $league, $stored)) {
                $included[] = $slug;
            }
        }

        return $included;
    }
}
