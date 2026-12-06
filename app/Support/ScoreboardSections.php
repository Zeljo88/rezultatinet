<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

final class ScoreboardSections
{
    // Only fingerprints are shared. Never cache a Livewire snapshot, user state or scores.
    // Bump when changing the section template so already-open tabs get fresh markup.
    private const PREFIX = 'scoreboard:sections:v1:';

    public static function prepare(string $sport, string $day, array $groups, ?string $previous): array
    {
        $versions = [];
        $hnlScorers = false;
        foreach ($groups as $name => $group) {
            $rows = $group['fixtures'] ?? $group;
            $scorers = ($rows[0]['league_slug'] ?? null) === 'hnl' && LeagueScorerData::hnlAvailable();
            $hnlScorers = $hnlScorers || $scorers;
            // Include every input to the league markup, including order, routes and expansion.
            $versions[$name] = hash('sha256', serialize([self::PREFIX, $sport, $day, $name, $group, $scorers]));
        }

        $token = hash('sha256', serialize($versions));
        $known = [];
        try {
            if ($previous !== null && preg_match('/^[a-f0-9]{64}$/D', $previous)) {
                $known = Cache::get(self::PREFIX.$previous, []);
            }
            Cache::put(self::PREFIX.$token, $versions, 300);
        } catch (\Throwable $error) {
            report($error);
            $known = [];
        }

        return compact('token', 'versions', 'known', 'hnlScorers');
    }
}
