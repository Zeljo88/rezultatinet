<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;

final class ScoreboardSections
{
    // Only public league markup is reusable. Never cache a component or visitor state.
    // Bump when changing the section template so already-open tabs get fresh markup.
    private const PREFIX = 'scoreboard:sections:v3:';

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

    /** Batch cache reads and writes. Fresh row fingerprints invalidate changed
     * scores, clocks, team names, routes and scorer links before rendering.
     */
    public static function render(string $selectedDate, array $groups, ?array $sections, bool $compactRows): HtmlString
    {
        $keys = [];
        foreach ($sections['versions'] ?? [] as $name => $version) {
            if (($sections['known'][$name] ?? null) !== $version) {
                $keys[$name] = self::PREFIX.($compactRows ? 'compact:' : 'full:').$version;
            }
        }

        try {
            $cached = $keys ? Cache::many(array_values($keys)) : [];
        } catch (\Throwable $error) {
            report($error);
            $keys = $cached = [];
        }

        $html = '';
        $fresh = [];
        foreach ($groups as $leagueName => $group) {
            $version = $sections['versions'][$leagueName] ?? null;
            if ($version && ($sections['known'][$leagueName] ?? null) === $version) {
                $html .= '<span hidden data-reuse-section="'.$version.'"></span>';
                continue;
            }
            $key = $keys[$leagueName] ?? null;
            $fragment = $cached[$key] ?? null;
            if (!is_string($fragment)) {
                $fragment = view('livewire.partials.score-league', compact(
                    'selectedDate', 'leagueName', 'group', 'version', 'sections', 'compactRows'
                ))->render();
                if ($key !== null) {
                    $rows = $group['fixtures'] ?? $group;
                    $ttl = in_array('uzivo', array_column($rows, 'filter_key'), true) ? 180 : 900;
                    $fresh[$ttl][$key] = $fragment;
                }
            }
            $html .= $fragment;
        }
        foreach ($fresh as $ttl => $fragments) {
            try {
                // Quiet leagues can be reused between less frequent direct visits.
                // Every request still verifies the complete fresh fingerprint.
                Cache::putMany($fragments, $ttl);
            } catch (\Throwable $error) {
                report($error);
            }
        }

        return new HtmlString($html);
    }
}
