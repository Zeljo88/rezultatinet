<?php

namespace App\Support;

use App\Models\Standing;

final class ClubVenueRecord
{
    private const EMPTY = ['played' => 0, 'win' => 0, 'draw' => 0, 'lose' => 0, 'goals_for' => 0, 'goals_against' => 0];

    /** Never present a partial fixture history as the full season's home and away record. */
    public static function forStanding(Standing $standing, iterable $games): ?array
    {
        $stored = $derived = ['home' => self::EMPTY, 'away' => self::EMPTY];
        foreach ($stored as $venue => $fields) {
            foreach ($fields as $key => $_) {
                $stored[$venue][$key] = $standing->{$venue.'_'.$key};
            }
        }
        if (self::matches($standing, $stored)) {
            return $stored;
        }

        // HNL and some smaller leagues do not store venue columns.
        foreach ($games as $game) {
            $home = $game['is_home'];
            $venue = $home ? 'home' : 'away';
            $outcome = ['W' => 'win', 'D' => 'draw', 'L' => 'lose'][$game['result']];
            $derived[$venue]['played']++;
            $derived[$venue][$outcome]++;
            $derived[$venue]['goals_for'] += $game[$home ? 'score_home' : 'score_away'];
            $derived[$venue]['goals_against'] += $game[$home ? 'score_away' : 'score_home'];
        }
        return self::matches($standing, $derived) ? $derived : null;
    }

    private static function matches(Standing $standing, array $splits): bool
    {
        foreach ($splits as $row) {
            foreach ($row as $value) {
                if (!is_numeric($value) || $value < 0) {
                    return false;
                }
            }
            if ((int) $row['played'] !== $row['win'] + $row['draw'] + $row['lose']) {
                return false;
            }
        }
        // Deductions can change points independently of the match records.
        foreach (array_keys(self::EMPTY) as $key) {
            if ($standing->$key === null || (int) $standing->$key !== $splits['home'][$key] + $splits['away'][$key]) {
                return false;
            }
        }
        return $standing->played > 0;
    }
}
