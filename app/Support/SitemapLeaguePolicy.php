<?php

namespace App\Support;

use App\Models\Standing;
use App\Models\League;

final class SitemapLeaguePolicy
{
    /** @var list<string> */
    public const SLUGS = [
        'hnl',
        'superliga-srbija',
        'premijer-liga-bih',
        'prva-liga-srbija',
        'first-nl-hrvatska',
        'hnl-2',
        'prva-liga-fbih',
        'prva-liga-rs',
        'champions-liga',
        'europa-liga',
        'konferencijska-liga',
        'premier-league',
        'la-liga',
        'serie-a',
        'bundesliga',
        'ligue-1',
        'snl',
        'prva-liga-crne-gore',
        'superliga-kosova',
        'prva-liga-makedonije',
    ];

    /** Existing 2025/26 archive routes and their final club counts. */
    private const FINAL_ARCHIVES = ['hnl' => 10, 'la-liga' => 20, 'premier-league' => 20];

    public static function resultSlugs(): array
    {
        $leagues = League::whereIn('api_league_id', array_map(LeagueRoute::id(...), self::SLUGS))->get();
        $seasons = LeagueSeason::completedSeasons($leagues->pluck('id'), now());

        return $leagues->filter(fn (League $league) => $seasons->has($league->id))
            ->map(fn (League $league) => LeagueRoute::slugFor($league))->filter()->values()->all();
    }

    public static function finalArchiveUrls(): array
    {
        $rows = Standing::query()
            ->join('leagues', 'leagues.id', '=', 'standings.league_id')
            ->whereIn('leagues.api_league_id', array_map(LeagueRoute::id(...), array_keys(self::FINAL_ARCHIVES)))
            ->where('standings.season', 2025)
            ->orderBy('standings.rank')
            ->get(['leagues.api_league_id', 'standings.team_id', 'standings.rank', 'standings.played'])
            ->groupBy('api_league_id');

        $urls = [];
        foreach (self::FINAL_ARCHIVES as $slug => $clubs) {
            $table = $rows->get(LeagueRoute::id($slug), collect());
            $finalGames = $slug === 'hnl' ? 36 : 38;
            if ($table->pluck('rank')->map(fn ($rank) => (int) $rank)->all() === range(1, $clubs)
                && $table->pluck('team_id')->filter()->unique()->count() === $clubs
                && $table->every(fn ($row) => (int) $row->played === $finalGames)) {
                $urls[] = route('league.page', ['slug' => $slug, 'sezona' => 2025]);
            }
        }

        return $urls;
    }

    public static function routePattern(): string
    {
        return implode('|', array_map(
            static fn (string $slug): string => preg_quote($slug, '/'),
            self::SLUGS,
        ));
    }
}
