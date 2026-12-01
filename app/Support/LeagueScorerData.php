<?php

namespace App\Support;

use App\Models\League;
use App\Models\PlayerStat;

final class LeagueScorerData
{
    private const LEAGUES = [
        'hnl'                 => 210,
        'superliga-srbija'    => 286,
        'premijer-liga-bih'   => 315,
        'champions-liga'      => 2,
        'europa-liga'         => 3,
        'konferencijska-liga' => 848,
        'premier-league'      => 39,
        'la-liga'             => 140,
        'serie-a'             => 135,
        'bundesliga'          => 78,
        'ligue-1'             => 61,
        'prva-liga-srbija'    => 287,
        'first-nl-hrvatska'   => 211,
        'hnl-2'               => 946,
        'prva-liga-fbih'      => 316,
        'prva-liga-rs'        => 317,
        'kup-hrvatska'        => 212,
        'kup-bosna'           => 314,
        'kup-srbija'          => 732,
    ];

    public static function league(string $slug): League
    {
        return LeagueRoute::resolve($slug, self::LEAGUES[$slug] ?? null);
    }

    public static function season(string $slug, League $league): ?int
    {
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

    public static function sitemapSlugs(): array
    {
        $leagues = League::whereIn('api_league_id', array_map(
            static fn (string $slug) => LeagueRoute::regional($slug)['apiId'] ?? self::LEAGUES[$slug],
            SitemapLeaguePolicy::SLUGS,
        ))->get()->keyBy('api_league_id');
        $stored = PlayerStat::whereIn('league_id', $leagues->pluck('id'))->where('goals', '>', 0)
            ->select('league_id', 'season')->distinct()->get()
            ->keyBy(fn ($row) => $row->league_id.'/'.$row->season);
        $included = [];
        foreach (SitemapLeaguePolicy::SLUGS as $slug) {
            $region = LeagueRoute::regional($slug);
            $league = $leagues->get($region['apiId'] ?? self::LEAGUES[$slug]);
            if (! $league || ($region && $league->country !== $region['country'])) {
                continue;
            }
            $season = self::season($slug, $league);
            if ($slug === 'hnl' ? self::verifiedHnl($season) !== null : $season !== null && $stored->has($league->id.'/'.$season)) {
                $included[] = $slug;
            }
        }

        return $included;
    }
}
