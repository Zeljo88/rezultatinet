<?php

namespace App\Support;

use App\Models\League;
use App\Models\Standing;
use App\Models\Team;
use App\Services\LeagueStandingsSync;
use Illuminate\Support\Collection;

final class ClubLeagueContext
{
    /** Caller selects the season. Never combine tables or infer missing positions. */
    public static function standings(League $league, int $season): Collection
    {
        $provider = (int) $league->api_league_id;
        $size = $provider === 210 ? 10 : (LeagueStandingsSync::CLUB_COUNTS[$provider] ?? null);
        if (!$size) {
            return collect();
        }

        $rows = Standing::where('league_id', $league->id)->where('season', $season)->orderBy('rank')->get();
        if ($rows->count() !== $size || $rows->keyBy('team_id')->count() !== $size
            || $rows->pluck('rank')->map(fn ($rank) => (int) $rank)->all() !== range(1, $size)
            || $rows->contains(fn ($row) => !$row->team_id || $row->points === null || $row->played === null)) {
            return collect();
        }
        return $rows->keyBy('team_id');
    }

    public static function scorers(string $slug, int $season, string $clubName): array
    {
        return self::scorersByClub($slug, $season, [$clubName])->get($clubName, collect())->all();
    }

    /** The stored player board identifies clubs by name only. Skip ambiguous identities. */
    public static function scorersByClub(string $slug, int $season, array $names): Collection
    {
        $board = ScorerBoards::displayGoals($slug, $season);
        if (!$board) {
            return collect();
        }
        $unique = Team::whereIn('name', $names)->groupBy('name')->havingRaw('COUNT(*) = 1')->pluck('name');
        return collect($board['rows'])->whereInStrict('club', $unique)->groupBy('club');
    }
}
