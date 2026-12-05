<?php

namespace App\Support;

final class MontenegroStandings
{
    /**
     * FSCG, 5 December 2026, https://fscg.me/takmicenja/meridianbet-1-cfl/
     * Preserve this verified tie only while both records still match. Position
     * labels (including the relegation play-off) follow the place, not the club.
     * $teams maps provider IDs to local IDs. $rows is keyed by local ID.
     */
    public static function reviewedOrder(int $league, int $season, array $teams, array $rows): array
    {
        if ($league !== 355 || $season !== 2026 || !isset($teams[3744], $teams[3748])) {
            return $rows;
        }
        $bokelj = $teams[3744];
        $jezero = $teams[3748];
        foreach ([$bokelj => [5, 6, 7, 12, 17], $jezero => [4, 9, 5, 19, 24]] as $team => $record) {
            $expected = array_combine(['win', 'draw', 'lose', 'goals_for', 'goals_against'], $record)
                + ['played' => 18, 'goal_diff' => -5, 'points' => 21];
            foreach ($expected as $field => $value) {
                if (($rows[$team][$field] ?? null) !== $value) {
                    return $rows;
                }
            }
        }
        if ($rows[$jezero]['rank'] + 1 === $rows[$bokelj]['rank']) {
            foreach (['rank', 'description'] as $field) {
                [$rows[$bokelj][$field], $rows[$jezero][$field]] = [$rows[$jezero][$field], $rows[$bokelj][$field]];
            }
        }

        return $rows;
    }
}
