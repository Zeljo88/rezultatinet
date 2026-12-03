<?php

namespace App\Support;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;

final class CompetitionNames
{
    // FSS 2026/27 names keyed by provider team ID. Keep historical names and URL identities intact.
    private const PRVA_2026 = [
        2646 => 'TSC', 2649 => 'Borac 1926', 2653 => 'Javor Matis', 12329 => 'OFK Vršac',
        4254 => 'Smederevo 1924', 2655 => 'Napredak', 12312 => 'GFK Dubočica 1923',
        19839 => 'Proleter 023', 2658 => 'Voždovac', 12323 => 'Loznica', 2647 => 'Metalac',
        2251 => 'Spartak', 12319 => 'Jedinstvo', 4252 => 'RFK Grafičar', 2645 => 'Teleoptik',
        26409 => 'Bor 1919',
    ];

    public static function prva2026Name(Team $team): ?string
    {
        return self::PRVA_2026[$team->api_team_id] ?? null;
    }

    public static function team(?Team $team, ?League $league, ?int $season): ?string
    {
        if ($team && (int) $league?->api_league_id === 287 && $season === 2026) {
            return self::prva2026Name($team) ?? $team->name;
        }

        return $team?->name;
    }

    public static function side(Fixture $fixture, string $side, ?League $league = null): ?string
    {
        return self::team($fixture->{$side.'Team'}, $league ?? $fixture->league, $fixture->season);
    }
}
